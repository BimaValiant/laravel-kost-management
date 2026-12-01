<x-guest-layout>
    <div class="mb-7">
        <p class="text-xs font-semibold uppercase tracking-wider text-accent">Pendaftaran</p>
        <h1 class="mt-1.5 text-2xl font-bold tracking-tight text-slate-900">Buat akun penghuni</h1>
        <p class="mt-2 text-sm leading-relaxed text-slate-600">Akses tagihan bulanan, riwayat hunian, dan layanan lapor kerusakan.</p>
    </div>

    <form method="POST" action="{{ route('register') }}" class="space-y-4">
        @csrf

        <div class="space-y-1.5">
            <x-input-label for="name" :value="__('Nama lengkap')" />
            <x-text-input id="name" class="block w-full" type="text" name="name" :value="old('name')" required autofocus autocomplete="name" placeholder="Nama Anda" />
            <x-input-error :messages="$errors->get('name')" />
        </div>

        <div class="space-y-1.5">
            <x-input-label for="email" :value="__('Alamat email')" />
            <x-text-input id="email" class="block w-full" type="email" name="email" :value="old('email')" required autocomplete="username" placeholder="nama@email.com" />
            <x-input-error :messages="$errors->get('email')" />
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div class="space-y-1.5">
                <x-input-label for="password" :value="__('Kata sandi')" />
                <x-text-input id="password" class="block w-full" type="password" name="password" required autocomplete="new-password" placeholder="Min. 8 karakter" />
                <x-input-error :messages="$errors->get('password')" />
            </div>

            <div class="space-y-1.5">
                <x-input-label for="password_confirmation" :value="__('Ulangi kata sandi')" />
                <x-text-input id="password_confirmation" class="block w-full" type="password" name="password_confirmation" required autocomplete="new-password" placeholder="Ulangi kata sandi" />
                <x-input-error :messages="$errors->get('password_confirmation')" />
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-4 border-t border-slate-100 pt-5">
            <a class="text-xs font-medium text-slate-600 hover:text-slate-900" href="{{ route('login') }}">{{ __('Sudah terdaftar?') }}</a>
            <x-primary-button>
                {{ __('Daftar') }}
                <x-ui.icon name="arrow-right" class="h-4 w-4" />
            </x-primary-button>
        </div>
    </form>
</x-guest-layout>
