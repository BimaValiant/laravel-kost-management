<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\AuditLogger;
use App\Services\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class TwoFactorController extends Controller
{
    public function setup(Request $request, TwoFactorService $twoFactor): View
    {
        $user = $request->user();

        if ($user->hasTwoFactorEnabled()) {
            return view('admin.security.two-factor', [
                'enabled' => true,
                'secret' => null,
                'provisioningUri' => null,
            ]);
        }

        $secret = (string) $request->session()->get('two_factor_pending_secret');

        if ($secret === '') {
            $secret = $twoFactor->generateSecret();
            $request->session()->put('two_factor_pending_secret', $secret);
        }

        return view('admin.security.two-factor', [
            'enabled' => false,
            'secret' => $secret,
            'provisioningUri' => $twoFactor->provisioningUri($secret, $user->email),
        ]);
    }

    public function confirm(Request $request, TwoFactorService $twoFactor): RedirectResponse
    {
        $request->validate([
            'code' => ['required', 'string', 'max:6'],
        ]);

        $user = $request->user();
        $secret = (string) $request->session()->get('two_factor_pending_secret');

        if ($user->hasTwoFactorEnabled() || $secret === '') {
            return redirect()->route('admin.two-factor.setup');
        }

        if (! $twoFactor->verify($secret, (string) $request->input('code'))) {
            return back()->withErrors(['code' => 'Kode autentikasi tidak valid. Pastikan jam perangkat Anda benar.']);
        }

        $recoveryCodes = $twoFactor->generateRecoveryCodes();

        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => $recoveryCodes,
            'two_factor_confirmed_at' => now(),
        ])->save();

        $request->session()->forget('two_factor_pending_secret');
        $request->session()->put('two_factor_passed_user_id', $user->id);
        $request->session()->flash('two_factor_recovery_codes', $recoveryCodes);

        AuditLogger::record(
            AuditLog::EVENT_TWO_FACTOR_ENABLED,
            $user,
            "Autentikasi dua faktor diaktifkan untuk akun {$user->email}.",
            [],
            ['enabled_at' => now()->toDateTimeString()],
        );

        return redirect()->route('admin.two-factor.setup')
            ->with('success', 'Autentikasi dua faktor berhasil diaktifkan. Simpan kode pemulihan berikut.');
    }

    public function disable(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'string'],
        ]);

        $user = $request->user();

        if (! Hash::check((string) $request->input('password'), $user->password)) {
            return back()->withErrors(['password' => 'Password tidak sesuai.']);
        }

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        $request->session()->put('two_factor_passed_user_id', $user->id);

        AuditLogger::record(
            AuditLog::EVENT_TWO_FACTOR_DISABLED,
            $user,
            "Autentikasi dua faktor dinonaktifkan untuk akun {$user->email}.",
        );

        return redirect()->route('admin.two-factor.setup')
            ->with('success', 'Autentikasi dua faktor dinonaktifkan.');
    }

    public function regenerateRecoveryCodes(Request $request, TwoFactorService $twoFactor): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'string'],
        ]);

        $user = $request->user();

        if (! $user->hasTwoFactorEnabled()) {
            return back()->with('error', 'Aktifkan autentikasi dua faktor terlebih dahulu.');
        }

        if (! Hash::check((string) $request->input('password'), $user->password)) {
            return back()->withErrors(['password' => 'Password tidak sesuai.']);
        }

        $codes = $twoFactor->generateRecoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => $codes])->save();

        $request->session()->flash('two_factor_recovery_codes', $codes);

        AuditLogger::record(
            AuditLog::EVENT_TWO_FACTOR_RECOVERY_REGENERATED,
            $user,
            "Kode pemulihan 2FA dibuat ulang untuk akun {$user->email}.",
        );

        return redirect()->route('admin.two-factor.setup')
            ->with('success', 'Kode pemulihan baru berhasil dibuat.');
    }
}
