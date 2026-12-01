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

        <x-ui.panel flush>
            @if ($tenants->isEmpty())
                <x-ui.empty message="Belum ada penghuni terdaftar. Daftarkan penghuni baru melalui menu kontrak." />
            @else
                <div class="hidden overflow-x-auto md:block">
                    <table class="table-ui">
                        <thead>
                            <tr>
                                <th class="th-ui w-12">No</th>
                                <th class="th-ui">Nama</th>
                                <th class="th-ui">Email</th>
                                <th class="th-ui text-center">Kontrak aktif</th>
                                <th class="th-ui">Bergabung</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($tenants as $tenant)
                                <tr class="row-hover">
                                    <td class="td-ui text-[11px] font-medium tabular-nums text-slate-400">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</td>
                                    <td class="td-ui text-[13px] font-semibold">{{ $tenant->name }}</td>
                                    <td class="td-ui text-xs text-muted">{{ $tenant->email }}</td>
                                    <td class="td-ui text-center">
                                        <x-ui.badge :tone="$tenant->contracts_active_count > 0 ? 'live' : 'quiet'">{{ $tenant->contracts_active_count }}</x-ui.badge>
                                    </td>
                                    <td class="td-ui whitespace-nowrap text-xs text-muted">{{ $tenant->created_at->format('d M Y') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="divide-y divide-line md:hidden">
                    @foreach ($tenants as $tenant)
                        <div class="flex items-start justify-between gap-4 p-5">
                            <div class="min-w-0">
                                <p class="text-sm font-semibold">{{ $tenant->name }}</p>
                                <p class="mt-1 truncate text-[11px] text-muted">{{ $tenant->email }}</p>
                                <p class="mt-2 text-[11px] font-semibold uppercase tracking-[0.18em] text-slate-400">Bergabung {{ $tenant->created_at->format('d M Y') }}</p>
                            </div>
                            <x-ui.badge :tone="$tenant->contracts_active_count > 0 ? 'live' : 'quiet'">{{ $tenant->contracts_active_count }} aktif</x-ui.badge>
                        </div>
                    @endforeach
                </div>

                <div class="border-t border-line px-5 py-4">{{ $tenants->links() }}</div>
            @endif
        </x-ui.panel>
    </div>
</x-app-layout>
