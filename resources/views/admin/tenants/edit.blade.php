<x-app-layout>
    <x-slot name="header">
        <h1 class="display text-4xl leading-none sm:text-5xl">Edit Penghuni</h1>
    </x-slot>

    <div class="max-w-3xl space-y-6">
        @include('admin.partials.messages')

        <form method="POST" action="{{ route('admin.tenants.update', $tenant) }}" class="space-y-6">
            @csrf
            @method('PUT')

            <section class="panel p-5 sm:p-8">
                <div class="flex items-center gap-3 border-b border-line pb-5">
                    <span class="text-[11px] font-semibold uppercase tracking-[0.18em] text-slate-400">01</span>
                    <h2 class="display text-2xl">Data Penghuni</h2>
                </div>

                <div class="mt-7 grid grid-cols-1 gap-6 sm:grid-cols-2">
                    <x-ui.field label="Nama" for="name" class="sm:col-span-2">
                        <input type="text" id="name" name="name" value="{{ old('name', $tenant->name) }}" required class="field">
                    </x-ui.field>

                    <x-ui.field label="Email" for="email">
                        <input type="email" id="email" name="email" value="{{ old('email', $tenant->email) }}" required class="field">
                    </x-ui.field>

                    <x-ui.field label="No. HP / WA" for="phone">
                        <input type="text" id="phone" name="phone" value="{{ old('phone', $tenant->phone) }}" class="field" placeholder="08xxxxxxxxxx">
                    </x-ui.field>

                    <x-ui.field label="Password Baru (opsional)" for="password" class="sm:col-span-2" hint="Kosongkan jika tidak ingin mengubah password. Isi minimal 8 karakter untuk reset password penghuni.">
                        <input type="password" id="password" name="password" autocomplete="new-password" class="field" placeholder="Minimal 8 karakter">
                    </x-ui.field>
                </div>
            </section>

            <div class="flex flex-wrap items-center gap-4 border-t border-line pt-6">
                <x-ui.button type="submit">Simpan perubahan <x-ui.icon name="arrow-right" /></x-ui.button>
                <a href="{{ route('admin.tenants.index') }}" class="link text-xs">Batal</a>
            </div>
        </form>
    </div>
</x-app-layout>
