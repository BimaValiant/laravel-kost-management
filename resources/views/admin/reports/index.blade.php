<x-app-layout>
    <x-slot name="header">
        <h1 class="display text-4xl leading-none sm:text-5xl">Laporan arus kas</h1>
    </x-slot>

    <div class="space-y-7">
        @include('admin.partials.messages')
        @include('admin.partials.month-filter', ['month' => $month, 'route' => 'admin.reports.index'])

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <x-ui.stat label="Total pemasukan" :value="rupiah($income)" note="Tagihan dibayar pada periode ini" tone="accent" />
            <x-ui.stat label="Total pengeluaran" :value="rupiah($expense)" note="Seluruh biaya operasional" tone="alert" />
            <x-ui.stat label="Arus kas bersih" :value="rupiah($income - $expense)" note="Selisih pemasukan dan pengeluaran" />
        </div>

        <div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
            <x-ui.panel title="Pengeluaran per kategori" eyebrow="01 / Rincian">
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

            <x-ui.panel title="Mutasi bulan ini" eyebrow="02 / Transaksi" flush>
                <x-slot name="action">
                    <x-ui.button size="sm" :href="route('admin.reports.export', ['month' => $month])">
                        <x-ui.icon name="download" /> Export CSV
                    </x-ui.button>
                </x-slot>

                @if ($transactions->isEmpty())
                    <x-ui.empty message="Tidak ada mutasi pada bulan ini." />
                @else
                    <div class="max-h-[420px] overflow-auto">
                        <table class="table-ui">
                            <thead class="sticky top-0 z-10">
                                <tr>
                                    <th class="th-ui">Tanggal</th>
                                    <th class="th-ui">Keterangan</th>
                                    <th class="th-ui text-right">Masuk</th>
                                    <th class="th-ui text-right">Keluar</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($transactions as $transaction)
                                    <tr class="row-hover">
                                        <td class="td-ui whitespace-nowrap text-xs tabular-nums text-muted">{{ $transaction['date'] }}</td>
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
