<?php

namespace App\Http\Middleware;

use App\Support\AccountDeletionLedger;
use App\Support\DeveloperAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class ProtectDeveloperAndSuspendedAccounts
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user !== null && AccountDeletionLedger::contains($user->id)) {
            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            abort(403, 'This account has been deleted.');
        }
        if ($user?->suspended_at !== null) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            abort(403, 'This account is suspended.');
        }
        if ($user?->role === 'developer') {
            abort_if($request->routeIs('profile.destroy', 'two-factor.disable', 'passkey.store', 'passkey.registration-options'), 403);
            abort_if($request->routeIs('two-factor.recovery-codes', 'two-factor.regenerate-recovery-codes')
                && $user->two_factor_confirmed_at !== null && ! DeveloperAccess::hasSession($user, $request), 403);
        }

        return $next($request);
    }
}
