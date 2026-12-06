<x-app-layout>
    <x-slot name="header">
        <h1 class="display text-4xl leading-none sm:text-5xl">Riwayat Tagihan</h1>
    </x-slot>

    <div class="max-w-4xl space-y-6">
        @include('admin.partials.messages')

        <div class="flex flex-wrap items-center justify-between gap-3">
            <a href="{{ route('admin.invoices.index', ['month' => $invoice->billing_month->format('Y-m')]) }}" class="group inline-flex items-center gap-2 border-b border-line pb-1 text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500 transition-colors hover:border-ink hover:text-ink">
                <x-ui.icon name="arrow-left" class="h-3.5 w-3.5" /> Kembali ke tagihan
            </a>
            <div class="flex flex-wrap items-center gap-3">
                <a href="{{ route('admin.invoices.pdf', $invoice) }}" target="_blank" class="link text-xs font-semibold">Unduh PDF &rarr;</a>
                @if ($invoice->isPayable())
                    <a href="{{ route('admin.invoices.edit', $invoice) }}" class="link text-xs font-semibold">Kelola tagihan &rarr;</a>
                @endif
            </div>
        </div>

        <x-ui.panel title="{{ $invoice->invoice_number }}" eyebrow="01 / Rincian tagihan">
            <div class="grid grid-cols-1 gap-x-8 gap-y-5 sm:grid-cols-2">
                <div>
                    <p class="eyebrow">Penghuni</p>
                    <p class="mt-2 text-sm font-medium">{{ $invoice->contract->user->name }}</p>
                    <p class="mt-0.5 text-[11px] text-muted">{{ $invoice->contract->user->email }}</p>
                </div>
                <div>
                    <p class="eyebrow">Kamar</p>
                    <p class="mt-2 text-sm">{{ $invoice->contract->room->room_number }} &middot; {{ $invoice->contract->room->property->name }}</p>
                </div>
                <div>
                    <p class="eyebrow">Bulan tagihan</p>
                    <p class="mt-2 text-sm">{{ $invoice->billing_month->translatedFormat('F Y') }}</p>
                </div>
                <div>
                    <p class="eyebrow">Jatuh tempo</p>
                    <p class="mt-2 text-sm tabular-nums">{{ $invoice->due_date->format('d M Y') }}</p>
                </div>
                <div>
                    <p class="eyebrow">Total tagihan</p>
                    <p class="display mt-2 text-2xl tabular-nums">{{ rupiah($invoice->total_amount) }}</p>
                    <p class="mt-1 text-[11px] text-muted">Dibayar {{ rupiah($invoice->amount_paid) }} &middot; sisa {{ rupiah($invoice->remainingAmount()) }}</p>
                </div>
                <div>
                    <p class="eyebrow">Status</p>
                    <div class="mt-2">
                        <x-ui.badge :tone="$invoice->statusTone()">{{ $invoice->statusLabel() }}</x-ui.badge>
                        @if ($invoice->paid_at)
                            <span class="ml-2 text-[11px] text-muted">Lunas {{ $invoice->paid_at->format('d M Y H:i') }}</span>
                        @endif
                        @if ($invoice->is_prorated)
                            <span class="ml-2 text-[11px] text-muted">Prorata {{ $invoice->proration_days }} hari</span>
                        @endif
                    </div>
                </div>
            </div>
        </x-ui.panel>

        @if ($invoice->payments->isNotEmpty())
            <x-ui.panel title="Ledger pembayaran" eyebrow="02 / Pembayaran" flush>
                <div class="overflow-x-auto">
                    <table class="table-ui">
                        <thead>
                            <tr>
                                <th class="th-ui">Tanggal</th>
                                <th class="th-ui">Jenis</th>
                                <th class="th-ui">Metode</th>
                                <th class="th-ui">ID transaksi</th>
                                <th class="th-ui text-right">Nominal</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($invoice->payments as $payment)
                                <tr class="row-hover">
                                    <td class="td-ui whitespace-nowrap text-xs tabular-nums">{{ ($payment->paid_at ?? $payment->created_at)->format('d M Y H:i') }}</td>
                                    <td class="td-ui"><x-ui.badge :tone="$payment->isRefund() ? 'alert' : 'live'">{{ $payment->isRefund() ? 'Refund' : 'Pembayaran' }}</x-ui.badge></td>
                                    <td class="td-ui text-xs">{{ $payment->payment_type ?: '—' }}</td>
                                    <td class="td-ui break-all text-[11px] text-muted">{{ $payment->transaction_id ?: '—' }}</td>
                                    <td class="td-ui text-right text-xs font-semibold tabular-nums">{{ rupiah($payment->amount) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-ui.panel>
        @endif

        <x-ui.panel title="Riwayat pembayaran & aktivitas" eyebrow="03 / Audit" flush>
            @if ($logs->isEmpty())
                <x-ui.empty message="Belum ada aktivitas tercatat untuk tagihan ini." />
            @else
                <div class="divide-y divide-line">
                    @foreach ($logs as $log)
                        <div class="flex flex-col gap-3 p-5 sm:flex-row sm:gap-5">
                            <div class="shrink-0 sm:w-32">
                                <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-400">{{ $log->created_at->format('d M Y') }}</p>
                                <p class="mt-1 text-[11px] tabular-nums text-slate-500">{{ $log->created_at->format('H:i:s') }}</p>
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <x-ui.badge :tone="$log->tone()">{{ $log->label() }}</x-ui.badge>
                                    <span class="text-[11px] text-slate-500">{{ $log->user?->name ?? 'Sistem / Midtrans' }}</span>
                                </div>
                                <p class="mt-2 text-[13px] leading-relaxed text-slate-700">{{ $log->description }}</p>
                                @include('admin.audit-logs._changes', ['log' => $log])
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-ui.panel>
    </div>
</x-app-layout>
