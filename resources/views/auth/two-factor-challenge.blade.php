<x-guest-layout>
    <div class="mb-7">
        <p class="text-xs font-semibold uppercase tracking-wider text-accent">Verifikasi Keamanan</p>
        <h1 class="mt-1.5 text-2xl font-bold tracking-tight text-slate-900">Masukkan kode autentikator</h1>
        <p class="mt-2 text-sm leading-relaxed text-slate-600">
            Buka aplikasi autentikator Anda dan masukkan kode 6 digit. Anda juga dapat memakai salah satu kode pemulihan.
        </p>
    </div>

    <x-auth-session-status class="mb-5" :status="session('status')" />

    <form method="POST" action="{{ route('two-factor.challenge.store') }}" class="space-y-4">
        @csrf

        <div class="space-y-1.5">
            <x-input-label for="code" :value="__('Kode autentikasi')" />
            <x-text-input id="code" class="block w-full tracking-[0.3em]" type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="20" required autofocus placeholder="123456" />
            <x-input-error :messages="$errors->get('code')" />
        </div>

        <div class="flex flex-wrap items-center justify-between gap-4 border-t border-slate-100 pt-5">
            <a class="text-xs font-medium text-slate-600 hover:text-slate-900" href="{{ route('login') }}">Kembali ke halaman masuk</a>
            <x-primary-button>
                {{ __('Verifikasi') }}
                <x-ui.icon name="shield-check" class="h-4 w-4" />
            </x-primary-button>
        </div>
    </form>
</x-guest-layout>
