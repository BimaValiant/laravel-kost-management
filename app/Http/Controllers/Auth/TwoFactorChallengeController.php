<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class TwoFactorChallengeController extends Controller
{
    public function create(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has('two_factor_user_id')) {
            return redirect()->route('login');
        }

        return view('auth.two-factor-challenge');
    }

    public function store(Request $request, TwoFactorService $twoFactor): RedirectResponse
    {
        $request->validate([
            'code' => ['required', 'string', 'max:20'],
        ]);

        $key = 'two-factor-challenge|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 8)) {
            return back()->withErrors(['code' => 'Terlalu banyak percobaan. Coba lagi dalam '.RateLimiter::availableIn($key).' detik.']);
        }

        $userId = $request->session()->get('two_factor_user_id');
        $user = User::find($userId);

        if (! $user || ! $user->hasTwoFactorEnabled()) {
            $request->session()->forget(['two_factor_user_id', 'two_factor_remember']);

            return redirect()->route('login')->withErrors(['code' => 'Sesi autentikasi tidak valid. Silakan masuk kembali.']);
        }

        $code = (string) $request->input('code');
        $valid = $twoFactor->verify((string) $user->two_factor_secret, $code);

        if (! $valid) {
            $remaining = $twoFactor->consumeRecoveryCode($user->two_factor_recovery_codes ?? [], $code);

            if ($remaining !== null) {
                $user->forceFill(['two_factor_recovery_codes' => $remaining])->save();
                $valid = true;
            }
        }

        if (! $valid) {
            RateLimiter::hit($key, 60);

            return back()->withErrors(['code' => 'Kode autentikasi tidak valid.']);
        }

        RateLimiter::clear($key);

        $remember = (bool) $request->session()->pull('two_factor_remember', false);
        $request->session()->forget('two_factor_user_id');

        Auth::loginUsingId($user->id, $remember);
        $request->session()->regenerate();
        $request->session()->put('two_factor_passed_user_id', $user->id);

        return redirect()->intended(
            route($user->canAccessAdmin() ? 'admin.dashboard' : 'tenant.dashboard', absolute: false),
        );
    }
}
