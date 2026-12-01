<x-guest-layout>
    <div class="mb-7">
        <p class="text-xs font-semibold uppercase tracking-wider text-accent">Akses Akun</p>
        <h1 class="mt-1.5 text-2xl font-bold tracking-tight text-slate-900">Selamat datang kembali</h1>
        <p class="mt-2 text-sm leading-relaxed text-slate-600">Masuk untuk mengelola properti atau melihat tagihan hunian Anda.</p>
    </div>

    <x-auth-session-status class="mb-5" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}" class="space-y-4">
        @csrf

        <div class="space-y-1.5">
            <x-input-label for="email" :value="__('Alamat email')" />
            <x-text-input id="email" class="block w-full" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" placeholder="nama@email.com" />
            <x-input-error :messages="$errors->get('email')" />
        </div>

        <div class="space-y-1.5">
            <x-input-label for="password" :value="__('Kata sandi')" />
            <x-text-input id="password" class="block w-full" type="password" name="password" required autocomplete="current-password" placeholder="••••••••" />
            <x-input-error :messages="$errors->get('password')" />
        </div>

        <label for="remember_me" class="flex w-fit cursor-pointer items-center gap-2.5 py-1">
            <input id="remember_me" type="checkbox" class="h-4 w-4 rounded border-slate-300 text-accent focus:ring-accent" name="remember">
            <span class="text-xs text-slate-600">Ingat saya di perangkat ini</span>
        </label>

        <div class="flex flex-wrap items-center justify-between gap-4 border-t border-slate-100 pt-5">
            @if (Route::has('password.request'))
                <a class="text-xs font-medium text-slate-600 hover:text-slate-900" href="{{ route('password.request') }}">{{ __('Lupa kata sandi?') }}</a>
            @endif

            <x-primary-button>
                {{ __('Masuk') }}
                <x-ui.icon name="arrow-right" class="h-4 w-4" />
            </x-primary-button>
        </div>
    </form>

    @if (Route::has('register'))
        <p class="mt-6 border-t border-slate-100 pt-5 text-center text-xs text-slate-500">
            Belum punya akun? <a href="{{ route('register') }}" class="font-semibold text-accent hover:text-accent-hover">Daftar penghuni</a>
        </p>
    @endif
</x-guest-layout>
