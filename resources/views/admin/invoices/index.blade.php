<x-app-layout>
    <x-slot name="header">
        <h1 class="display text-4xl leading-none sm:text-5xl">Tagihan</h1>
    </x-slot>

    <div class="space-y-7">
        @include('admin.partials.messages')
        @include('admin.partials.month-filter', ['month' => $month, 'route' => 'admin.invoices.index'])

        <div class="grid grid-cols-1 gap-6 sm:grid-cols-3">
            <x-ui.stat label="Total tagihan" :value="rupiah($totalAmount)" note="Bulan tagihan terpilih" icon="receipt" />
            <x-ui.stat label="Sudah dibayar" :value="rupiah($paidAmount)" note="Termasuk pembayaran sebagian" tone="accent" icon="check-circle" />
            <x-ui.stat label="Sisa tagihan" :value="rupiah($unpaidAmount)" note="Belum dibayar & jatuh tempo" tone="alert" icon="clock" />
        </div>

        <div class="grid gap-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5 lg:grid-cols-2 lg:gap-8">
            <form method="POST" action="{{ route('admin.invoices.generate') }}" class="flex flex-wrap items-end gap-3">
                @csrf
                <div class="min-w-[170px] flex-1 space-y-2">
                    <label for="generate_month" class="block text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Generate tagihan</label>
                    <input type="month" id="generate_month" name="month" value="{{ $month }}" required class="field py-2">
                </div>
                <x-ui.button type="submit">Buat tagihan <x-ui.icon name="plus" /></x-ui.button>
            </form>

            <form method="GET" action="{{ route('admin.invoices.index') }}" class="grid gap-3 border-t border-slate-200 pt-4 sm:grid-cols-[1fr_160px_auto_auto] sm:items-end lg:border-l lg:border-t-0 lg:pl-8 lg:pt-0">
                <input type="hidden" name="month" value="{{ $month }}">
                <div class="space-y-2">
                    <label for="search" class="block text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Cari</label>
                    <input type="text" id="search" name="search" value="{{ $search ?? '' }}" placeholder="No. tagihan, penghuni, kamar" class="field py-2">
                </div>
                <div class="space-y-2">
                    <label for="status" class="block text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Status</label>
                    <select id="status" name="status" class="field py-2">
                        <option value="">Semua status</option>
                        @foreach (\App\Models\Invoice::STATUSES as $option)
                            <option value="{{ $option }}" @selected($status === $option)>
                                {{ match ($option) {
                                    'partial' => 'Dibayar Sebagian',
                                    'cancelled' => 'Dibatalkan',
                                    'void' => 'Void',
                                    'unpaid' => 'Belum Lunas',
                                    'paid' => 'Lunas',
                                    'overdue' => 'Jatuh Tempo',
                                    default => Str::headline($option),
                                } }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <x-ui.button type="submit">Terapkan</x-ui.button>
                @if (($search ?? '') !== '' || $status !== '')
                    <a href="{{ route('admin.invoices.index', ['month' => $month]) }}" class="link text-xs sm:pb-3">Reset</a>
                @endif
            </form>
        </div>

        <x-ui.panel flush>
            @if ($invoices->isEmpty())
                <x-ui.empty message="Belum ada tagihan pada bulan ini. Gunakan tombol buat tagihan untuk menerbitkan tagihan aktif." />
            @else
                <div class="hidden overflow-x-auto lg:block">
                    <table class="table-ui">
                        <thead>
                            <tr>
                                <th class="th-ui">No. tagihan</th>
                                <th class="th-ui">Penghuni / kamar</th>
                                <th class="th-ui">Bulan</th>
                                <th class="th-ui">Jatuh tempo</th>
                                <th class="th-ui text-right">Total / dibayar</th>
                                <th class="th-ui">Status</th>
                                <th class="th-ui text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($invoices as $invoice)
                                <tr class="row-hover">
                                    <td class="td-ui text-[11px] font-medium tabular-nums text-slate-500">{{ $invoice->invoice_number }}</td>
                                    <td class="td-ui">
                                        <p class="text-[13px] font-medium">{{ $invoice->contract->user->name }}</p>
                                        <p class="mt-0.5 text-[11px] text-muted">Kamar {{ $invoice->contract->room->room_number }}</p>
                                    </td>
                                    <td class="td-ui whitespace-nowrap text-xs text-muted">
                                        {{ $invoice->billing_month->translatedFormat('F Y') }}
                                        @if ($invoice->is_prorated)
                                            <span class="ml-1 rounded bg-blue-50 px-1.5 py-0.5 text-[10px] font-semibold text-[#254EDB]">Prorata</span>
                                        @endif
                                    </td>
                                    <td class="td-ui whitespace-nowrap text-xs tabular-nums">{{ $invoice->due_date->format('d M Y') }}</td>
                                    <td class="td-ui text-right">
                                        <p class="text-[13px] font-semibold tabular-nums">{{ rupiah($invoice->total_amount) }}</p>
                                        <p class="mt-0.5 text-[11px] tabular-nums text-muted">
                                            {{ rupiah($invoice->amount_paid) }} dibayar
                                        </p>
                                    </td>
                                    <td class="td-ui">
                                        <x-ui.badge :tone="$invoice->statusTone()">{{ $invoice->statusLabel() }}</x-ui.badge>
                                    </td>
                                    <td class="td-ui text-right">
                                        <div class="flex flex-wrap items-center justify-end gap-x-3 gap-y-2 text-[11px] font-semibold">
                                            <a href="{{ route('admin.invoices.pdf', $invoice) }}" target="_blank" class="link">PDF</a>
                                            <a href="{{ route('admin.invoices.receipt', $invoice) }}" class="link">Kwitansi</a>
                                            <a href="{{ route('admin.invoices.history', $invoice) }}" class="link">Riwayat</a>
                                            <form method="POST" action="{{ route('admin.invoices.email', $invoice) }}">
                                                @csrf
                                                <button type="submit" class="link">Email</button>
                                            </form>

                                            @if ($invoice->isPayable())
                                                <a href="{{ route('admin.invoices.edit', $invoice) }}" class="link">Kelola</a>
                                                @if ($invoice->midtrans_order_id)
                                                    <form method="POST" action="{{ route('admin.invoices.check-payment', $invoice) }}">
                                                        @csrf
                                                        @method('PATCH')
                                                        <button type="submit" class="text-ink underline decoration-accent underline-offset-4 hover:bg-accent/40">Cek pembayaran</button>
                                                    </form>
                                                @endif
                                                <form method="POST" action="{{ route('admin.invoices.pay', $invoice) }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit" class="text-ink underline decoration-accent underline-offset-4 hover:bg-accent/40">Tandai lunas</button>
                                                </form>
                                            @elseif ($invoice->isPaid())
                                                <span class="font-semibold uppercase tracking-[0.18em] text-slate-400">Lunas {{ $invoice->paid_at?->format('d M Y') }}</span>
                                            @else
                                                <span class="font-semibold uppercase tracking-[0.18em] text-slate-400">{{ $invoice->statusLabel() }}</span>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="divide-y divide-line lg:hidden">
                    @foreach ($invoices as $invoice)
                        <div class="space-y-4 p-5">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="text-[11px] font-semibold uppercase tracking-[0.18em] text-slate-400">{{ $invoice->invoice_number }}</p>
                                    <p class="mt-1.5 text-sm font-semibold">{{ $invoice->contract->user->name }}</p>
                                    <p class="mt-0.5 text-[11px] text-muted">{{ $invoice->billing_month->translatedFormat('F Y') }} · Kamar {{ $invoice->contract->room->room_number }}</p>
                                </div>
                                <x-ui.badge :tone="$invoice->statusTone()">{{ $invoice->statusLabel() }}</x-ui.badge>
                            </div>
                            <div class="flex flex-wrap items-end justify-between gap-3 border-t border-line pt-4">
                                <div>
                                    <p class="display text-2xl tabular-nums">{{ rupiah($invoice->total_amount) }}</p>
                                    <p class="mt-1 text-[11px] tabular-nums text-slate-500">{{ rupiah($invoice->amount_paid) }} dibayar · sisa {{ rupiah($invoice->remainingAmount()) }}</p>
                                    <p class="mt-1 text-[11px] font-semibold uppercase tracking-[0.18em] text-slate-400">Jatuh tempo {{ $invoice->due_date->format('d M Y') }}</p>
                                </div>
                                <div class="flex flex-wrap items-center gap-3">
                                    <a href="{{ route('admin.invoices.pdf', $invoice) }}" target="_blank" class="link text-[11px]">PDF</a>
                                    <a href="{{ route('admin.invoices.receipt', $invoice) }}" class="link text-[11px]">Kwitansi</a>
                                    <a href="{{ route('admin.invoices.history', $invoice) }}" class="link text-[11px]">Riwayat</a>
                                    <form method="POST" action="{{ route('admin.invoices.email', $invoice) }}">
                                        @csrf
                                        <button type="submit" class="link text-[11px]">Email</button>
                                    </form>
                                    @if ($invoice->isPayable())
                                        <a href="{{ route('admin.invoices.edit', $invoice) }}" class="link text-[11px]">Kelola</a>
                                        @if ($invoice->midtrans_order_id)
                                            <form method="POST" action="{{ route('admin.invoices.check-payment', $invoice) }}">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" class="link text-[11px]">Cek pembayaran</button>
                                            </form>
                                        @endif
                                    @elseif ($invoice->isPaid())
                                        <span class="text-[11px] text-slate-500">Lunas {{ $invoice->paid_at?->format('d M Y') }}</span>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($invoices instanceof \Illuminate\Contracts\Pagination\Paginator)
                <div class="border-t border-line px-5 py-4">{{ $invoices->links() }}</div>
            @endif
        </x-ui.panel>
    </div>
</x-app-layout>
