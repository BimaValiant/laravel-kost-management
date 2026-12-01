<x-app-layout>
    <x-slot name="header">
        <h1 class="display text-4xl leading-none sm:text-5xl">Kontrak</h1>
    </x-slot>

    <div class="space-y-7">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <p class="max-w-lg text-sm leading-relaxed text-muted">Data sewa, periode hunian, dan dokumen penghuni.</p>
            <x-ui.button :href="route('admin.contracts.create')">
                <x-ui.icon name="plus" /> Penghuni &amp; kontrak baru
            </x-ui.button>
        </div>

        @include('admin.partials.messages')

        <x-ui.panel flush>
            @if ($contracts->isEmpty())
                <x-ui.empty message="Belum ada kontrak. Daftarkan penghuni baru untuk membuat kontrak pertama." />
            @else
                <div class="hidden overflow-x-auto lg:block">
                    <table class="table-ui">
                        <thead>
                            <tr>
                                <th class="th-ui">Penghuni</th>
                                <th class="th-ui">Kamar</th>
                                <th class="th-ui">Periode</th>
                                <th class="th-ui">Jatuh tempo</th>
                                <th class="th-ui">Status</th>
                                <th class="th-ui text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($contracts as $contract)
                                <tr class="row-hover">
                                    <td class="td-ui">
                                        <p class="text-[13px] font-semibold">{{ $contract->user->name }}</p>
                                        <p class="mt-0.5 text-[11px] text-muted">{{ $contract->user->email }}</p>
                                    </td>
                                    <td class="td-ui text-xs">{{ $contract->room->room_number }} &middot; {{ $contract->room->property->name }}</td>
                                    <td class="td-ui whitespace-nowrap text-xs tabular-nums">{{ $contract->start_date->format('d M Y') }} &ndash; {{ $contract->end_date->format('d M Y') }}</td>
                                    <td class="td-ui whitespace-nowrap text-xs text-muted">Tanggal {{ $contract->due_day }}</td>
                                    <td class="td-ui">
                                        <x-ui.badge :tone="$contract->isActive() ? 'live' : 'quiet'">{{ Str::headline($contract->status) }}</x-ui.badge>
                                    </td>
                                    <td class="td-ui text-right">
                                        <div class="flex items-center justify-end gap-4 text-[11px] font-semibold">
                                            <a href="{{ route('admin.contracts.edit', $contract) }}" class="link">Edit</a>
                                            @if ($contract->ktp_photo_path)
                                                <a href="{{ route('files.show', ['type' => 'ktp', 'filename' => basename($contract->ktp_photo_path)]) }}" target="_blank" class="link">KTP</a>
                                            @endif
                                            @if ($contract->isActive())
                                                <form method="POST" action="{{ route('admin.contracts.end', $contract) }}" onsubmit="return confirm('Akhiri kontrak ini? Kamar akan kembali tersedia.')">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit" class="text-alert underline decoration-alert/30 underline-offset-4 hover:decoration-alert">Akhiri</button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="divide-y divide-line lg:hidden">
                    @foreach ($contracts as $contract)
                        <div class="space-y-4 p-5">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="text-sm font-semibold">{{ $contract->user->name }}</p>
                                    <p class="mt-1 text-[11px] text-muted">{{ $contract->room->room_number }} &middot; {{ $contract->room->property->name }}</p>
                                </div>
                                <x-ui.badge :tone="$contract->isActive() ? 'live' : 'quiet'">{{ Str::headline($contract->status) }}</x-ui.badge>
                            </div>
                            <dl class="grid grid-cols-2 gap-3 text-[11px]">
                                <div><dt class="eyebrow">Mulai</dt><dd class="mt-1.5 tabular-nums">{{ $contract->start_date->format('d M Y') }}</dd></div>
                                <div><dt class="eyebrow">Selesai</dt><dd class="mt-1.5 tabular-nums">{{ $contract->end_date->format('d M Y') }}</dd></div>
                            </dl>
                            <div class="flex flex-wrap gap-4 pt-1 text-[11px] font-semibold">
                                <a href="{{ route('admin.contracts.edit', $contract) }}" class="link">Edit</a>
                                @if ($contract->ktp_photo_path)
                                    <a href="{{ route('files.show', ['type' => 'ktp', 'filename' => basename($contract->ktp_photo_path)]) }}" target="_blank" class="link">Lihat KTP</a>
                                @endif
                                @if ($contract->isActive())
                                    <form method="POST" action="{{ route('admin.contracts.end', $contract) }}" onsubmit="return confirm('Akhiri kontrak ini?')">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="text-alert">Akhiri kontrak</button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="border-t border-line px-5 py-4">{{ $contracts->links() }}</div>
            @endif
        </x-ui.panel>
    </div>
</x-app-layout>
