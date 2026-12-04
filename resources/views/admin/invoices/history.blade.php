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
            @if (! $invoice->isPaid())
                <a href="{{ route('admin.invoices.edit', $invoice) }}" class="link text-xs font-semibold">Edit biaya tagihan &rarr;</a>
            @endif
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
                </div>
                <div>
                    <p class="eyebrow">Status</p>
                    <div class="mt-2">
                        <x-ui.badge :tone="$invoice->status === \App\Models\Invoice::STATUS_PAID ? 'live' : ($invoice->status === \App\Models\Invoice::STATUS_OVERDUE ? 'alert' : 'warn')">
                            {{ Str::headline($invoice->status) }}
                        </x-ui.badge>
                        @if ($invoice->paid_at)
                            <span class="ml-2 text-[11px] text-muted">Lunas {{ $invoice->paid_at->format('d M Y H:i') }}</span>
                        @endif
                    </div>
                </div>
            </div>
        </x-ui.panel>

        <x-ui.panel title="Riwayat pembayaran & aktivitas" eyebrow="02 / Audit" flush>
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
