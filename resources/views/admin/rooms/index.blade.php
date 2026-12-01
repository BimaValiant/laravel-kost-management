<x-app-layout>
    <x-slot name="header">
        <h1 class="display text-4xl leading-none sm:text-5xl">Kamar <span class="text-muted">/ {{ $property->name }}</span></h1>
    </x-slot>

    <div class="space-y-7">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <a href="{{ route('admin.properties.index') }}" class="group inline-flex items-center gap-2 border-b border-line pb-1 text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500 transition-colors hover:border-ink hover:text-ink">
                <x-ui.icon name="arrow-left" class="h-3.5 w-3.5" /> Kembali ke properti
            </a>
            <x-ui.button :href="route('admin.properties.rooms.create', $property)">
                <x-ui.icon name="plus" /> Tambah kamar
            </x-ui.button>
        </div>

        @include('admin.partials.messages')

        <x-ui.panel flush>
            @if ($rooms->isEmpty())
                <x-ui.empty message="Belum ada kamar pada properti ini. Tambahkan kamar pertama untuk mulai mengelola hunian." />
            @else
                <div class="hidden overflow-x-auto md:block">
                    <table class="table-ui">
                        <thead>
                            <tr>
                                <th class="th-ui w-12">No</th>
                                <th class="th-ui">Kamar</th>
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
                                        <div class="flex items-center justify-end gap-4 text-[11px] font-semibold">
                                            <a href="{{ route('admin.properties.rooms.edit', [$property, $room]) }}" class="link">Edit</a>
                                            <form method="POST" action="{{ route('admin.properties.rooms.destroy', [$property, $room]) }}" onsubmit="return confirm('Hapus kamar ini?')">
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
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="text-[11px] font-semibold uppercase tracking-[0.18em] text-slate-400">Kamar {{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</p>
                                    <h3 class="display mt-1 text-2xl">{{ $room->room_number }}</h3>
                                    <p class="mt-0.5 text-[11px] text-muted">{{ $room->type }}</p>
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
                                <a href="{{ route('admin.properties.rooms.edit', [$property, $room]) }}" class="btn-quiet px-3 py-2">Edit</a>
                            </form>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-ui.panel>
    </div>
</x-app-layout>
