@php
    $testimonial = $testimonial ?? null;
    $action = $testimonial
        ? route('admin.testimonials.update', $testimonial)
        : route('admin.testimonials.store');
@endphp

<form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="panel space-y-6 p-5 sm:p-8">
    @csrf
    @if ($testimonial)
        @method('PUT')
    @endif

    <div class="grid gap-5 sm:grid-cols-2">
        <x-ui.field label="Nama penghuni" for="name">
            <input id="name" type="text" name="name" value="{{ old('name', $testimonial?->name) }}" required class="field">
        </x-ui.field>

        <x-ui.field label="Keterangan / asal" for="role" hint="Contoh: Penghuni Kost Melati">
            <input id="role" type="text" name="role" value="{{ old('role', $testimonial?->role) }}" class="field">
        </x-ui.field>
    </div>

    <x-ui.field label="Isi testimoni" for="quote">
        <textarea id="quote" name="quote" rows="4" required class="field">{{ old('quote', $testimonial?->quote) }}</textarea>
    </x-ui.field>

    <div class="grid gap-5 sm:grid-cols-2">
        <x-ui.field label="Rating" for="rating">
            <select id="rating" name="rating" class="field">
                @for ($rating = 5; $rating >= 1; $rating--)
                    <option value="{{ $rating }}" @selected((int) old('rating', $testimonial?->rating ?? 5) === $rating)>{{ $rating }} bintang</option>
                @endfor
            </select>
        </x-ui.field>

        <x-ui.field label="Urutan tampil" for="sort_order" hint="Angka kecil tampil lebih dahulu.">
            <input id="sort_order" type="number" name="sort_order" min="0" max="9999" value="{{ old('sort_order', $testimonial?->sort_order ?? 0) }}" class="field">
        </x-ui.field>
    </div>

    <x-ui.field label="Foto (opsional)" for="photo" hint="Format gambar, maksimal 4 MB. Jika kosong, kartu testimoni memakai inisial nama.">
        <input id="photo" type="file" name="photo" accept="image/*" class="field">
        @if ($testimonial?->photo_path)
            <div class="mt-3 flex items-center gap-3">
                <img src="{{ asset('storage/'.$testimonial->photo_path) }}" alt="Foto {{ $testimonial->name }}" class="h-16 w-16 rounded-xl object-cover">
                <span class="text-xs text-muted">Foto saat ini. Unggah file baru untuk mengganti.</span>
            </div>
        @endif
    </x-ui.field>

    <label class="flex items-center gap-3 text-sm font-medium text-slate-700">
        <input type="checkbox" name="is_published" value="1" class="rounded border-slate-300 text-accent focus:ring-accent" @checked(old('is_published', $testimonial?->is_published ?? true))>
        Tampilkan testimoni di halaman publik
    </label>

    <div class="flex flex-wrap items-center gap-4 border-t border-line pt-6">
        <x-ui.button type="submit">Simpan testimoni <x-ui.icon name="arrow-right" /></x-ui.button>
        <a href="{{ route('admin.testimonials.index') }}" class="link text-xs">Batal</a>
    </div>
</form>
