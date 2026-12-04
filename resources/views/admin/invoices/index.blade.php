<x-app-layout>
    <x-slot name="header">
        <h1 class="display text-4xl leading-none sm:text-5xl">Tagihan</h1>
    </x-slot>

    <div class="space-y-7">
        @include('admin.partials.messages')
        @include('admin.partials.month-filter', ['month' => $month, 'route' => 'admin.invoices.index'])

        <div class="grid grid-cols-1 gap-6 sm:grid-cols-3">
            <x-ui.stat label="Total tagihan" :value="rupiah($totalAmount)" note="Bulan tagihan terpilih" icon="receipt" />
            <x-ui.stat label="Sudah dibayar" :value="rupiah($paidAmount)" note="Pembayaran telah dikonfirmasi" tone="accent" icon="check-circle" />
            <x-ui.stat label="Belum dibayar" :value="rupiah($unpaidAmount)" note="Termasuk tagihan jatuh tempo" tone="alert" icon="clock" />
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
                            <option value="{{ $option }}" @selected($status === $option)>{{ Str::headline($option) }}</option>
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
                                <th class="th-ui text-right">Total</th>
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
                                    <td class="td-ui whitespace-nowrap text-xs text-muted">{{ $invoice->billing_month->translatedFormat('F Y') }}</td>
                                    <td class="td-ui whitespace-nowrap text-xs tabular-nums">{{ $invoice->due_date->format('d M Y') }}</td>
                                    <td class="td-ui text-right text-[13px] font-semibold tabular-nums">{{ rupiah($invoice->total_amount) }}</td>
                                    <td class="td-ui">
                                        <x-ui.badge :tone="$invoice->status === 'paid' ? 'live' : ($invoice->status === 'overdue' ? 'alert' : 'warn')">
                                            {{ Str::headline($invoice->status) }}
                                        </x-ui.badge>
                                    </td>
                                    <td class="td-ui text-right">
                                        <div class="flex items-center justify-end gap-4 text-[11px] font-semibold">
                                            <a href="{{ route('admin.invoices.receipt', $invoice) }}" class="link">Kwitansi</a>
                                            <a href="{{ route('admin.invoices.history', $invoice) }}" class="link">Riwayat</a>
                                            @if ($invoice->isPaid())
                                                <span class="font-semibold uppercase tracking-[0.18em] text-slate-400">Lunas {{ $invoice->paid_at?->format('d M Y') }}</span>
                                            @else
                                                <a href="{{ route('admin.invoices.edit', $invoice) }}" class="link">Edit biaya</a>
                                                <form method="POST" action="{{ route('admin.invoices.pay', $invoice) }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit" class="text-ink underline decoration-accent underline-offset-4 hover:bg-accent/40">Tandai lunas</button>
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
                    @foreach ($invoices as $invoice)
                        <div class="space-y-4 p-5">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="text-[11px] font-semibold uppercase tracking-[0.18em] text-slate-400">{{ $invoice->invoice_number }}</p>
                                    <p class="mt-1.5 text-sm font-semibold">{{ $invoice->contract->user->name }}</p>
                                    <p class="mt-0.5 text-[11px] text-muted">{{ $invoice->billing_month->translatedFormat('F Y') }} · Kamar {{ $invoice->contract->room->room_number }}</p>
                                </div>
                                <x-ui.badge :tone="$invoice->status === 'paid' ? 'live' : ($invoice->status === 'overdue' ? 'alert' : 'warn')">
                                    {{ Str::headline($invoice->status) }}
                                </x-ui.badge>
                            </div>
                            <div class="flex flex-wrap items-end justify-between gap-3 border-t border-line pt-4">
                                <div>
                                    <p class="display text-2xl tabular-nums">{{ rupiah($invoice->total_amount) }}</p>
                                    <p class="mt-1 text-[11px] font-semibold uppercase tracking-[0.18em] text-slate-400">Jatuh tempo {{ $invoice->due_date->format('d M Y') }}</p>
                                </div>
                                <div class="flex flex-wrap items-center gap-3">
                                    <a href="{{ route('admin.invoices.receipt', $invoice) }}" class="link text-[11px]">Kwitansi</a>
                                    <a href="{{ route('admin.invoices.history', $invoice) }}" class="link text-[11px]">Riwayat</a>
                                    @if ($invoice->isPaid())
                                        <span class="text-[11px] text-slate-500">Lunas {{ $invoice->paid_at?->format('d M Y') }}</span>
                                    @else
                                        <a href="{{ route('admin.invoices.edit', $invoice) }}" class="link text-[11px]">Edit biaya</a>
                                        <form method="POST" action="{{ route('admin.invoices.pay', $invoice) }}">
                                            @csrf
                                            @method('PATCH')
                                            <x-ui.button type="submit" size="sm">Lunas</x-ui.button>
                                        </form>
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
