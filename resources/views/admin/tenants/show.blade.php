<x-app-layout>
    <x-slot name="header">
        <h1 class="display text-4xl leading-none sm:text-5xl">Detail Penghuni</h1>
    </x-slot>

    <div class="space-y-7">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <a href="{{ route('admin.tenants.index') }}" class="group inline-flex items-center gap-2 border-b border-line pb-1 text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500 transition-colors hover:border-ink hover:text-ink">
                <x-ui.icon name="arrow-left" class="h-3.5 w-3.5" /> Kembali ke penghuni
            </a>
            <div class="flex flex-wrap gap-3">
                <x-ui.button variant="quiet" :href="route('admin.tenants.edit', $tenant)">Edit Penghuni</x-ui.button>
            </div>
        </div>

        @include('admin.partials.messages')

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <x-ui.panel class="lg:col-span-1" title="Profil" eyebrow="Penghuni">
                <dl class="space-y-4 text-sm">
                    <div>
                        <dt class="eyebrow">Nama</dt>
                        <dd class="mt-1.5 font-semibold text-slate-900">{{ $tenant->name }}</dd>
                    </div>
                    <div>
                        <dt class="eyebrow">Email</dt>
                        <dd class="mt-1.5 text-slate-700">{{ $tenant->email }}</dd>
                    </div>
                    <div>
                        <dt class="eyebrow">No. HP / WA</dt>
                        <dd class="mt-1.5 text-slate-700">{{ $tenant->phone ?: '-' }}</dd>
                    </div>
                    <div>
                        <dt class="eyebrow">Bergabung</dt>
                        <dd class="mt-1.5 text-slate-700">{{ $tenant->created_at->format('d M Y') }}</dd>
                    </div>
                    <div>
                        <dt class="eyebrow">Status Kontrak</dt>
                        <dd class="mt-2">
                            @if ($tenant->activeContract)
                                <a href="{{ route('admin.contracts.index') }}#contract-{{ $tenant->activeContract->id }}"
                                   class="inline-flex items-center gap-1.5 rounded-full border border-blue-200 bg-blue-50 px-2.5 py-1 text-[11px] font-semibold text-[#254EDB]">
                                    <span class="h-1.5 w-1.5 rounded-full bg-[#254EDB]"></span>
                                    {{ $tenant->activeContract->room->room_number }} &middot; {{ $tenant->activeContract->room->property->name }}
                                </a>
                            @else
                                <span class="inline-flex items-center rounded-full border border-slate-200 bg-slate-50 px-2.5 py-1 text-[11px] font-medium text-slate-500">Tidak Ada Kontrak</span>
                            @endif
                        </dd>
                    </div>
                </dl>
            </x-ui.panel>

            <x-ui.panel class="lg:col-span-2" title="Riwayat Kontrak" eyebrow="Kontrak" flush>
                @if ($tenant->contracts->isEmpty())
                    <x-ui.empty message="Penghuni ini belum memiliki riwayat kontrak." />
                @else
                    <div class="overflow-x-auto">
                        <table class="table-ui">
                            <thead>
                                <tr>
                                    <th class="th-ui">Kamar</th>
                                    <th class="th-ui">Periode</th>
                                    <th class="th-ui">Status</th>
                                    <th class="th-ui text-right">Dokumen</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($tenant->contracts as $contract)
                                    <tr class="row-hover">
                                        <td class="td-ui text-xs">{{ $contract->room->room_number }} &middot; {{ $contract->room->property->name }}</td>
                                        <td class="td-ui whitespace-nowrap text-xs tabular-nums">{{ $contract->start_date->format('d M Y') }} &ndash; {{ $contract->end_date->format('d M Y') }}</td>
                                        <td class="td-ui">
                                            <x-ui.badge :tone="$contract->isActive() ? 'live' : 'quiet'">{{ Str::headline($contract->status) }}</x-ui.badge>
                                        </td>
                                        <td class="td-ui text-right">
                                            <div class="flex items-center justify-end gap-4 text-[11px] font-semibold">
                                                <a href="{{ route('admin.contracts.edit', $contract) }}" class="link">Kontrak</a>
                                                @if ($contract->ktp_photo_path)
                                                    <a href="{{ route('files.show', ['type' => 'ktp', 'filename' => basename($contract->ktp_photo_path)]) }}" target="_blank" class="text-[#254EDB] underline decoration-[#254EDB]/30 underline-offset-4 hover:text-[#1E40AF]">Foto KTP</a>
                                                @else
                                                    <span class="text-slate-400">-</span>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-ui.panel>
        </div>
    </div>
</x-app-layout>
