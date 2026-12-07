<x-app-layout>
    <x-slot name="header">
        <h1 class="display text-4xl leading-none sm:text-5xl">
            Kamar
            @if ($property)
                <span class="text-muted">/ {{ $property->name }}</span>
            @endif
        </h1>
    </x-slot>

    <div class="space-y-7">
        <div class="flex flex-wrap items-end justify-between gap-4">
            @if ($property)
                <a href="{{ route('admin.properties.index') }}" class="group inline-flex items-center gap-2 border-b border-line pb-1 text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500 transition-colors hover:border-ink hover:text-ink">
                    <x-ui.icon name="arrow-left" class="h-3.5 w-3.5" /> Kembali ke properti
                </a>
                <x-ui.button :href="route('admin.properties.rooms.create', $property)">
                    <x-ui.icon name="plus" /> Tambah kamar
                </x-ui.button>
            @else
                <p class="max-w-lg text-sm leading-relaxed text-muted">Daftar seluruh kamar dari semua properti. Kelola status, harga, fasilitas, dan ketersediaan.</p>
                <x-ui.button :href="route('admin.rooms.create')">
                    <x-ui.icon name="plus" /> Tambah kamar
                </x-ui.button>
            @endif
        </div>

        @include('admin.partials.messages')

        <form method="GET" action="{{ $property ? route('admin.properties.rooms.index', $property) : route('admin.rooms.index') }}" class="grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm md:grid-cols-[1fr_180px_220px_auto_auto] md:items-end">
            <div class="space-y-1.5">
                <label for="search" class="block text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Cari kamar</label>
                <input type="text" id="search" name="search" value="{{ $search ?? '' }}" placeholder="Nomor, tipe, properti" class="field py-2">
            </div>
            <div class="space-y-1.5">
                <label for="status" class="block text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Status</label>
                <select id="status" name="status" class="field py-2">
                    <option value="">Semua status</option>
                    @foreach (($statuses ?? \App\Models\Room::STATUSES) as $opt)
                        <option value="{{ $opt }}" @selected(($status ?? '') === $opt)>{{ Str::headline($opt) }}</option>
                    @endforeach
                </select>
            </div>
            @if (! $property)
                <div class="space-y-1.5">
                    <label for="property_id" class="block text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Properti</label>
                    <select id="property_id" name="property_id" class="field py-2">
                        <option value="">Semua properti</option>
                        @foreach ($properties as $p)
                            <option value="{{ $p->id }}" @selected((int) $selectedProperty === $p->id)>{{ $p->name }}</option>
                        @endforeach
                    </select>
                </div>
            @else
                <div class="hidden md:block"></div>
            @endif
            <x-ui.button type="submit">Terapkan</x-ui.button>
            @if (($search ?? '') !== '' || ($status ?? '') !== '' || (! $property && $selectedProperty))
                <a href="{{ $property ? route('admin.properties.rooms.index', $property) : route('admin.rooms.index') }}" class="link text-xs md:pb-3">Reset</a>
            @endif
        </form>

        <x-ui.panel title="Impor & ekspor kamar" eyebrow="Data" class="!p-0">
            <div class="grid gap-5 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
                <div>
                    <p class="text-sm leading-relaxed text-muted">
                        Unduh seluruh kamar ke CSV atau impor banyak kamar sekaligus.
                        Impor memakai kolom <span class="font-mono text-[11px]">property_id/properti, nomor_kamar, tipe, harga_bulanan, fasilitas, status</span>.
                        Baris dengan nomor kamar yang sama akan diperbarui.
                    </p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <x-ui.button :href="route('admin.rooms.export', ['property_id' => $property?->id ?? ($selectedProperty ?: null)])" variant="ghost">
                            <x-ui.icon name="download" /> Export CSV
                        </x-ui.button>
                        <x-ui.button :href="route('admin.rooms.import-template')" variant="ghost">
                            <x-ui.icon name="file" /> Template CSV
                        </x-ui.button>
                    </div>
                </div>
                <form method="POST" action="{{ route('admin.rooms.import') }}" enctype="multipart/form-data" class="space-y-3 rounded-xl border border-slate-200 bg-slate-50/60 p-4">
                    @csrf
                    <x-ui.field label="File CSV" for="rooms_import" hint="Maksimal 5 MB.">
                        <input type="file" id="rooms_import" name="file" accept=".csv,text/csv" required class="field py-2">
                    </x-ui.field>
                    <x-ui.button type="submit">Impor kamar</x-ui.button>
                </form>
            </div>
        </x-ui.panel>

        <x-ui.panel flush>
            @if ($rooms->isEmpty())
                <x-ui.empty :message="$property ? 'Belum ada kamar pada properti ini. Tambahkan kamar pertama untuk mulai mengelola hunian.' : 'Belum ada kamar. Tambahkan kamar pertama dari properti yang tersedia.'" />
            @else
                <div class="hidden overflow-x-auto md:block">
                    <table class="table-ui">
                        <thead>
                            <tr>
                                <th class="th-ui w-12">No</th>
                                <th class="th-ui">Kamar</th>
                                @if (! $property)
                                    <th class="th-ui">Properti</th>
                                @endif
                                <th class="th-ui text-right">Harga / bulan</th>
                                <th class="th-ui">Fasilitas</th>
                                <th class="th-ui">Status</th>
                                <th class="th-ui text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rooms as $room)
                                <tr class="row-hover">
                                    <td class="td-ui text-[11px] font-medium tabular-nums text-slate-400">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</td>
                                    <td class="td-ui">
                                        <p class="text-[13px] font-semibold">{{ $room->room_number }}</p>
                                        <p class="mt-0.5 text-[11px] text-muted">{{ $room->type }}</p>
                                    </td>
                                    @if (! $property)
                                        <td class="td-ui text-xs text-muted">{{ $room->property->name ?? '-' }}</td>
                                    @endif
                                    <td class="td-ui whitespace-nowrap text-right text-[13px] font-semibold tabular-nums">{{ rupiah($room->price_monthly) }}</td>
                                    <td class="td-ui">
                                        <div class="flex max-w-xs flex-wrap gap-1.5">
                                            @forelse ($room->facilities ?? [] as $facility)
                                                <x-ui.badge>{{ $facility }}</x-ui.badge>
                                            @empty
                                                <span class="text-[11px] text-muted">&mdash;</span>
                                            @endforelse
                                        </div>
                                    </td>
                                    <td class="td-ui">
                                        <form method="POST" action="{{ route('admin.rooms.status', $room) }}">
                                            @csrf
                                            @method('PATCH')
                                            <select name="status" onchange="this.form.submit()" class="field w-auto min-w-[124px] py-1.5 text-[11px]">
                                                @foreach (\App\Models\Room::STATUSES as $status)
                                                    <option value="{{ $status }}" @selected($room->status === $status)>{{ Str::headline($status) }}</option>
                                                @endforeach
                                            </select>
                                        </form>
                                    </td>
                                    <td class="td-ui text-right">
                                        @php
                                            $editRoute = $property ? route('admin.properties.rooms.edit', [$property, $room]) : route('admin.rooms.edit', $room);
                                            $deleteRoute = $property ? route('admin.properties.rooms.destroy', [$property, $room]) : route('admin.rooms.destroy', $room);
                                        @endphp
                                        <div class="flex items-center justify-end gap-4 text-[11px] font-semibold">
                                            <a href="{{ $editRoute }}" class="link">Edit</a>
                                            <form method="POST" action="{{ $deleteRoute }}" onsubmit="return confirm('Hapus kamar ini?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-alert underline decoration-alert/30 underline-offset-4 hover:decoration-alert">Hapus</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="divide-y divide-line md:hidden">
                    @foreach ($rooms as $room)
                        <div class="space-y-4 p-5">
                            @php
                                $editRoute = $property ? route('admin.properties.rooms.edit', [$property, $room]) : route('admin.rooms.edit', $room);
                                $deleteRoute = $property ? route('admin.properties.rooms.destroy', [$property, $room]) : route('admin.rooms.destroy', $room);
                            @endphp
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="text-[11px] font-semibold uppercase tracking-[0.18em] text-slate-400">Kamar {{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</p>
                                    <h3 class="display mt-1 text-2xl">{{ $room->room_number }}</h3>
                                    <p class="mt-0.5 text-[11px] text-muted">{{ $room->type }}@if (! $property) &middot; {{ $room->property->name ?? '-' }}@endif</p>
                                </div>
                                <x-ui.badge :tone="$room->status === 'available' ? 'live' : 'quiet'">{{ Str::headline($room->status) }}</x-ui.badge>
                            </div>
                            <p class="display text-2xl tabular-nums">{{ rupiah($room->price_monthly) }}<span class="ml-1 font-sans text-[10px] text-muted">/ bulan</span></p>
                            @if (! empty($room->facilities))
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach ($room->facilities as $facility)
                                        <x-ui.badge>{{ $facility }}</x-ui.badge>
                                    @endforeach
                                </div>
                            @endif
                            <form method="POST" action="{{ route('admin.rooms.status', $room) }}" class="flex items-center gap-2">
                                @csrf
                                @method('PATCH')
                                <select name="status" onchange="this.form.submit()" class="field flex-1 py-2 text-xs">
                                    @foreach (\App\Models\Room::STATUSES as $status)
                                        <option value="{{ $status }}" @selected($room->status === $status)>{{ Str::headline($status) }}</option>
                                    @endforeach
                                </select>
                                <a href="{{ $editRoute }}" class="btn-quiet px-3 py-2">Edit</a>
                            </form>
                            <form method="POST" action="{{ $deleteRoute }}" onsubmit="return confirm('Hapus kamar ini?')" class="pt-1">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-[11px] font-semibold text-alert underline decoration-alert/30 underline-offset-4">Hapus kamar</button>
                            </form>
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($rooms instanceof \Illuminate\Contracts\Pagination\Paginator)
                <div class="border-t border-line px-5 py-4">{{ $rooms->links() }}</div>
            @endif
        </x-ui.panel>
    </div>
</x-app-layout>
