<x-app-layout>
    <x-slot name="header">
        <h1 class="display text-4xl leading-none sm:text-5xl">Tambah properti</h1>
    </x-slot>

    <div class="max-w-3xl space-y-6">
        @include('admin.partials.messages')

        <form method="POST" action="{{ route('admin.properties.store') }}" class="panel space-y-7 p-5 sm:p-8">
            @csrf

            <div class="flex items-center gap-3 border-b border-line pb-5">
                <span class="text-[11px] font-semibold uppercase tracking-[0.18em] text-slate-400">01</span>
                <h2 class="display text-2xl">Identitas properti</h2>
            </div>

            <x-ui.field label="Nama properti" for="name">
                <input type="text" id="name" name="name" value="{{ old('name') }}" required class="field" placeholder="Contoh: Kost Melati">
            </x-ui.field>

            <x-ui.field label="Alamat lengkap" for="address">
                <textarea id="address" name="address" rows="2" required class="field" placeholder="Jalan, nomor, kecamatan, kota">{{ old('address') }}</textarea>
            </x-ui.field>

            <x-ui.field label="Deskripsi" for="description" hint="Opsional. Informasi tambahan seperti lingkungan atau aturan hunian.">
                <textarea id="description" name="description" rows="4" class="field" placeholder="Ceritakan sedikit tentang properti ini">{{ old('description') }}</textarea>
            </x-ui.field>

            <div class="flex flex-wrap items-center gap-4 border-t border-line pt-6">
                <x-ui.button type="submit">Simpan properti <x-ui.icon name="arrow-right" /></x-ui.button>
                <a href="{{ route('admin.properties.index') }}" class="link text-xs">Batal</a>
            </div>
        </form>
    </div>
</x-app-layout>
