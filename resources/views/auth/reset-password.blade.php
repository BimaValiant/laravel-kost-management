<x-guest-layout>
    <div class="mb-9">
        <p class="eyebrow">02 / Pemulihan</p>
        <h1 class="display mt-4 text-[2.75rem] leading-[1.02] sm:text-5xl">Kata sandi<br>baru.</h1>
        <p class="mt-5 max-w-sm text-sm leading-relaxed text-muted">Tentukan kata sandi baru untuk mengakses akun Anda kembali.</p>
    </div>

    <form method="POST" action="{{ route('password.store') }}" class="space-y-5">
        @csrf
        <input type="hidden" name="token" value="{{ $request->route('token') }}">

        <div class="space-y-2">
            <x-input-label for="email" :value="__('Alamat email')" />
            <x-text-input id="email" class="block w-full" type="email" name="email" :value="old('email', $request->email)" required autofocus autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" />
        </div>

        <div class="grid gap-5 sm:grid-cols-2">
            <div class="space-y-2">
                <x-input-label for="password" :value="__('Kata sandi baru')" />
                <x-text-input id="password" class="block w-full" type="password" name="password" required autocomplete="new-password" placeholder="Min. 8 karakter" />
                <x-input-error :messages="$errors->get('password')" />
            </div>

            <div class="space-y-2">
                <x-input-label for="password_confirmation" :value="__('Ulangi kata sandi')" />
                <x-text-input id="password_confirmation" class="block w-full" type="password" name="password_confirmation" required autocomplete="new-password" placeholder="Ulangi kata sandi" />
                <x-input-error :messages="$errors->get('password_confirmation')" />
            </div>
        </div>

        <div class="border-t border-line pt-6">
            <x-primary-button>{{ __('Simpan kata sandi') }} <x-ui.icon name="arrow-right" /></x-primary-button>
        </div>
    </form>
</x-guest-layout>
