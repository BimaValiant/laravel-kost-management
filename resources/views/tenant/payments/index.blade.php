<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-accent">Pembayaran</p>
                <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Riwayat Pembayaran</h1>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <x-ui.button variant="quiet" size="sm" :href="route('tenant.invoices.index')">
                    <x-ui.icon name="receipt" class="h-4 w-4 text-slate-500" />
                    Daftar Tagihan
                </x-ui.button>
                <x-ui.button size="sm" :href="route('tenant.payments.pdf')">
                    <x-ui.icon name="download" class="h-4 w-4" />
                    Unduh PDF
                </x-ui.button>
            </div>
        </div>
    </x-slot>

    <div class="space-y-6">
        @include('admin.partials.messages')

        <section class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Total Dibayar</p>
                <p class="mt-2 text-2xl font-bold tracking-tight text-slate-900 tabular-nums">{{ rupiah($totalPaid) }}</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Total Refund</p>
                <p class="mt-2 text-2xl font-bold tracking-tight text-slate-900 tabular-nums">{{ rupiah($totalRefunded) }}</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Saldo Bersih</p>
                <p class="mt-2 text-2xl font-bold tracking-tight text-accent tabular-nums">{{ rupiah(max(0, $totalPaid - $totalRefunded)) }}</p>
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-200 px-6 py-4">
                <h2 class="text-base font-semibold text-slate-900">Transaksi Pembayaran</h2>
                <p class="mt-0.5 text-xs text-slate-500">Pembayaran yang tercatat pada tagihan sewa Anda.</p>
            </div>

            @if ($payments->isEmpty())
                <x-ui.empty message="Belum ada transaksi pembayaran." />
            @else
                <div class="hidden overflow-x-auto sm:block">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead class="bg-slate-50/70 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="px-6 py-3">Tanggal</th>
                                <th class="px-6 py-3">Tagihan</th>
                                <th class="px-6 py-3">Kamar</th>
                                <th class="px-6 py-3">Metode</th>
                                <th class="px-6 py-3">Status</th>
                                <th class="px-6 py-3 text-right">Jumlah</th>
                                <th class="px-6 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($payments as $payment)
                                <tr class="hover:bg-slate-50/60">
                                    <td class="whitespace-nowrap px-6 py-4 text-xs text-slate-600 tabular-nums">
                                        {{ ($payment->paid_at ?? $payment->created_at)?->format('d M Y H:i') }}
                                    </td>
                                    <td class="px-6 py-4">
                                        <p class="text-xs font-semibold text-slate-900">{{ $payment->invoice?->invoice_number ?? '-' }}</p>
                                        @if ($payment->invoice)
                                            <p class="mt-0.5 text-[11px] text-slate-500">{{ $payment->invoice->billing_month->translatedFormat('F Y') }}</p>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 text-xs text-slate-600">
                                        {{ $payment->invoice?->contract?->room?->room_number ?? '-' }}
                                    </td>
                                    <td class="px-6 py-4 text-xs text-slate-600">{{ $payment->payment_type ? Str::headline($payment->payment_type) : '-' }}</td>
                                    <td class="px-6 py-4">
                                        @if ($payment->isRefund())
                                            <x-ui.badge tone="alert">Refund</x-ui.badge>
                                        @else
                                            <x-ui.badge tone="live">Diterima</x-ui.badge>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-4 text-right text-sm font-semibold tabular-nums {{ $payment->isRefund() ? 'text-red-600' : 'text-slate-900' }}">
                                        {{ $payment->isRefund() ? '-' : '' }}{{ rupiah($payment->amount) }}
                                    </td>
                                    <td class="px-6 py-4 text-right">
                                        @if ($payment->invoice)
                                            <a href="{{ route('tenant.invoices.receipt', $payment->invoice) }}" class="link text-[11px] font-semibold">Kwitansi</a>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="divide-y divide-slate-100 sm:hidden">
                    @foreach ($payments as $payment)
                        <div class="space-y-2 p-5">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="text-xs font-semibold text-slate-900">{{ $payment->invoice?->invoice_number ?? '-' }}</p>
                                    <p class="mt-0.5 text-[11px] text-slate-500">{{ ($payment->paid_at ?? $payment->created_at)?->format('d M Y H:i') }}</p>
                                </div>
                                <x-ui.badge :tone="$payment->isRefund() ? 'alert' : 'live'">
                                    {{ $payment->isRefund() ? 'Refund' : 'Diterima' }}
                                </x-ui.badge>
                            </div>
                            <p class="text-lg font-bold tabular-nums {{ $payment->isRefund() ? 'text-red-600' : 'text-slate-900' }}">
                                {{ $payment->isRefund() ? '-' : '' }}{{ rupiah($payment->amount) }}
                            </p>
                            <p class="text-xs text-slate-500">
                                Kamar {{ $payment->invoice?->contract?->room?->room_number ?? '-' }}
                                &middot; {{ $payment->payment_type ? Str::headline($payment->payment_type) : 'Metode tidak dicatat' }}
                            </p>
                            @if ($payment->invoice)
                                <a href="{{ route('tenant.invoices.receipt', $payment->invoice) }}" class="link text-[11px] font-semibold">Lihat kwitansi &rarr;</a>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </section>
    </div>
</x-app-layout>
