<p class="mb-6 text-xs leading-relaxed text-muted">
    Gunakan kata sandi yang panjang dan unik untuk menjaga keamanan akun Anda.
</p>

<form method="post" action="{{ route('password.update') }}" class="space-y-6">
    @csrf
    @method('put')

    <div class="grid gap-6 sm:grid-cols-2">
        <x-ui.field label="Kata sandi saat ini" for="update_password_current_password">
            <x-text-input id="update_password_current_password" name="current_password" type="password" class="block w-full" autocomplete="current-password" placeholder="••••••••" />
            <x-input-error :messages="$errors->updatePassword->get('current_password')" class="mt-2" />
        </x-ui.field>

        <x-ui.field label="Kata sandi baru" for="update_password_password">
            <x-text-input id="update_password_password" name="password" type="password" class="block w-full" autocomplete="new-password" placeholder="Min. 8 karakter" />
            <x-input-error :messages="$errors->updatePassword->get('password')" class="mt-2" />
        </x-ui.field>

        <x-ui.field label="Ulangi kata sandi baru" for="update_password_password_confirmation" class="sm:col-span-2">
            <x-text-input id="update_password_password_confirmation" name="password_confirmation" type="password" class="block w-full" autocomplete="new-password" placeholder="Ulangi kata sandi baru" />
            <x-input-error :messages="$errors->updatePassword->get('password_confirmation')" class="mt-2" />
        </x-ui.field>
    </div>

    <div class="flex flex-wrap items-center gap-4 border-t border-line pt-6">
        <x-primary-button>{{ __('Simpan kata sandi') }}</x-primary-button>
        @if (session('status') === 'password-updated')
            <p x-data="{ show: true }" x-show="show" x-transition x-init="setTimeout(() => show = false, 2000)"
               class="text-xs font-medium text-emerald-600">{{ __('Tersimpan.') }}</p>
        @endif
    </div>
</form>
