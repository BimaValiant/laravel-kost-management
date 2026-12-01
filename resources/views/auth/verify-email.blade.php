<x-guest-layout>
    <div class="mb-9">
        <p class="eyebrow">01 / Verifikasi</p>
        <h1 class="display mt-4 text-[2.75rem] leading-[1.02] sm:text-5xl">Satu langkah<br>lagi.</h1>
        <p class="mt-5 max-w-sm text-sm leading-relaxed text-muted">Kami telah mengirim tautan verifikasi ke email Anda. Buka tautan tersebut untuk mengaktifkan akun.</p>
    </div>

    @if (session('status') == 'verification-link-sent')
        <div class="mb-6 rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-xs leading-relaxed text-slate-700">
            {{ __('Tautan verifikasi baru telah dikirim ke alamat email Anda.') }}
        </div>
    @endif

    <div class="space-y-6 border-t border-line pt-6">
        <form method="POST" action="{{ route('verification.send') }}">
            @csrf
            <x-primary-button>{{ __('Kirim ulang tautan') }} <x-ui.icon name="arrow-right" /></x-primary-button>
        </form>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="link text-xs">{{ __('Keluar dari akun') }}</button>
        </form>
    </div>
</x-guest-layout>
