<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use App\Models\User;

/**
 * Ends sessions that were signed out from another browser.
 *
 * Each user has a session epoch. Signing out other browsers changes it, and
 * any session still holding the old value is logged out on its next request.
 */
class EnsureSessionEpoch
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if ($user && $request->hasSession() && ! $request->bearerToken()) {
            $session = $request->session();
            if (blank($user->session_epoch)) {
                $user->forceFill(['session_epoch' => (string) Str::uuid()])->save();
            }

            [$userId, $epoch] = explode('|', (string) $session->get('session_epoch'), 2) + [null, null];
            if ((string) $userId !== (string) $user->getKey()) {
                // A session from before this check, or a different user: start tracking it.
                self::remember($request, $user);
            } elseif ($epoch !== $user->session_epoch) {
                Auth::guard('web')->logout();
                $session->invalidate();
                $session->regenerateToken();

                return $request->expectsJson()
                    ? response()->json(['message' => 'Your session has ended. Sign in again.'], 401)
                    : redirect()->guest(route('login'));
            }
        }

        return $next($request);
    }

    public static function remember(Request $request, User $user): void
    {
        $request->session()->put('session_epoch', $user->getKey().'|'.$user->session_epoch);
    }
}
