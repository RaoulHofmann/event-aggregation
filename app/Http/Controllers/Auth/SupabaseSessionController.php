<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureSessionEpoch;
use App\Models\User;
use App\Services\SupabaseAuth;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Turns a Supabase sign-in into a Laravel session.
 *
 * The browser signs in with Supabase, then posts its access token here once.
 * Supabase stays the source of truth for passwords, Google sign-in and MFA;
 * Laravel keeps workspaces, roles, account status and API keys.
 */
class SupabaseSessionController extends Controller
{
    /** Seconds a fresh sign-in counts as confirming the user's identity. */
    public const RECENT_SIGN_IN = 300;

    public function __construct(private SupabaseAuth $supabase)
    {
    }

    public function store(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'access_token' => ['required', 'string', 'max:8192'],
            'remember' => ['sometimes', 'boolean'],
            'terms' => ['sometimes', 'boolean'],
        ]);

        ['user' => $remote, 'claims' => $claims] = $this->verified($input['access_token']);
        $email = Str::lower((string) ($remote['email'] ?? ''));

        if ($email === '' || blank($remote['email_confirmed_at'] ?? null)) {
            throw ValidationException::withMessages(['email' => 'Confirm your email address, then sign in again.']);
        }
        if ($this->supabase->requiresSecondFactor($remote) && ($claims['aal'] ?? null) !== 'aal2') {
            throw ValidationException::withMessages(['email' => 'Enter the code from your authenticator app to finish signing in.']);
        }

        $metadata = is_array($remote['user_metadata'] ?? null) ? $remote['user_metadata'] : [];
        $created = false;

        $user = DB::transaction(function () use ($remote, $email, $metadata, $input, &$created) {
            $user = User::where('supabase_id', $remote['id'])->lockForUpdate()->first();

            if (! $user) {
                $user = User::whereRaw('lower(email) = ?', [$email])->lockForUpdate()->first();
                if ($user && filled($user->supabase_id)) {
                    throw ValidationException::withMessages(['email' => 'This email is linked to a different sign-in. Contact support.']);
                }
            }

            if (! $user) {
                $acceptedTerms = ($metadata['terms_accepted'] ?? false) === true || ($input['terms'] ?? false);
                if (! $acceptedTerms) {
                    throw ValidationException::withMessages(['email' => 'There is no EventJunction account for this email yet. Create an account first.']);
                }

                $user = new User([
                    'name' => Str::limit(trim((string) ($metadata['name'] ?? $metadata['full_name'] ?? Str::before($email, '@'))), 255, ''),
                    'email' => $email,
                ]);
                $user->forceFill(['account_status' => User::PENDING]);
                $created = true;
            }

            $user->forceFill([
                'supabase_id' => $remote['id'],
                'email_verified_at' => $user->email_verified_at ?? Carbon::parse($remote['email_confirmed_at']),
            ]);
            if ($user->email !== $email && ! User::whereRaw('lower(email) = ?', [$email])->whereKeyNot($user->getKey())->exists()) {
                $user->forceFill(['email' => $email, 'email_verified_at' => Carbon::parse($remote['email_confirmed_at'])]);
            }
            $user->session_epoch ??= (string) Str::uuid();
            $user->save();

            return $user;
        });

        if ($created) {
            event(new Registered($user));
        }

        Auth::guard('web')->login($user, (bool) ($input['remember'] ?? false));
        $request->session()->regenerate();
        EnsureSessionEpoch::remember($request, $user);
        $this->rememberRecentSignIn($request, $claims);

        return $user->isActive()
            ? redirect()->intended(route('dashboard', absolute: false))
            : to_route('account.status');
    }

    /**
     * Confirm the signed-in user's identity with a fresh Supabase sign-in.
     */
    public function confirm(Request $request)
    {
        $input = $request->validate(['access_token' => ['required', 'string', 'max:8192']]);
        ['user' => $remote, 'claims' => $claims] = $this->verified($input['access_token'], 'password');

        if ($remote['id'] !== $request->user()->supabase_id || ! $this->rememberRecentSignIn($request, $claims)) {
            throw ValidationException::withMessages(['password' => 'Sign in again to confirm it is you.']);
        }

        return $request->wantsJson()
            ? response()->json([], 201)
            : redirect()->intended(route('profile.show', absolute: false));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    /**
     * @return array{user: array<string, mixed>, claims: array<string, mixed>}
     */
    private function verified(string $token, string $errorKey = 'email'): array
    {
        if (! $this->supabase->configured()) {
            throw ValidationException::withMessages([$errorKey => 'Sign-in is not set up yet. Try again later.']);
        }

        try {
            $verified = $this->supabase->verify($token);
        } catch (ConnectionException) {
            throw ValidationException::withMessages([$errorKey => 'Sign-in is unavailable right now. Try again in a minute.']);
        }

        return $verified ?? throw ValidationException::withMessages([$errorKey => 'Your sign-in could not be checked. Sign in again.']);
    }

    private function rememberRecentSignIn(Request $request, array $claims): bool
    {
        $at = $this->supabase->lastAuthenticatedAt($claims);
        if ($at === null || $at < now()->timestamp - self::RECENT_SIGN_IN) {
            return false;
        }

        $request->session()->put('auth.password_confirmed_at', now()->timestamp);

        return true;
    }
}
