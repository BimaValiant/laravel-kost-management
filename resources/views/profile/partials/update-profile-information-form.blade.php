<p class="mb-6 text-xs leading-relaxed text-muted">
    Perbarui nama, alamat email, dan nomor HP yang terhubung dengan akun Anda.
</p>

<form id="send-verification" method="post" action="{{ route('verification.send') }}">
    @csrf
</form>

<form method="post" action="{{ route('profile.update') }}" class="space-y-6">
    @csrf
    @method('patch')

    <div class="grid gap-6 sm:grid-cols-2">
        <x-ui.field label="Nama lengkap" for="name">
            <x-text-input id="name" name="name" type="text" class="block w-full" :value="old('name', $user->name)" required autofocus autocomplete="name" />
            <x-input-error class="mt-2" :messages="$errors->get('name')" />
        </x-ui.field>

        <x-ui.field label="Alamat email" for="email">
            <x-text-input id="email" name="email" type="email" class="block w-full" :value="old('email', $user->email)" required autocomplete="username" />
            <x-input-error class="mt-2" :messages="$errors->get('email')" />
        </x-ui.field>

        <x-ui.field label="Nomor HP" for="phone" hint="Nomor ini digunakan admin untuk menghubungi Anda terkait sewa dan pembayaran." class="sm:col-span-2">
            <x-text-input id="phone" name="phone" type="tel" class="block w-full" :value="old('phone', $user->phone)" autocomplete="tel" placeholder="Contoh: 081234567890" />
            <x-input-error class="mt-2" :messages="$errors->get('phone')" />
        </x-ui.field>
    </div>

    @if ($user instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && ! $user->hasVerifiedEmail())
        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3.5">
            <p class="text-xs leading-relaxed">
                {{ __('Alamat email Anda belum terverifikasi.') }}
                <button form="send-verification" class="link text-xs">
                    {{ __('Kirim ulang email verifikasi.') }}
                </button>
            </p>
            @if (session('status') === 'verification-link-sent')
                <p class="mt-2 text-xs font-medium text-slate-700">
                    {{ __('Tautan baru telah dikirim ke email Anda.') }}
                </p>
            @endif
        </div>
    @endif

    <div class="flex flex-wrap items-center gap-4 border-t border-line pt-6">
        <x-primary-button>{{ __('Simpan perubahan') }}</x-primary-button>
        @if (session('status') === 'profile-updated')
            <p x-data="{ show: true }" x-show="show" x-transition x-init="setTimeout(() => show = false, 2000)"
               class="text-xs font-medium text-emerald-600">{{ __('Tersimpan.') }}</p>
        @endif
    </div>
</form>
