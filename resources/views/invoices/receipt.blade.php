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
            <button type="button" onclick="window.print()" class="inline-flex items-center gap-2 rounded-xl bg-[#254EDB] px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-[#1E40AF]">
                Cetak / Simpan PDF
            </button>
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
                    <span class="mt-2 inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $invoice->isPaid() ? 'bg-emerald-50 text-emerald-700' : ($invoice->status === \App\Models\Invoice::STATUS_OVERDUE ? 'bg-red-50 text-red-700' : 'bg-amber-50 text-amber-700') }}">
                        {{ $invoice->isPaid() ? 'LUNAS' : ($invoice->status === \App\Models\Invoice::STATUS_OVERDUE ? 'JATUH TEMPO' : 'BELUM LUNAS') }}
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
                            <td class="px-3 py-3">Sewa kamar bulan {{ $invoice->billing_month->translatedFormat('F Y') }}</td>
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
                    </tfoot>
                </table>
            </section>

            <footer class="mt-8 flex flex-wrap items-center justify-between gap-4 border-t border-slate-200 pt-5 text-xs text-slate-500">
                <div>
                    @if ($invoice->isPaid() && $invoice->paid_at)
                        <p class="font-medium text-emerald-700">Dibayar pada {{ $invoice->paid_at->translatedFormat('d F Y H:i') }} WIB</p>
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
