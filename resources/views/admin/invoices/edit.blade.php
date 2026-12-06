<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-end">
            <h1 class="display text-4xl leading-none sm:text-5xl">{{ $invoice->invoice_number }}</h1>
            <div class="flex flex-wrap items-center gap-3 text-[11px] font-semibold">
                <a href="{{ route('admin.invoices.pdf', $invoice) }}" target="_blank" class="link">Unduh PDF</a>
                <a href="{{ route('admin.invoices.receipt', $invoice) }}" class="link">Kwitansi</a>
                <a href="{{ route('admin.invoices.history', $invoice) }}" class="link">Riwayat</a>
            </div>
        </div>
    </x-slot>

    <div class="max-w-4xl space-y-6">
        @include('admin.partials.messages')

        <x-ui.panel title="Rincian tagihan" eyebrow="01 / Informasi">
            <dl class="grid grid-cols-1 gap-x-8 gap-y-5 sm:grid-cols-2">
                <div>
                    <dt class="eyebrow">Penghuni</dt>
                    <dd class="mt-2 text-sm font-medium">{{ $invoice->contract->user->name }}</dd>
                    <dd class="mt-0.5 text-[11px] text-muted">{{ $invoice->contract->user->email }}</dd>
                </div>
                <div>
                    <dt class="eyebrow">Kamar</dt>
                    <dd class="mt-2 text-sm">{{ $invoice->contract->room->room_number }} &middot; {{ $invoice->contract->room->property->name }}</dd>
                </div>
                <div>
                    <dt class="eyebrow">Bulan tagihan</dt>
                    <dd class="mt-2 text-sm">{{ $invoice->billing_month->translatedFormat('F Y') }}</dd>
                    @if ($invoice->is_prorated)
                        <dd class="mt-1 text-[11px] text-[#254EDB]">
                            Prorata {{ $invoice->proration_days }} dari {{ $invoice->billing_month->daysInMonth }} hari
                        </dd>
                    @endif
                </div>
                <div>
                    <dt class="eyebrow">Periode sewa</dt>
                    <dd class="mt-2 text-sm tabular-nums">
                        @if ($invoice->period_start && $invoice->period_end)
                            {{ $invoice->period_start->format('d M Y') }} &ndash; {{ $invoice->period_end->format('d M Y') }}
                        @else
                            {{ $invoice->billing_month->translatedFormat('F Y') }}
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="eyebrow">Jatuh tempo</dt>
                    <dd class="mt-2 text-sm tabular-nums">{{ $invoice->due_date->format('d M Y') }}</dd>
                </div>
                <div>
                    <dt class="eyebrow">Status</dt>
                    <dd class="mt-2"><x-ui.badge :tone="$invoice->statusTone()">{{ $invoice->statusLabel() }}</x-ui.badge></dd>
                </div>
            </dl>

            <div class="mt-6 grid grid-cols-1 gap-3 rounded-xl border border-slate-200 bg-slate-50 p-5 sm:grid-cols-3">
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Total tagihan</p>
                    <p class="display mt-1 text-2xl tabular-nums">{{ rupiah($invoice->total_amount) }}</p>
                </div>
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Sudah dibayar</p>
                    <p class="display mt-1 text-2xl tabular-nums">{{ rupiah($invoice->amount_paid) }}</p>
                </div>
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Sisa</p>
                    <p class="display mt-1 text-2xl tabular-nums">{{ rupiah($invoice->remainingAmount()) }}</p>
                </div>
            </div>

            @if ($invoice->payment_type || $invoice->transaction_id || $invoice->settlement_time)
                <dl class="mt-5 grid grid-cols-1 gap-4 rounded-xl border border-blue-200 bg-blue-50/60 p-5 text-xs sm:grid-cols-3">
                    <div>
                        <dt class="font-semibold text-slate-500">Metode</dt>
                        <dd class="mt-1 font-medium">{{ $invoice->payment_type ?: '—' }}</dd>
                    </div>
                    <div>
                        <dt class="font-semibold text-slate-500">ID transaksi</dt>
                        <dd class="mt-1 break-all font-medium">{{ $invoice->transaction_id ?: '—' }}</dd>
                    </div>
                    <div>
                        <dt class="font-semibold text-slate-500">Settlement</dt>
                        <dd class="mt-1 font-medium tabular-nums">{{ $invoice->settlement_time?->format('d M Y H:i') ?? '—' }}</dd>
                    </div>
                </dl>
            @endif
        </x-ui.panel>

        @if ($invoice->remainingAmount() > 0)
            <x-ui.panel title="Catat pembayaran" eyebrow="02 / Pembayaran">
                <p class="text-xs leading-relaxed text-slate-600">
                    Gunakan form ini untuk mencatat pembayaran tunai/transfer sebagian. Sisa tagihan akan dihitung otomatis.
                </p>

                <form method="POST" action="{{ route('admin.invoices.payments.store', $invoice) }}" class="mt-5 grid grid-cols-1 gap-5 sm:grid-cols-2">
                    @csrf
                    <x-ui.field label="Nominal pembayaran (Rp)" for="amount">
                        <input type="number" id="amount" name="amount" min="0.01" max="{{ $invoice->remainingAmount() }}" step="1000" value="{{ old('amount', $invoice->remainingAmount()) }}" required class="field tabular-nums">
                    </x-ui.field>
                    <x-ui.field label="Metode / tipe pembayaran" for="payment_type">
                        <select id="payment_type" name="payment_type" class="field">
                            <option value="manual" @selected(old('payment_type') === 'manual')>Transfer manual</option>
                            <option value="cash" @selected(old('payment_type') === 'cash')>Tunai</option>
                            <option value="bank_transfer" @selected(old('payment_type') === 'bank_transfer')>Bank transfer</option>
                            <option value="qris" @selected(old('payment_type') === 'qris')>QRIS</option>
                            <option value="other" @selected(old('payment_type') === 'other')>Lainnya</option>
                        </select>
                    </x-ui.field>
                    <x-ui.field label="ID transaksi (opsional)" for="transaction_id">
                        <input type="text" id="transaction_id" name="transaction_id" value="{{ old('transaction_id') }}" class="field">
                    </x-ui.field>
                    <x-ui.field label="Tanggal pembayaran" for="paid_at">
                        <input type="date" id="paid_at" name="paid_at" value="{{ old('paid_at', now()->toDateString()) }}" class="field">
                    </x-ui.field>
                    <x-ui.field label="Catatan (opsional)" for="note" class="sm:col-span-2">
                        <input type="text" id="note" name="note" value="{{ old('note') }}" class="field" placeholder="Contoh: transfer BCA atas nama penghuni">
                    </x-ui.field>
                    <div class="sm:col-span-2">
                        <x-ui.button type="submit">Simpan pembayaran <x-ui.icon name="arrow-right" /></x-ui.button>
                    </div>
                </form>
            </x-ui.panel>
        @endif

        <div x-data='{ fee: {{ (float) old('additional_fee', $invoice->additional_fee) }}, note: @js(old('additional_note', $invoice->additional_note ?? '')) }'
             class="panel p-5 sm:p-8">
            <div class="flex items-center gap-3 border-b border-line pb-5">
                <span class="text-[11px] font-semibold uppercase tracking-[0.18em] text-slate-400">03</span>
                <h2 class="display text-2xl">Biaya tambahan</h2>
            </div>

            <div class="mt-6 space-y-3 rounded-xl border border-slate-200 bg-slate-50 p-5">
                <div class="flex items-center justify-between gap-4 text-xs text-slate-500">
                    <span>Biaya sewa dasar</span>
                    <span class="tabular-nums">{{ rupiah($invoice->base_amount) }}</span>
                </div>
                <div class="flex items-center justify-between gap-4 text-xs text-slate-500">
                    <span>Sudah dibayar</span>
                    <span class="tabular-nums">{{ rupiah($invoice->amount_paid) }}</span>
                </div>
                <div class="flex items-center justify-between gap-4 border-t border-slate-200 pt-3">
                    <span class="text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Total tagihan baru</span>
                    <span class="display text-2xl tabular-nums">Rp <span x-text="new Intl.NumberFormat('id-ID').format({{ (float) $invoice->base_amount }} + Number(fee || 0))"></span></span>
                </div>
            </div>

            <form method="POST" action="{{ route('admin.invoices.update', $invoice) }}" class="mt-7 space-y-6">
                @csrf
                @method('PUT')

                <div class="space-y-3">
                    <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Tambahkan biaya cepat</p>
                    <div class="flex flex-wrap gap-2">
                        @foreach ([
                            ['label' => 'Listrik', 'amount' => 150000],
                            ['label' => 'Air', 'amount' => 50000],
                            ['label' => 'Sampah', 'amount' => 25000],
                            ['label' => 'Denda', 'amount' => 100000],
                        ] as $preset)
                            <button type="button"
                                    @click="fee = Number(fee || 0) + {{ $preset['amount'] }}; note = (note ? note + ', ' : '') + '{{ $preset['label'] }}'"
                                    class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-[11px] font-semibold uppercase tracking-[0.12em] text-slate-600 transition-colors hover:border-[#254EDB] hover:bg-blue-50 hover:text-[#254EDB]">
                                + {{ $preset['label'] }} ({{ rupiah($preset['amount']) }})
                            </button>
                        @endforeach
                        <button type="button" @click="fee = 0; note = ''"
                                class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-[11px] font-semibold uppercase tracking-[0.12em] text-slate-500 transition-colors hover:border-slate-300 hover:text-slate-700">
                            Reset
                        </button>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-6 sm:grid-cols-2">
                    <x-ui.field label="Total biaya tambahan (Rp)" for="additional_fee">
                        <input type="number" id="additional_fee" name="additional_fee" min="0" step="1000" required x-model.number="fee" class="field tabular-nums">
                    </x-ui.field>
                    <x-ui.field label="Keterangan biaya" for="additional_note">
                        <textarea id="additional_note" name="additional_note" rows="3" x-model="note" class="field" placeholder="Contoh: Listrik, Air, Sampah"></textarea>
                    </x-ui.field>
                </div>

                <div class="flex flex-wrap items-center gap-4 border-t border-line pt-6">
                    <x-ui.button type="submit">Simpan tagihan <x-ui.icon name="arrow-right" /></x-ui.button>
                    <a href="{{ route('admin.invoices.index', ['month' => $invoice->billing_month->format('Y-m')]) }}" class="link text-xs">Batal</a>
                </div>
            </form>
        </div>

        <x-ui.panel title="Tindakan tagihan" eyebrow="04 / Aksi">
            <div class="flex flex-wrap items-start gap-3">
                @if ($invoice->midtrans_order_id)
                    <form method="POST" action="{{ route('admin.invoices.check-payment', $invoice) }}">
                        @csrf
                        @method('PATCH')
                        <x-ui.button type="submit" size="sm">Cek pembayaran Midtrans</x-ui.button>
                    </form>
                @endif

                <form method="POST" action="{{ route('admin.invoices.email', $invoice) }}">
                    @csrf
                    <x-ui.button type="submit" size="sm">Kirim tagihan via email</x-ui.button>
                </form>
            </div>

            <div class="mt-6 grid grid-cols-1 gap-4 border-t border-line pt-6 sm:grid-cols-2">
                <form method="POST" action="{{ route('admin.invoices.cancel', $invoice) }}" class="space-y-3 rounded-xl border border-amber-200 bg-amber-50/60 p-4">
                    @csrf
                    @method('PATCH')
                    <p class="text-xs font-semibold text-amber-800">Batalkan tagihan</p>
                    <input type="text" name="reason" maxlength="255" placeholder="Alasan pembatalan (opsional)" class="field py-2 text-xs">
                    <x-ui.button type="submit" size="sm">Batalkan</x-ui.button>
                </form>

                <form method="POST" action="{{ route('admin.invoices.void', $invoice) }}" class="space-y-3 rounded-xl border border-slate-200 bg-slate-50 p-4">
                    @csrf
                    @method('PATCH')
                    <p class="text-xs font-semibold text-slate-700">Tandai void</p>
                    <input type="text" name="reason" maxlength="255" placeholder="Alasan void (opsional)" class="field py-2 text-xs">
                    <x-ui.button type="submit" size="sm">Void</x-ui.button>
                </form>
            </div>
        </x-ui.panel>

        @if ($invoice->payments->isNotEmpty())
            <x-ui.panel title="Riwayat pembayaran" eyebrow="05 / Ledger" flush>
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
    </div>
</x-app-layout>
