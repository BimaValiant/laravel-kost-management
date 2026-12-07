<x-app-layout>
    <x-slot name="header">
        <h1 class="display text-4xl leading-none sm:text-5xl">Keamanan akun</h1>
    </x-slot>

    <div class="space-y-7">
        @include('admin.partials.messages')

        @if (session('two_factor_recovery_codes'))
            <x-ui.panel title="Simpan kode pemulihan" eyebrow="Penting">
                <p class="mb-4 text-sm text-muted">Kode ini hanya ditampilkan sekali. Gunakan bila perangkat autentikator hilang.</p>
                <div class="grid gap-2 rounded-xl border border-amber-200 bg-amber-50 p-4 font-mono text-sm text-amber-900 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach (session('two_factor_recovery_codes') as $code)
                        <span>{{ $code }}</span>
                    @endforeach
                </div>
            </x-ui.panel>
        @endif

        <div class="grid gap-5 lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)]">
            <x-ui.panel title="Autentikasi dua faktor" eyebrow="01 / TOTP">
                @if ($enabled)
                    <div class="flex items-start gap-3 rounded-xl border border-blue-200 bg-blue-50 p-4">
                        <x-ui.icon name="shield-check" class="mt-0.5 h-5 w-5 text-[#254EDB]" />
                        <div>
                            <p class="text-sm font-semibold text-slate-900">2FA sudah aktif</p>
                            <p class="mt-1 text-xs leading-relaxed text-slate-600">
                                Setiap login memerlukan kode 6 digit dari aplikasi autentikator.
                                Kode pemulihan hanya dapat dipakai satu kali.
                            </p>
                        </div>
                    </div>

                    <div class="mt-5 grid gap-4 sm:grid-cols-2">
                        <form method="POST" action="{{ route('admin.two-factor.recovery-codes') }}" class="space-y-3 rounded-xl border border-slate-200 p-4">
                            @csrf
                            <x-ui.field label="Password" for="regen_password">
                                <input type="password" id="regen_password" name="password" required class="field">
                            </x-ui.field>
                            <x-ui.button type="submit" variant="ghost">Buat ulang kode pemulihan</x-ui.button>
                        </form>

                        <form method="POST" action="{{ route('admin.two-factor.disable') }}" class="space-y-3 rounded-xl border border-slate-200 p-4">
                            @csrf
                            @method('DELETE')
                            <x-ui.field label="Password" for="disable_password">
                                <input type="password" id="disable_password" name="password" required class="field">
                            </x-ui.field>
                            <x-ui.button type="submit" variant="ghost" class="text-alert">Nonaktifkan 2FA</x-ui.button>
                        </form>
                    </div>
                @else
                    <p class="text-sm leading-relaxed text-muted">
                        Pindai atau masukkan kode rahasia berikut ke aplikasi autentikator
                        (Google Authenticator, Microsoft Authenticator, Authy, 1Password, dsb),
                        lalu masukkan kode 6 digit untuk mengonfirmasi.
                    </p>

                    <div class="mt-4 space-y-3">
                        <div>
                            <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Kode rahasia</p>
                            <p class="mt-1 break-all rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 font-mono text-sm tracking-wider">{{ $secret }}</p>
                        </div>
                        <div>
                            <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Tautan otentikator</p>
                            <a href="{{ $provisioningUri }}" class="mt-1 block break-all text-xs text-[#254EDB] underline underline-offset-4">{{ $provisioningUri }}</a>
                        </div>
                    </div>

                    <form method="POST" action="{{ route('admin.two-factor.confirm') }}" class="mt-5 flex flex-wrap items-end gap-3">
                        @csrf
                        <x-ui.field label="Kode 6 digit" for="code" class="w-40">
                            <input type="text" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required class="field tracking-[0.3em]">
                        </x-ui.field>
                        <x-ui.button type="submit"><x-ui.icon name="check" /> Aktifkan 2FA</x-ui.button>
                    </form>
                @endif
            </x-ui.panel>

            <x-ui.panel title="Peran akun Anda" eyebrow="02 / Akses">
                <dl class="space-y-4 text-sm">
                    <div class="flex items-center justify-between gap-4">
                        <dt class="text-muted">Peran</dt>
                        <dd class="font-semibold">{{ auth()->user()->roleLabel() }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-4">
                        <dt class="text-muted">Akses properti</dt>
                        <dd class="font-semibold">
                            @if (auth()->user()->isAdmin())
                                Semua properti
                            @else
                                {{ auth()->user()->properties()->count() }} properti
                            @endif
                        </dd>
                    </div>
                    <div class="flex items-center justify-between gap-4">
                        <dt class="text-muted">Status 2FA</dt>
                        <dd>
                            @if (auth()->user()->hasTwoFactorEnabled())
                                <x-ui.badge tone="live">Aktif</x-ui.badge>
                            @elseif (auth()->user()->twoFactorRequired())
                                <x-ui.badge tone="warn">Wajib diaktifkan</x-ui.badge>
                            @else
                                <x-ui.badge>Opsional</x-ui.badge>
                            @endif
                        </dd>
                    </div>
                </dl>

                <p class="mt-5 text-xs leading-relaxed text-muted">
                    Administrator wajib mengaktifkan 2FA. Owner dan staff dapat mengaktifkannya
                    sebagai lapisan keamanan tambahan.
                </p>
            </x-ui.panel>
        </div>
    </div>
</x-app-layout>
