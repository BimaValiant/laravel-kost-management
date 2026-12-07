<x-app-layout>
    <x-slot name="header">
        <h1 class="display text-4xl leading-none sm:text-5xl">Laporan properti</h1>
    </x-slot>

    <div class="space-y-7">
        @include('admin.partials.messages')
        @include('admin.partials.month-filter', [
            'month' => $month,
            'route' => 'admin.reports.index',
            'properties' => $properties,
            'selectedProperty' => $selectedProperty,
        ])

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <x-ui.stat label="Okupansi" :value="$occupancyRate.'%'" :note="$occupiedRooms.' dari '.$totalRooms.' kamar terisi'" tone="default" icon="door" />
            <x-ui.stat label="Pendapatan" :value="rupiah($income)" note="Tagihan dibayar pada periode ini" tone="accent" icon="wallet" />
            <x-ui.stat label="Piutang" :value="rupiah($receivable)" note="Sisa tagihan belum lunas" tone="alert" icon="receipt" />
            <x-ui.stat label="Laba" :value="rupiah($profit)" :note="'Pengeluaran '.rupiah($expense)" tone="default" icon="chart" />
        </div>

        <x-ui.panel title="Ringkasan per properti" eyebrow="01 / Kinerja" flush>
            <x-slot name="action">
                <x-ui.button size="sm" :href="route('admin.reports.export', ['month' => $month, 'property_id' => $selectedProperty ?: null])">
                    <x-ui.icon name="download" /> Export CSV
                </x-ui.button>
            </x-slot>

            @if ($summaries->isEmpty())
                <x-ui.empty message="Belum ada properti yang dapat dilaporkan." />
            @else
                <div class="overflow-x-auto">
                    <table class="table-ui">
                        <thead>
                            <tr>
                                <th class="th-ui">Properti</th>
                                <th class="th-ui text-right">Kamar</th>
                                <th class="th-ui text-right">Terisi</th>
                                <th class="th-ui text-right">Okupansi</th>
                                <th class="th-ui text-right">Pendapatan</th>
                                <th class="th-ui text-right">Piutang</th>
                                <th class="th-ui text-right">Pengeluaran</th>
                                <th class="th-ui text-right">Laba</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($summaries as $summary)
                                <tr class="row-hover">
                                    <td class="td-ui">
                                        <p class="text-[13px] font-semibold">{{ $summary['property'] }}</p>
                                        <p class="mt-0.5 text-[11px] text-muted">
                                            {{ $summary['available_rooms'] }} tersedia &middot; {{ $summary['booked_rooms'] }} booked &middot; {{ $summary['maintenance_rooms'] }} maintenance
                                        </p>
                                    </td>
                                    <td class="td-ui text-right text-xs tabular-nums">{{ $summary['total_rooms'] }}</td>
                                    <td class="td-ui text-right text-xs tabular-nums">{{ $summary['occupied_rooms'] }}</td>
                                    <td class="td-ui text-right text-xs font-semibold tabular-nums">{{ $summary['occupancy_rate'] }}%</td>
                                    <td class="td-ui text-right text-xs tabular-nums">{{ rupiah($summary['income']) }}</td>
                                    <td class="td-ui text-right text-xs tabular-nums {{ $summary['receivable'] > 0 ? 'text-alert' : 'text-muted' }}">{{ rupiah($summary['receivable']) }}</td>
                                    <td class="td-ui text-right text-xs tabular-nums text-alert">{{ rupiah($summary['expense']) }}</td>
                                    <td class="td-ui text-right text-[13px] font-semibold tabular-nums {{ $summary['profit'] < 0 ? 'text-alert' : '' }}">{{ rupiah($summary['profit']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot class="bg-slate-50/80">
                            <tr>
                                <th class="th-ui">Total</th>
                                <th class="th-ui text-right tabular-nums">{{ $totalRooms }}</th>
                                <th class="th-ui text-right tabular-nums">{{ $occupiedRooms }}</th>
                                <th class="th-ui text-right tabular-nums">{{ $occupancyRate }}%</th>
                                <th class="th-ui text-right tabular-nums">{{ rupiah($income) }}</th>
                                <th class="th-ui text-right tabular-nums">{{ rupiah($receivable) }}</th>
                                <th class="th-ui text-right tabular-nums">{{ rupiah($expense) }}</th>
                                <th class="th-ui text-right tabular-nums">{{ rupiah($profit) }}</th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            @endif
        </x-ui.panel>

        <div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
            <x-ui.panel title="Pengeluaran per kategori" eyebrow="02 / Rincian">
                @if ($categories->isEmpty())
                    <p class="text-sm text-muted">Tidak ada pengeluaran pada bulan ini.</p>
                @else
                    <ul class="divide-y divide-line">
                        @foreach ($categories as $category => $amount)
                            <li class="flex items-baseline justify-between gap-4 py-3 first:pt-0 last:pb-0">
                                <span class="text-xs text-muted">{{ $category }}</span>
                                <span class="text-[13px] font-semibold tabular-nums">{{ rupiah($amount) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.panel>

            <x-ui.panel title="Mutasi bulan ini" eyebrow="03 / Transaksi" flush>
                @if ($transactions->isEmpty())
                    <x-ui.empty message="Tidak ada mutasi pada bulan ini." />
                @else
                    <div class="max-h-[420px] overflow-auto">
                        <table class="table-ui">
                            <thead class="sticky top-0 z-10">
                                <tr>
                                    <th class="th-ui">Tanggal</th>
                                    <th class="th-ui">Properti</th>
                                    <th class="th-ui">Keterangan</th>
                                    <th class="th-ui text-right">Masuk</th>
                                    <th class="th-ui text-right">Keluar</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($transactions as $transaction)
                                    <tr class="row-hover">
                                        <td class="td-ui whitespace-nowrap text-xs tabular-nums text-muted">{{ $transaction['date'] }}</td>
                                        <td class="td-ui whitespace-nowrap text-xs text-muted">{{ $transaction['property'] }}</td>
                                        <td class="td-ui">
                                            <p class="text-[13px] font-medium">{{ $transaction['description'] }}</p>
                                            <p class="mt-0.5 text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">{{ $transaction['type'] }}</p>
                                        </td>
                                        <td class="td-ui whitespace-nowrap text-right text-xs tabular-nums {{ $transaction['income'] > 0 ? 'text-ink' : 'text-muted' }}">
                                            {{ $transaction['income'] > 0 ? rupiah($transaction['income']) : '&mdash;' }}
                                        </td>
                                        <td class="td-ui whitespace-nowrap text-right text-xs tabular-nums {{ $transaction['expense'] > 0 ? 'text-alert' : 'text-muted' }}">
                                            {{ $transaction['expense'] > 0 ? rupiah($transaction['expense']) : '&mdash;' }}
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
