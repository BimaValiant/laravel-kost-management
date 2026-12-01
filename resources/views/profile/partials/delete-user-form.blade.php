<div class="space-y-6">
    <p class="text-xs leading-relaxed text-muted">
        Menghapus akun akan menghapus seluruh data yang terkait secara permanen. Unduh data yang ingin Anda simpan terlebih dahulu.
    </p>

    <x-danger-button
        x-data=""
        x-on:click.prevent="$dispatch('open-modal', 'confirm-user-deletion')"
    >{{ __('Hapus akun') }}</x-danger-button>

    <x-modal name="confirm-user-deletion" :show="$errors->userDeletion->isNotEmpty()" focusable>
        <form method="post" action="{{ route('profile.destroy') }}" class="p-6 sm:p-8">
            <p class="eyebrow text-alert">Konfirmasi</p>
            <h2 class="display mt-3 text-2xl leading-tight">{{ __('Hapus akun secara permanen?') }}</h2>
            <p class="mt-3 text-xs leading-relaxed text-muted">
                {{ __('Seluruh data akun akan dihapus. Masukkan kata sandi Anda untuk mengonfirmasi.') }}
            </p>

            <div class="mt-6">
                <x-input-label for="password" value="{{ __('Kata sandi') }}" class="sr-only" />
                <x-text-input id="password" name="password" type="password" class="block w-full sm:w-3/4" placeholder="{{ __('Kata sandi') }}" />
                <x-input-error :messages="$errors->userDeletion->get('password')" class="mt-2" />
            </div>

            <div class="mt-7 flex flex-wrap justify-end gap-3 border-t border-line pt-6">
                <x-secondary-button x-on:click="$dispatch('close')">{{ __('Batal') }}</x-secondary-button>
                <x-danger-button>{{ __('Ya, hapus akun') }}</x-danger-button>
            </div>
        </form>
    </x-modal>
</div>
