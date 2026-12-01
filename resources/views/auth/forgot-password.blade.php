<x-guest-layout>
    <div class="mb-9">
        <p class="eyebrow">01 / Pemulihan</p>
        <h1 class="display mt-4 text-[2.75rem] leading-[1.02] sm:text-5xl">Lupa kata<br>sandi?</h1>
        <p class="mt-5 max-w-sm text-sm leading-relaxed text-muted">Masukkan email terdaftar. Kami akan mengirim tautan untuk membuat kata sandi baru.</p>
    </div>

    <x-auth-session-status class="mb-6" :status="session('status')" />

    <form method="POST" action="{{ route('password.email') }}" class="space-y-5">
        @csrf

        <div class="space-y-2">
            <x-input-label for="email" :value="__('Alamat email')" />
            <x-text-input id="email" class="block w-full" type="email" name="email" :value="old('email')" required autofocus placeholder="nama@email.com" />
            <x-input-error :messages="$errors->get('email')" />
        </div>

        <div class="flex flex-wrap items-center justify-between gap-4 border-t border-line pt-6">
            <a href="{{ route('login') }}" class="link text-xs">&larr; Kembali ke masuk</a>
            <x-primary-button>{{ __('Kirim tautan') }} <x-ui.icon name="arrow-right" /></x-primary-button>
        </div>
    </form>
</x-guest-layout>
