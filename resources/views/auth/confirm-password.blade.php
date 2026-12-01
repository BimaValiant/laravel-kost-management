<x-guest-layout>
    <div class="mb-9">
        <p class="eyebrow">02 / Keamanan</p>
        <h1 class="display mt-4 text-[2.75rem] leading-[1.02] sm:text-5xl">Konfirmasi<br>kata sandi.</h1>
        <p class="mt-5 max-w-sm text-sm leading-relaxed text-muted">Area ini memerlukan konfirmasi kata sandi sebelum Anda melanjutkan.</p>
    </div>

    <form method="POST" action="{{ route('password.confirm') }}" class="space-y-5">
        @csrf

        <div class="space-y-2">
            <x-input-label for="password" :value="__('Kata sandi')" />
            <x-text-input id="password" class="block w-full" type="password" name="password" required autocomplete="current-password" placeholder="••••••••" />
            <x-input-error :messages="$errors->get('password')" />
        </div>

        <div class="border-t border-line pt-6">
            <x-primary-button>{{ __('Lanjutkan') }} <x-ui.icon name="arrow-right" /></x-primary-button>
        </div>
    </form>
</x-guest-layout>
