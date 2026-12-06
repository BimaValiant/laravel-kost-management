<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-accent">Pembayaran</p>
                <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Riwayat Tagihan</h1>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <x-ui.button variant="quiet" size="sm" :href="route('tenant.payments.index')">
                    <x-ui.icon name="wallet" class="h-4 w-4 text-slate-500" />
                    Riwayat Pembayaran
                </x-ui.button>
                <a href="{{ route('tenant.dashboard') }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-slate-600 transition-colors hover:text-slate-900">
                    <x-ui.icon name="arrow-left" class="h-4 w-4" />
                    Kembali ke Beranda
                </a>
            </div>
        </div>
    </x-slot>

    <div class="space-y-6">
        @include('admin.partials.messages')

        @if (request('payment') || session('payment'))
            <div class="flex items-start gap-3 rounded-xl border border-green-200 bg-green-50 px-4 py-3.5 text-slate-800" role="alert">
                <x-ui.icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" />
                <p class="text-sm leading-relaxed">
                    {{ (request('payment') ?: session('payment')) === 'success' ? 'Pembayaran berhasil diproses. Status tagihan akan diperbarui setelah notifikasi pembayaran diterima.' : 'Pembayaran dibatalkan atau masih menunggu konfirmasi.' }}
                </p>
            </div>
        @endif

        <div class="flex flex-col justify-between gap-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:flex-row sm:items-center">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Total Sisa Tagihan</p>
                <p class="mt-2 text-3xl font-bold tracking-tight tabular-nums {{ $unpaidAmount > 0 ? 'text-red-600' : 'text-slate-900' }} sm:text-4xl">
                    {{ rupiah($unpaidAmount) }}
                </p>
                <p class="mt-1 text-xs text-slate-500">Termasuk tagihan yang sudah melewati jatuh tempo dan pembayaran sebagian</p>
            </div>
            <div class="grid h-12 w-12 shrink-0 place-items-center rounded-xl bg-blue-50 text-[#254EDB]">
                <x-ui.icon name="receipt" class="h-6 w-6" />
            </div>
        </div>

        @if ($invoices->isEmpty())
            <x-ui.empty message="Belum ada tagihan untuk akun Anda." />
        @else
            <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                @foreach ($invoices as $invoice)
                    <article class="flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-6 shadow-sm transition-colors hover:border-slate-300">
                        <div>
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">
                                        {{ $invoice->billing_month->translatedFormat('F Y') }}
                                        @if ($invoice->is_prorated)
                                            <span class="ml-1 rounded bg-blue-50 px-1.5 py-0.5 text-[10px] font-semibold text-[#254EDB]">Prorata</span>
                                        @endif
                                    </p>
                                    <h2 class="mt-1 text-lg font-bold tracking-tight text-slate-900">{{ $invoice->invoice_number }}</h2>
                                    <p class="mt-1 text-xs text-slate-500">
                                        Kamar {{ $invoice->contract->room->room_number }} &middot; {{ $invoice->contract->room->property->name }}
                                    </p>
                                </div>
                                <x-ui.badge :tone="$invoice->statusTone()">{{ $invoice->statusLabel() }}</x-ui.badge>
                            </div>

                            <dl class="mt-5 grid grid-cols-2 gap-4 rounded-xl bg-slate-50 p-4 text-xs">
                                <div>
                                    <dt class="font-medium text-slate-500">Sewa dasar</dt>
                                    <dd class="mt-1 font-semibold text-slate-900 tabular-nums">{{ rupiah($invoice->base_amount) }}</dd>
                                </div>
                                <div>
                                    <dt class="font-medium text-slate-500">Biaya tambahan</dt>
                                    <dd class="mt-1 font-semibold text-slate-900 tabular-nums">{{ rupiah($invoice->additional_fee) }}</dd>
                                </div>
                                @if ((float) $invoice->amount_paid > 0)
                                    <div>
                                        <dt class="font-medium text-slate-500">Sudah dibayar</dt>
                                        <dd class="mt-1 font-semibold text-emerald-700 tabular-nums">{{ rupiah($invoice->amount_paid) }}</dd>
                                    </div>
                                    <div>
                                        <dt class="font-medium text-slate-500">Sisa</dt>
                                        <dd class="mt-1 font-semibold text-red-600 tabular-nums">{{ rupiah($invoice->remainingAmount()) }}</dd>
                                    </div>
                                @endif
                                @if ($invoice->additional_fee > 0 && $invoice->additional_note)
                                    <div class="col-span-2 border-t border-slate-200/70 pt-2.5">
                                        <dt class="font-medium text-slate-500">Keterangan</dt>
                                        <dd class="mt-1 text-slate-700">{{ $invoice->additional_note }}</dd>
                                    </div>
                                @endif
                            </dl>
                        </div>

                        <div class="mt-5 flex flex-wrap items-end justify-between gap-4 border-t border-slate-100 pt-4">
                            <div>
                                <p class="text-xs font-medium text-slate-500">Total tagihan</p>
                                <p class="mt-0.5 text-2xl font-bold tracking-tight text-slate-900 tabular-nums">{{ rupiah($invoice->total_amount) }}</p>
                                <p class="mt-1 text-xs text-slate-500">Jatuh tempo {{ $invoice->due_date->format('d M Y') }}</p>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <a href="{{ route('tenant.invoices.pdf', $invoice) }}" target="_blank" class="inline-flex items-center rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 transition-colors hover:bg-slate-50">
                                    PDF
                                </a>
                                <a href="{{ route('tenant.invoices.receipt', $invoice) }}" class="inline-flex items-center rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 transition-colors hover:bg-slate-50">
                                    Kwitansi
                                </a>

                                @if ($invoice->isPayable())
                                    @if ($invoice->midtrans_order_id)
                                        <form method="POST" action="{{ route('tenant.invoices.check-payment', $invoice) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="inline-flex items-center rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 transition-colors hover:bg-slate-50">
                                                Cek pembayaran
                                            </button>
                                        </form>
                                    @endif
                                    <form method="POST" action="{{ route('tenant.invoices.pay', $invoice) }}">
                                        @csrf
                                        <x-ui.button type="submit">
                                            {{ $invoice->isPartial() ? 'Bayar Sisa' : 'Bayar Sekarang' }}
                                            <x-ui.icon name="arrow-right" class="h-4 w-4" />
                                        </x-ui.button>
                                    </form>
                                @elseif ($invoice->isPaid())
                                    <span class="text-xs font-medium text-accent">
                                        Dibayar {{ $invoice->paid_at?->format('d M Y H:i') }}
                                    </span>
                                @endif
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </div>
</x-app-layout>
