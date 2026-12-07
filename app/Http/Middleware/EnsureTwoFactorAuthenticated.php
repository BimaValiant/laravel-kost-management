<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureTwoFactorAuthenticated
{
    /**
     * Force administrator accounts to enroll in TOTP and require a verified
     * second factor for accounts that already have one enabled.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->canAccessAdmin()) {
            return $next($request);
        }

        // Setup and challenge screens must stay reachable while the account is
        // still enrolling or verifying.
        if ($request->routeIs('admin.two-factor.*')) {
            return $next($request);
        }

        if ($user->hasTwoFactorEnabled() && (int) $request->session()->get('two_factor_passed_user_id') !== (int) $user->id) {
            Auth::guard('web')->logout();
            $request->session()->put('two_factor_user_id', $user->id);

            return redirect()->route('two-factor.challenge')
                ->with('status', 'Masukkan kode autentikator untuk melanjutkan.');
        }

        if ($user->needsTwoFactorSetup() && config('security.enforce_admin_two_factor', true)) {
            return redirect()->route('admin.two-factor.setup')
                ->with('warning', 'Administrator wajib mengaktifkan autentikasi dua faktor sebelum melanjutkan.');
        }

        return $next($request);
    }
}
