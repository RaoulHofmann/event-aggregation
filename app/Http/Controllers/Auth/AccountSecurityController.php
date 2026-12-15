<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureSessionEpoch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Jetstream\Contracts\DeletesUsers;

class AccountSecurityController extends Controller
{
    /**
     * Sign out every other browser. The browser also asks Supabase to end
     * its other sessions; this ends the Laravel sessions.
     */
    public function signOutOtherSessions(Request $request): RedirectResponse
    {
        $user = $request->user();
        $guard = Auth::guard('web');
        $remembered = $request->cookies->has($guard->getRecallerName());

        // A new remember token stops "remember me" cookies in other browsers.
        $user->forceFill(['session_epoch' => (string) Str::uuid()])->setRememberToken(Str::random(60));
        $user->save();
        if ($remembered) {
            // Keep this browser remembered with the new token.
            $guard->login($user, true);
        }
        EnsureSessionEpoch::remember($request, $user);

        return back(303);
    }

    public function destroy(Request $request, DeletesUsers $deleter)
    {
        $confirmedAt = (int) $request->session()->get('auth.password_confirmed_at', 0);
        if (now()->timestamp - $confirmedAt > config('auth.password_timeout', 10800)) {
            throw ValidationException::withMessages(['password' => 'Confirm it is you before deleting your account.']);
        }

        $deleter->delete($request->user()->fresh());

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Inertia::location(url('/'));
    }
}
