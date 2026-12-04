<x-app-layout>
    <x-slot name="header">
        <h1 class="display text-4xl leading-none sm:text-5xl">Dashboard</h1>
    </x-slot>

    <div class="space-y-8">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <p class="max-w-xl text-sm leading-relaxed text-muted">
                Ringkasan hunian dan arus kas per <span class="font-medium text-ink">{{ $currentMonth->translatedFormat('F Y') }}</span>.
            </p>
            <a href="{{ route('admin.reports.index') }}" class="group inline-flex items-center gap-2 text-xs font-semibold text-slate-500 transition-colors hover:text-[#254EDB]">
                Laporan lengkap <x-ui.icon name="arrow-up-right" class="h-3.5 w-3.5" />
            </a>
        </div>

        <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-4">
            <x-ui.stat label="Terisi / Kosong" value="{{ $occupiedRooms }} / {{ $availableRooms }}" note="Total {{ $totalRooms }} kamar" tone="default" icon="door" />

            <x-ui.stat label="Pemasukan bulan ini" :value="rupiah($income)" note="Dari tagihan yang telah dibayar" tone="accent" icon="wallet" />

            <x-ui.stat label="Pengeluaran bulan ini" :value="rupiah($expenseTotal)" note="Seluruh properti" tone="alert" icon="receipt" />

            <x-ui.stat label="Laba Bersih" :value="rupiah($profit)" note="{{ $activeContracts }} kontrak aktif · {{ $tenantCount }} penghuni" tone="default" icon="chart" />
        </div>

        <div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
            <x-ui.panel title="Komposisi kamar" eyebrow="01 / Hunian">
                <div class="space-y-5">
                    <div class="flex h-2.5 w-full overflow-hidden rounded-full bg-slate-100">
                        <span class="bg-slate-800" style="width: {{ $totalRooms ? ($occupiedRooms / $totalRooms) * 100 : 0 }}%"></span>
                        <span class="bg-[#254EDB]" style="width: {{ $totalRooms ? ($availableRooms / $totalRooms) * 100 : 0 }}%"></span>
                        <span class="bg-amber-400" style="width: {{ $totalRooms ? ($bookedRooms / $totalRooms) * 100 : 0 }}%"></span>
                        <span class="bg-slate-300" style="width: {{ $totalRooms ? ($maintenanceRooms / $totalRooms) * 100 : 0 }}%"></span>
                    </div>
                    <dl class="grid grid-cols-2 gap-x-6 gap-y-4">
                        <div><dt class="eyebrow">Terisi</dt><dd class="display mt-2 text-2xl tabular-nums">{{ $occupiedRooms }}</dd></div>
                        <div><dt class="eyebrow">Tersedia</dt><dd class="display mt-2 text-2xl tabular-nums">{{ $availableRooms }}</dd></div>
                        <div><dt class="eyebrow">Booked</dt><dd class="display mt-2 text-2xl tabular-nums">{{ $bookedRooms }}</dd></div>
                        <div><dt class="eyebrow">Maintenance</dt><dd class="display mt-2 text-2xl tabular-nums">{{ $maintenanceRooms }}</dd></div>
                    </dl>
                </div>
            </x-ui.panel>

            <x-ui.panel title="Tagihan perlu tindakan" eyebrow="02 / Penagihan" flush>
                <x-slot name="action">
                    <a href="{{ route('admin.invoices.index') }}" class="text-xs font-semibold text-[#254EDB] transition-colors hover:text-[#1E40AF]">Lihat semua</a>
                </x-slot>

                @if ($overdueInvoices->isEmpty())
                    <x-ui.empty message="Tidak ada tagihan jatuh tempo atau menunggak. Semua sudah tertangani." />
                @else
                    <div class="hidden overflow-x-auto md:block">
                        <table class="table-ui">
                            <thead>
                                <tr>
                                    <th class="th-ui">No. tagihan</th>
                                    <th class="th-ui">Penghuni</th>
                                    <th class="th-ui">Jatuh tempo</th>
                                    <th class="th-ui text-right">Total</th>
                                    <th class="th-ui text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($overdueInvoices as $invoice)
                                    <tr class="row-hover">
                                        <td class="td-ui text-xs font-medium tabular-nums">{{ $invoice->invoice_number }}</td>
                                        <td class="td-ui">
                                            <p class="text-[13px] font-medium">{{ $invoice->contract->user->name }}</p>
                                            <p class="mt-0.5 text-[11px] text-muted">Kamar {{ $invoice->contract->room->room_number }} · {{ $invoice->contract->room->property->name }}</p>
                                        </td>
                                        <td class="td-ui whitespace-nowrap text-xs text-alert">{{ $invoice->due_date->format('d M Y') }}</td>
                                        <td class="td-ui whitespace-nowrap text-right text-[13px] font-semibold tabular-nums">{{ rupiah($invoice->total_amount) }}</td>
                                        <td class="td-ui text-right">
                                            <form method="POST" action="{{ route('admin.invoices.pay', $invoice) }}">
                                                @csrf
                                                @method('PATCH')
                                                <x-ui.button type="submit" size="sm">Tandai lunas</x-ui.button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="divide-y divide-line md:hidden">
                        @foreach ($overdueInvoices as $invoice)
                            <div class="space-y-3 p-5">
                                <div class="flex items-start justify-between gap-3">
                                    <div>
                                        <p class="text-[11px] font-semibold uppercase tracking-[0.18em] text-slate-400">{{ $invoice->invoice_number }}</p>
                                        <p class="mt-1.5 text-sm font-semibold">{{ $invoice->contract->user->name }}</p>
                                    </div>
                                    <x-ui.badge tone="alert">Jatuh tempo</x-ui.badge>
                                </div>
                                <div class="flex items-end justify-between gap-3">
                                    <div>
                                        <p class="display text-2xl tabular-nums">{{ rupiah($invoice->total_amount) }}</p>
                                        <p class="mt-1 text-[11px] text-alert">{{ $invoice->due_date->format('d M Y') }}</p>
                                    </div>
                                    <form method="POST" action="{{ route('admin.invoices.pay', $invoice) }}">
                                        @csrf
                                        @method('PATCH')
                                        <x-ui.button type="submit" size="sm">Lunas</x-ui.button>
                                    </form>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-ui.panel>
        </div>

        @php
            $maxCashflow = max(1, (float) $monthlyCashflow->flatMap(fn ($row) => [$row['income'], $row['expense']])->max());
        @endphp
        <x-ui.panel title="Tren arus kas 6 bulan terakhir" eyebrow="03 / Keuangan">
            <x-slot name="action">
                <div class="flex items-center gap-4 text-[11px] font-semibold text-slate-500">
                    <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm bg-[#254EDB]"></span> Pemasukan</span>
                    <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm bg-rose-400"></span> Pengeluaran</span>
                </div>
            </x-slot>

            <div class="grid grid-cols-2 gap-4 sm:grid-cols-6">
                @foreach ($monthlyCashflow as $point)
                    @php
                        $incomeHeight = $point['income'] > 0 ? max(6, round(($point['income'] / $maxCashflow) * 100)) : 0;
                        $expenseHeight = $point['expense'] > 0 ? max(6, round(($point['expense'] / $maxCashflow) * 100)) : 0;
                    @endphp
                    <div class="flex flex-col items-center gap-2 rounded-xl border border-slate-100 bg-slate-50/60 p-3">
                        <div class="flex h-32 w-full items-end justify-center gap-2">
                            <div class="w-4 rounded-t bg-[#254EDB] transition-all" style="height: {{ $incomeHeight }}%" title="Pemasukan: {{ rupiah($point['income']) }}"></div>
                            <div class="w-4 rounded-t bg-rose-400 transition-all" style="height: {{ $expenseHeight }}%" title="Pengeluaran: {{ rupiah($point['expense']) }}"></div>
                        </div>
                        <p class="text-xs font-semibold text-slate-700">{{ $point['label'] }}</p>
                        <div class="w-full space-y-0.5 text-center text-[10px] tabular-nums text-slate-500">
                            <p class="truncate text-[#254EDB]">+{{ rupiah($point['income']) }}</p>
                            <p class="truncate text-rose-600">-{{ rupiah($point['expense']) }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </x-ui.panel>
    </div>
</x-app-layout>
