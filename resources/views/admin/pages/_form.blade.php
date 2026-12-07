@php
    $page = $page ?? null;
    $action = $page
        ? route('admin.pages.update', $page)
        : route('admin.pages.store');
@endphp

<form method="POST" action="{{ $action }}" class="panel space-y-6 p-5 sm:p-8">
    @csrf
    @if ($page)
        @method('PUT')
    @endif

    <div class="grid gap-5 sm:grid-cols-2">
        <x-ui.field label="Judul halaman" for="title">
            <input id="title" type="text" name="title" value="{{ old('title', $page?->title) }}" required class="field">
        </x-ui.field>

        <x-ui.field label="Slug" for="slug" hint="Huruf kecil, angka, dan tanda hubung. Contoh: kebijakan-privasi">
            <input id="slug" type="text" name="slug" value="{{ old('slug', $page?->slug) }}" required class="field">
        </x-ui.field>
    </div>

    <x-ui.field label="Isi halaman" for="content" hint="Teks biasa. Baris baru akan dipertahankan saat ditampilkan.">
        <textarea id="content" name="content" rows="16" required class="field">{{ old('content', $page?->content) }}</textarea>
    </x-ui.field>

    <x-ui.field label="Meta deskripsi (opsional)" for="meta_description" hint="Ringkasan untuk mesin pencari, maksimal 300 karakter.">
        <textarea id="meta_description" name="meta_description" rows="2" class="field">{{ old('meta_description', $page?->meta_description) }}</textarea>
    </x-ui.field>

    <div class="grid gap-5 sm:grid-cols-2">
        <x-ui.field label="Urutan tampil" for="sort_order" hint="Angka kecil tampil lebih dahulu di footer.">
            <input id="sort_order" type="number" name="sort_order" min="0" max="9999" value="{{ old('sort_order', $page?->sort_order ?? 0) }}" class="field">
        </x-ui.field>
    </div>

    <div class="space-y-3">
        <label class="flex items-center gap-3 text-sm font-medium text-slate-700">
            <input type="checkbox" name="is_published" value="1" class="rounded border-slate-300 text-accent focus:ring-accent" @checked(old('is_published', $page?->is_published ?? true))>
            Terbitkan halaman
        </label>
        <label class="flex items-center gap-3 text-sm font-medium text-slate-700">
            <input type="checkbox" name="show_in_footer" value="1" class="rounded border-slate-300 text-accent focus:ring-accent" @checked(old('show_in_footer', $page?->show_in_footer ?? true))>
            Tampilkan tautan di footer situs
        </label>
    </div>

    <div class="flex flex-wrap items-center gap-4 border-t border-line pt-6">
        <x-ui.button type="submit">Simpan halaman <x-ui.icon name="arrow-right" /></x-ui.button>
        @if ($page?->is_published)
            <a href="{{ route('pages.show', $page) }}" target="_blank" class="link text-xs">Lihat halaman</a>
        @endif
        <a href="{{ route('admin.pages.index') }}" class="link text-xs">Batal</a>
    </div>
</form>
