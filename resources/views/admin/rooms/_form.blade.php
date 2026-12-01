@php
    $selectedFacilities = old('facilities', $room?->facilities ?? []);
    $selectedStatus = old('status', $room?->status ?? \App\Models\Room::STATUS_AVAILABLE);
@endphp

<form method="POST" action="{{ $action }}" class="panel space-y-7 p-5 sm:p-8">
    @csrf
    @if ($method)
        @method($method)
    @endif

    <div class="flex items-center gap-3 border-b border-line pb-5">
        <span class="text-[11px] font-semibold uppercase tracking-[0.18em] text-slate-400">01</span>
        <h2 class="display text-2xl">Detail kamar</h2>
    </div>

    <div class="grid grid-cols-1 gap-6 sm:grid-cols-2">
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

    <div class="flex flex-wrap items-center gap-4 border-t border-line pt-6">
        <x-ui.button type="submit">{{ $room ? 'Simpan perubahan' : 'Simpan kamar' }} <x-ui.icon name="arrow-right" /></x-ui.button>
        <a href="{{ route('admin.properties.rooms.index', $property) }}" class="link text-xs">Batal</a>
    </div>
</form>
