@php
    $selectedFacilities = old('facilities', $room?->facilities ?? []);
    $selectedStatus = old('status', $room?->status ?? \App\Models\Room::STATUS_AVAILABLE);
    $selectedPropertyId = old('property_id', $property?->id ?? $room?->property_id);
    $cancelRoute = $property ? route('admin.properties.rooms.index', $property) : route('admin.rooms.index');
@endphp

<form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="panel space-y-7 p-5 sm:p-8">
    @csrf
    @if ($method)
        @method($method)
    @endif

    <div class="flex items-center gap-3 border-b border-line pb-5">
        <span class="text-[11px] font-semibold uppercase tracking-[0.18em] text-slate-400">01</span>
        <h2 class="display text-2xl">Detail kamar</h2>
    </div>

    <div class="grid grid-cols-1 gap-6 sm:grid-cols-2">
        @if (! $property)
            <x-ui.field label="Properti" for="property_id" class="sm:col-span-2">
                <select id="property_id" name="property_id" required class="field">
                    <option value="">Pilih properti</option>
                    @foreach ($properties as $p)
                        <option value="{{ $p->id }}" @selected((int) $selectedPropertyId === $p->id)>{{ $p->name }}</option>
                    @endforeach
                </select>
            </x-ui.field>
        @endif

        <x-ui.field label="Nomor kamar" for="room_number">
            <input type="text" id="room_number" name="room_number" value="{{ old('room_number', $room?->room_number) }}" required class="field" placeholder="Contoh: A-01">
        </x-ui.field>

        <x-ui.field label="Tipe kamar" for="type">
            <input type="text" id="type" name="type" value="{{ old('type', $room?->type) }}" required class="field" placeholder="Standar / Deluxe">
        </x-ui.field>

        <x-ui.field label="Harga sewa per bulan (Rp)" for="price_monthly">
            <input type="number" id="price_monthly" name="price_monthly" min="0" step="1000" value="{{ old('price_monthly', $room?->price_monthly) }}" required class="field tabular-nums" placeholder="1500000">
        </x-ui.field>

        <x-ui.field label="Status kamar" for="status">
            <select id="status" name="status" required class="field">
                @foreach ($statuses as $status)
                    <option value="{{ $status }}" @selected($selectedStatus === $status)>{{ Str::headline($status) }}</option>
                @endforeach
            </select>
        </x-ui.field>
    </div>

    <div class="border-t border-line pt-6">
        <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Fasilitas</p>
        <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($facilities as $facility)
                <label class="flex cursor-pointer items-center gap-2.5 text-[13px] text-muted transition-colors hover:text-ink">
                    <input type="checkbox" name="facilities[]" value="{{ $facility }}"
                           @checked(in_array($facility, $selectedFacilities, true))
                           class="h-4 w-4 border-line bg-paper text-ink focus:ring-0 focus:ring-offset-0">
                    {{ $facility }}
                </label>
            @endforeach
        </div>
    </div>

    <div class="border-t border-line pt-6">
        <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Foto kamar</p>
        <p class="mt-1 text-xs text-muted">Opsional. JPG/PNG/WebP, maks 2MB. Ditampilkan di katalog publik.</p>

        @if ($room?->photo_path)
            <div class="mt-4 flex items-start gap-4">
                <img src="{{ asset('storage/'.$room->photo_path) }}" alt="Foto kamar {{ $room->room_number }}" class="h-24 w-36 rounded-xl border border-slate-200 object-cover">
                <label class="flex cursor-pointer items-center gap-2 text-[13px] text-muted">
                    <input type="checkbox" name="remove_photo" value="1" class="h-4 w-4 border-line bg-paper text-ink focus:ring-0 focus:ring-offset-0">
                    Hapus foto saat ini
                </label>
            </div>
        @endif

        <div class="mt-4">
            <label for="photo" class="label">Foto utama</label>
            <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp" class="field file:mr-4 file:rounded-lg file:border-0 file:bg-blue-50 file:px-4 file:py-2 file:text-xs file:font-semibold file:text-[#254EDB] hover:file:bg-blue-100">
            @error('photo')
                <p class="mt-2 text-xs font-medium text-alert">{{ $message }}</p>
            @enderror
        </div>

        @if ($room && $room->photos->isNotEmpty())
            <div class="mt-5">
                <p class="label">Galeri foto tambahan ({{ $room->photos->count() }})</p>
                <div class="mt-2 grid grid-cols-2 gap-3 sm:grid-cols-4">
                    @foreach ($room->photos as $galleryPhoto)
                        <div class="space-y-1.5 rounded-xl border border-slate-200 p-2">
                            <img src="{{ asset('storage/'.$galleryPhoto->path) }}" alt="Galeri kamar {{ $room->room_number }}" class="h-20 w-full rounded-lg object-cover">
                            <label class="flex cursor-pointer items-center gap-1.5 text-[11px] text-muted">
                                <input type="checkbox" name="remove_photos[]" value="{{ $galleryPhoto->id }}" class="h-3.5 w-3.5 border-line bg-paper text-ink focus:ring-0 focus:ring-offset-0">
                                Hapus
                            </label>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="mt-4">
            <label for="photos" class="label">Tambah foto galeri (bisa pilih banyak, maks 10)</label>
            <input type="file" id="photos" name="photos[]" multiple accept="image/jpeg,image/png,image/webp" class="field file:mr-4 file:rounded-lg file:border-0 file:bg-blue-50 file:px-4 file:py-2 file:text-xs file:font-semibold file:text-[#254EDB] hover:file:bg-blue-100">
            @error('photos')
                <p class="mt-2 text-xs font-medium text-alert">{{ $message }}</p>
            @enderror
            @error('photos.*')
                <p class="mt-2 text-xs font-medium text-alert">{{ $message }}</p>
            @enderror
        </div>
    </div>

    <div class="flex flex-wrap items-center gap-4 border-t border-line pt-6">
        <x-ui.button type="submit">{{ $room ? 'Simpan perubahan' : 'Simpan kamar' }} <x-ui.icon name="arrow-right" /></x-ui.button>
        <a href="{{ $cancelRoute }}" class="link text-xs">Batal</a>
    </div>
</form>
