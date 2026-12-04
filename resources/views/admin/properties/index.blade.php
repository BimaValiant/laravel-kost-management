<x-app-layout>
    <x-slot name="header">
        <h1 class="display text-4xl leading-none sm:text-5xl">Properti</h1>
    </x-slot>

    <div class="space-y-7">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <p class="max-w-lg text-sm leading-relaxed text-muted">Kelola bangunan, alamat, dan kamar yang terdapat di dalamnya.</p>
            <x-ui.button :href="route('admin.properties.create')">
                <x-ui.icon name="plus" /> Tambah properti
            </x-ui.button>
        </div>

        @include('admin.partials.messages')

        <form method="GET" action="{{ route('admin.properties.index') }}" class="flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="min-w-[240px] flex-1 space-y-1.5">
                <label for="search" class="block text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Cari properti</label>
                <input type="text" id="search" name="search" value="{{ $search }}" placeholder="Nama, alamat, atau deskripsi" class="field py-2">
            </div>
            <x-ui.button type="submit">Terapkan</x-ui.button>
            @if ($search !== '')
                <a href="{{ route('admin.properties.index') }}" class="link text-xs">Reset</a>
            @endif
        </form>

        <x-ui.panel flush>
            @if ($properties->isEmpty())
                <x-ui.empty message="Belum ada properti terdaftar. Tambahkan properti pertama untuk mulai mengelola kamar." />
            @else
                <div class="hidden overflow-x-auto md:block">
                    <table class="table-ui">
                        <thead>
                            <tr>
                                <th class="th-ui w-12">No</th>
                                <th class="th-ui">Nama properti</th>
                                <th class="th-ui">Alamat</th>
                                <th class="th-ui text-center">Kamar</th>
                                <th class="th-ui text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($properties as $property)
                                <tr class="row-hover">
                                    <td class="td-ui text-[11px] font-medium tabular-nums text-slate-400">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</td>
                                    <td class="td-ui">
                                        <p class="text-[13px] font-semibold">{{ $property->name }}</p>
                                        <p class="mt-1 max-w-md text-[11px] leading-relaxed text-muted">{{ Str::limit($property->description, 80) ?: 'Tidak ada deskripsi' }}</p>
                                    </td>
                                    <td class="td-ui max-w-[260px] text-xs text-muted">{{ $property->address }}</td>
                                    <td class="td-ui text-center text-xs font-medium tabular-nums">{{ str_pad((string) $property->rooms_count, 2, '0', STR_PAD_LEFT) }}</td>
                                    <td class="td-ui">
                                        <div class="flex items-center justify-end gap-4 text-[11px] font-semibold">
                                            <a href="{{ route('admin.properties.rooms.index', $property) }}" class="link">Kamar</a>
                                            <a href="{{ route('admin.properties.edit', $property) }}" class="link">Edit</a>
                                            <form method="POST" action="{{ route('admin.properties.destroy', $property) }}" onsubmit="return confirm('Hapus properti ini?')">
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
                    @foreach ($properties as $property)
                        <div class="space-y-3 p-5">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="text-[11px] font-semibold uppercase tracking-[0.18em] text-slate-400">No. {{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</p>
                                    <h3 class="display mt-1.5 text-2xl">{{ $property->name }}</h3>
                                </div>
                                <x-ui.badge>{{ $property->rooms_count }} kamar</x-ui.badge>
                            </div>
                            <p class="text-xs leading-relaxed text-muted">{{ $property->address }}</p>
                            <div class="flex flex-wrap gap-4 pt-1 text-[11px] font-semibold">
                                <a href="{{ route('admin.properties.rooms.index', $property) }}" class="link">Kelola kamar &rarr;</a>
                                <a href="{{ route('admin.properties.edit', $property) }}" class="link">Edit</a>
                                <form method="POST" action="{{ route('admin.properties.destroy', $property) }}" onsubmit="return confirm('Hapus properti ini?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-alert">Hapus</button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($properties instanceof \Illuminate\Contracts\Pagination\Paginator)
                <div class="border-t border-line px-5 py-4">{{ $properties->links() }}</div>
            @endif
        </x-ui.panel>
    </div>
</x-app-layout>
