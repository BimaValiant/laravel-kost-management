@php
    $receiptStatus = match ($invoice->status) {
        \App\Models\Invoice::STATUS_PAID => 'LUNAS',
        \App\Models\Invoice::STATUS_PARTIAL => 'DIBAYAR SEBAGIAN',
        \App\Models\Invoice::STATUS_OVERDUE => 'JATUH TEMPO',
        \App\Models\Invoice::STATUS_CANCELLED => 'DIBATALKAN',
        \App\Models\Invoice::STATUS_VOID => 'VOID',
        default => 'BELUM LUNAS',
    };
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kwitansi {{ $invoice->invoice_number }} &mdash; {{ config('app.name') }}</title>
    @vite(['resources/css/app.css'])
    <style>
        @media print {
            .no-print { display: none !important; }
            body { background: #ffffff !important; }
            .receipt-sheet { box-shadow: none !important; border-color: #cbd5e1 !important; }
        }
    </style>
</head>
<body class="min-h-screen bg-slate-100 py-8 px-4 font-sans text-slate-900 antialiased">
    <div class="mx-auto max-w-2xl space-y-4">
        <div class="no-print flex items-center justify-between gap-3">
            <a href="{{ $backUrl }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-slate-600 hover:text-slate-900">
                &larr; Kembali
            </a>
            <div class="flex items-center gap-2">
                <a href="{{ auth()->user()?->isAdmin() ? route('admin.invoices.pdf', $invoice) : route('tenant.invoices.pdf', $invoice) }}"
                   target="_blank"
                   class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm hover:bg-slate-50">
                    Unduh PDF
                </a>
                <button type="button" onclick="window.print()" class="inline-flex items-center gap-2 rounded-xl bg-[#254EDB] px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-[#1E40AF]">
                    Cetak / Simpan PDF
                </button>
            </div>
        </div>

        <article class="receipt-sheet rounded-2xl border border-slate-200 bg-white p-8 shadow-sm">
            <header class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-200 pb-6">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-[#254EDB]">{{ config('app.name') }}</p>
                    <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900">{{ $invoice->contract->room->property->name }}</h1>
                    <p class="mt-1 text-xs text-slate-500">{{ $invoice->contract->room->property->address }}</p>
                </div>
                <div class="text-right">
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-400">Kwitansi Tagihan</p>
                    <p class="mt-1 text-base font-bold tabular-nums text-slate-900">{{ $invoice->invoice_number }}</p>
                    <span class="mt-2 inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $invoice->isPaid() ? 'bg-emerald-50 text-emerald-700' : ($invoice->isPartial() ? 'bg-blue-50 text-[#254EDB]' : ($invoice->isOverdue() ? 'bg-red-50 text-red-700' : ($invoice->isClosed() ? 'bg-slate-100 text-slate-600' : 'bg-amber-50 text-amber-700'))) }}">
                        {{ $receiptStatus }}
                    </span>
                </div>
            </header>

            <section class="mt-6 grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-400">Ditagihkan Kepada</p>
                    <p class="mt-1 font-semibold text-slate-900">{{ $invoice->contract->user->name }}</p>
                    <p class="text-xs text-slate-500">{{ $invoice->contract->user->email }}</p>
                    @if ($invoice->contract->user->phone)
                        <p class="text-xs text-slate-500">{{ $invoice->contract->user->phone }}</p>
                    @endif
                </div>
                <div class="sm:text-right">
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-400">Detail Hunian &amp; Periode</p>
                    <p class="mt-1 font-semibold text-slate-900">Kamar {{ $invoice->contract->room->room_number }} ({{ $invoice->contract->room->type }})</p>
                    <p class="text-xs text-slate-500">Periode: {{ $invoice->billing_month->translatedFormat('F Y') }}</p>
                    @if ($invoice->period_start && $invoice->period_end)
                        <p class="text-xs text-slate-500">
                            {{ $invoice->period_start->translatedFormat('d M Y') }} &ndash; {{ $invoice->period_end->translatedFormat('d M Y') }}
                            @if ($invoice->is_prorated)
                                &middot; prorata {{ $invoice->proration_days }} hari
                            @endif
                        </p>
                    @endif
                    <p class="text-xs text-slate-500">Jatuh tempo: {{ $invoice->due_date->translatedFormat('d F Y') }}</p>
                </div>
            </section>

            <section class="mt-8">
                <table class="w-full border-collapse text-sm">
                    <thead>
                        <tr class="border-y border-slate-200 bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                            <th class="px-3 py-2.5">Keterangan</th>
                            <th class="px-3 py-2.5 text-right">Jumlah</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr>
                            <td class="px-3 py-3">Sewa kamar bulan {{ $invoice->billing_month->translatedFormat('F Y') }}
                                @if ($invoice->is_prorated)
                                    <span class="block text-xs text-slate-500">Prorata {{ $invoice->proration_days }} dari {{ $invoice->billing_month->daysInMonth }} hari</span>
                                @endif
                            </td>
                            <td class="px-3 py-3 text-right font-medium tabular-nums">{{ rupiah($invoice->base_amount) }}</td>
                        </tr>
                        @if ($invoice->additional_fee > 0)
                            <tr>
                                <td class="px-3 py-3">
                                    Biaya tambahan
                                    @if ($invoice->additional_note)
                                        <span class="block text-xs text-slate-500">{{ $invoice->additional_note }}</span>
                                    @endif
                                </td>
                                <td class="px-3 py-3 text-right font-medium tabular-nums">{{ rupiah($invoice->additional_fee) }}</td>
                            </tr>
                        @endif
                    </tbody>
                    <tfoot>
                        <tr class="border-t-2 border-slate-200">
                            <td class="px-3 py-3.5 text-base font-bold text-slate-900">Total Tagihan</td>
                            <td class="px-3 py-3.5 text-right text-lg font-bold tabular-nums text-slate-900">{{ rupiah($invoice->total_amount) }}</td>
                        </tr>
                        @if ((float) $invoice->amount_paid > 0)
                            <tr>
                                <td class="px-3 py-2 text-sm text-slate-600">Sudah dibayar</td>
                                <td class="px-3 py-2 text-right text-sm font-medium tabular-nums text-emerald-700">{{ rupiah($invoice->amount_paid) }}</td>
                            </tr>
                            <tr>
                                <td class="px-3 py-2 text-sm font-semibold text-slate-900">Sisa tagihan</td>
                                <td class="px-3 py-2 text-right text-sm font-bold tabular-nums text-slate-900">{{ rupiah($invoice->remainingAmount()) }}</td>
                            </tr>
                        @endif
                    </tfoot>
                </table>
            </section>

            @if ($invoice->payment_type || $invoice->transaction_id || $invoice->settlement_time)
                <section class="mt-6 rounded-xl border border-slate-200 bg-slate-50 p-4 text-xs text-slate-600">
                    <p class="font-semibold uppercase tracking-wider text-slate-500">Informasi Pembayaran Midtrans</p>
                    <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-3">
                        <p>Metode: <span class="font-medium text-slate-900">{{ $invoice->payment_type ?: '—' }}</span></p>
                        <p class="break-all">ID transaksi: <span class="font-medium text-slate-900">{{ $invoice->transaction_id ?: '—' }}</span></p>
                        <p>Settlement: <span class="font-medium text-slate-900">{{ $invoice->settlement_time?->translatedFormat('d F Y H:i') ?? '—' }}</span></p>
                    </div>
                </section>
            @endif

            @if ($invoice->payments->isNotEmpty())
                <section class="mt-4 rounded-xl border border-slate-200 p-4 text-xs text-slate-600">
                    <p class="font-semibold uppercase tracking-wider text-slate-500">Riwayat Pembayaran</p>
                    <ul class="mt-2 space-y-1.5">
                        @foreach ($invoice->payments->take(6) as $payment)
                            <li class="flex items-center justify-between gap-3">
                                <span>{{ $payment->isRefund() ? 'Refund' : 'Pembayaran' }}
                                    &middot; {{ ($payment->paid_at ?? $payment->created_at)->format('d M Y') }}
                                    @if ($payment->payment_type)
                                        &middot; {{ $payment->payment_type }}
                                    @endif
                                </span>
                                <span class="font-medium tabular-nums text-slate-900">{{ rupiah($payment->amount) }}</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <footer class="mt-8 flex flex-wrap items-center justify-between gap-4 border-t border-slate-200 pt-5 text-xs text-slate-500">
                <div>
                    @if ($invoice->isPaid() && $invoice->paid_at)
                        <p class="font-medium text-emerald-700">Dibayar pada {{ $invoice->paid_at->translatedFormat('d F Y H:i') }} WIB</p>
                    @elseif ($invoice->isClosed())
                        <p class="font-medium text-slate-700">Tagihan ini {{ strtolower($invoice->statusLabel()) }}{{ $invoice->cancellation_reason ? ': '.$invoice->cancellation_reason : '.' }}</p>
                    @elseif ($invoice->isPartial())
                        <p class="font-medium text-[#254EDB]">Sudah dibayar {{ rupiah($invoice->amount_paid) }}; sisa {{ rupiah($invoice->remainingAmount()) }}.</p>
                    @else
                        <p>Mohon selesaikan pembayaran sebelum {{ $invoice->due_date->translatedFormat('d F Y') }}.</p>
                    @endif
                </div>
                <p>Dicetak {{ now()->translatedFormat('d F Y H:i') }} WIB</p>
            </footer>
        </article>
    </div>
</body>
</html>
