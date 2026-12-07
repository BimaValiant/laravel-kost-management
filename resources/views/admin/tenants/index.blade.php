<x-app-layout>
    <x-slot name="header">
        <h1 class="display text-4xl leading-none sm:text-5xl">Penghuni</h1>
    </x-slot>

    <div class="space-y-7">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <p class="max-w-lg text-sm leading-relaxed text-muted">Daftar penghuni beserta kontrak yang sedang berjalan.</p>
            <x-ui.button :href="route('admin.contracts.create')">
                <x-ui.icon name="plus" /> Daftarkan penghuni
            </x-ui.button>
        </div>

        @include('admin.partials.messages')

        <form method="GET" action="{{ route('admin.tenants.index') }}" class="flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="min-w-[220px] flex-1 space-y-1.5">
                <label for="search" class="block text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Cari penghuni</label>
                <input type="text" id="search" name="search" value="{{ $search }}" placeholder="Nama, email, atau no. HP" class="field py-2">
            </div>
            <div class="min-w-[180px] space-y-1.5">
                <label for="contract_status" class="block text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Kontrak aktif</label>
                <select id="contract_status" name="contract_status" class="field py-2">
                    <option value="">Semua</option>
                    <option value="active" @selected($contractStatus === 'active')>Ada kontrak aktif</option>
                    <option value="none" @selected($contractStatus === 'none')>Tidak ada kontrak</option>
                </select>
            </div>
            <x-ui.button type="submit">Terapkan</x-ui.button>
            @if ($search !== '' || $contractStatus !== '')
                <a href="{{ route('admin.tenants.index') }}" class="link text-xs">Reset</a>
            @endif
        </form>

        <x-ui.panel title="Impor & ekspor penghuni" eyebrow="Data">
            <div class="grid gap-5 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
                <div>
                    <p class="text-sm leading-relaxed text-muted">
                        Ekspor data penghuni beserta kontrak aktifnya, atau impor banyak penghuni sekaligus.
                        Kolom impor: <span class="font-mono text-[11px]">nama, email, telepon, password, property_id/properti, nomor_kamar, tanggal_mulai, tanggal_selesai, jatuh_tempo, harga_sewa, status</span>.
                        Email yang sudah terdaftar akan diperbarui tanpa mengganti password bila kolom password dikosongkan.
                    </p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <x-ui.button :href="route('admin.tenants.export')" variant="ghost">
                            <x-ui.icon name="download" /> Export CSV
                        </x-ui.button>
                        <x-ui.button :href="route('admin.tenants.import-template')" variant="ghost">
                            <x-ui.icon name="file" /> Template CSV
                        </x-ui.button>
                    </div>
                </div>
                <form method="POST" action="{{ route('admin.tenants.import') }}" enctype="multipart/form-data" class="space-y-3 rounded-xl border border-slate-200 bg-slate-50/60 p-4">
                    @csrf
                    <x-ui.field label="File CSV" for="tenants_import" hint="Maksimal 5 MB. Kontrak dibuat hanya bila kamar tersedia.">
                        <input type="file" id="tenants_import" name="file" accept=".csv,text/csv" required class="field py-2">
                    </x-ui.field>
                    <x-ui.button type="submit">Impor penghuni</x-ui.button>
                </form>
            </div>
        </x-ui.panel>

        <x-ui.panel flush>
            @if ($tenants->isEmpty())
                <x-ui.empty message="Tidak ada penghuni yang cocok dengan filter." />
            @else
                <div class="hidden overflow-x-auto md:block">
                    <table class="table-ui">
                        <thead>
                            <tr>
                                <th class="th-ui w-12">No</th>
                                <th class="th-ui">Nama</th>
                                <th class="th-ui">Email</th>
                                <th class="th-ui">Kontrak aktif</th>
                                <th class="th-ui">Bergabung</th>
                                <th class="th-ui text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($tenants as $tenant)
                                @php $active = $tenant->activeContract; @endphp
                                <tr class="row-hover">
                                    <td class="td-ui text-[11px] font-medium tabular-nums text-slate-400">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</td>
                                    <td class="td-ui">
                                        <p class="text-[13px] font-semibold">{{ $tenant->name }}</p>
                                        @if ($tenant->phone)
                                            <p class="mt-0.5 text-[11px] text-muted">{{ $tenant->phone }}</p>
                                        @endif
                                    </td>
                                    <td class="td-ui text-xs text-muted">{{ $tenant->email }}</td>
                                    <td class="td-ui">
                                        @if ($active)
                                            <a href="{{ route('admin.contracts.index') }}#contract-{{ $active->id }}"
                                               class="inline-flex items-center gap-1.5 rounded-full border border-blue-200 bg-blue-50 px-2.5 py-1 text-[11px] font-semibold text-[#254EDB] transition-colors hover:border-[#254EDB]/30 hover:bg-blue-100">
                                                <span class="h-1.5 w-1.5 rounded-full bg-[#254EDB]"></span>
                                                {{ $active->room->room_number }} &middot; {{ $active->room->property->name }}
                                            </a>
                                        @else
                                            <span class="inline-flex items-center rounded-full border border-slate-200 bg-slate-50 px-2.5 py-1 text-[11px] font-medium text-slate-500">Tidak Ada Kontrak</span>
                                        @endif
                                    </td>
                                    <td class="td-ui whitespace-nowrap text-xs text-muted">{{ $tenant->created_at->format('d M Y') }}</td>
                                    <td class="td-ui text-right">
                                        <div class="flex items-center justify-end gap-4 text-[11px] font-semibold">
                                            <a href="{{ route('admin.tenants.show', $tenant) }}" class="link">Detail</a>
                                            <a href="{{ route('admin.tenants.edit', $tenant) }}" class="link">Edit</a>
                                            <form method="POST" action="{{ route('admin.tenants.destroy', $tenant) }}" onsubmit="return confirm('Hapus penghuni ini? Tindakan ini tidak dapat dibatalkan.')">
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
                    @foreach ($tenants as $tenant)
                        @php $active = $tenant->activeContract; @endphp
                        <div class="space-y-4 p-5">
                            <div class="flex items-start justify-between gap-4">
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold">{{ $tenant->name }}</p>
                                    <p class="mt-1 truncate text-[11px] text-muted">{{ $tenant->email }}</p>
                                    @if ($tenant->phone)
                                        <p class="mt-1 text-[11px] text-muted">{{ $tenant->phone }}</p>
                                    @endif
                                </div>
                                @if ($active)
                                    <a href="{{ route('admin.contracts.index') }}#contract-{{ $active->id }}"
                                       class="shrink-0 inline-flex items-center gap-1.5 rounded-full border border-blue-200 bg-blue-50 px-2.5 py-1 text-[11px] font-semibold text-[#254EDB]">
                                        {{ $active->room->room_number }} &middot; {{ $active->room->property->name }}
                                    </a>
                                @else
                                    <span class="shrink-0 inline-flex items-center rounded-full border border-slate-200 bg-slate-50 px-2.5 py-1 text-[11px] font-medium text-slate-500">Tidak Ada Kontrak</span>
                                @endif
                            </div>
                            <p class="text-[11px] font-semibold uppercase tracking-[0.18em] text-slate-400">Bergabung {{ $tenant->created_at->format('d M Y') }}</p>
                            <div class="flex flex-wrap gap-4 pt-1 text-[11px] font-semibold">
                                <a href="{{ route('admin.tenants.show', $tenant) }}" class="link">Detail</a>
                                <a href="{{ route('admin.tenants.edit', $tenant) }}" class="link">Edit</a>
                                <form method="POST" action="{{ route('admin.tenants.destroy', $tenant) }}" onsubmit="return confirm('Hapus penghuni ini?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-alert">Hapus</button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="border-t border-line px-5 py-4">{{ $tenants->links() }}</div>
            @endif
        </x-ui.panel>
    </div>
</x-app-layout>
