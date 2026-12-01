<x-app-layout>
    <x-slot name="header">
        <h1 class="display text-4xl leading-none sm:text-5xl">{{ $invoice->invoice_number }}</h1>
    </x-slot>

    <div class="max-w-3xl space-y-6">
        @include('admin.partials.messages')

        <x-ui.panel title="Rincian tagihan" eyebrow="01 / Informasi">
            <dl class="grid grid-cols-1 gap-x-8 gap-y-5 sm:grid-cols-2">
                <div>
                    <dt class="eyebrow">Penghuni</dt>
                    <dd class="mt-2 text-sm font-medium">{{ $invoice->contract->user->name }}</dd>
                </div>
                <div>
                    <dt class="eyebrow">Kamar</dt>
                    <dd class="mt-2 text-sm">{{ $invoice->contract->room->room_number }} &middot; {{ $invoice->contract->room->property->name }}</dd>
                </div>
                <div>
                    <dt class="eyebrow">Bulan tagihan</dt>
                    <dd class="mt-2 text-sm">{{ $invoice->billing_month->translatedFormat('F Y') }}</dd>
                </div>
                <div>
                    <dt class="eyebrow">Jatuh tempo</dt>
                    <dd class="mt-2 text-sm tabular-nums">{{ $invoice->due_date->format('d M Y') }}</dd>
                </div>
            </dl>
        </x-ui.panel>

        <div x-data='{ fee: {{ (float) old('additional_fee', $invoice->additional_fee) }}, note: @js(old('additional_note', $invoice->additional_note ?? '')) }'
             class="panel p-5 sm:p-8">
            <div class="flex items-center gap-3 border-b border-line pb-5">
                <span class="text-[11px] font-semibold uppercase tracking-[0.18em] text-slate-400">02</span>
                <h2 class="display text-2xl">Biaya tambahan</h2>
            </div>

            <div class="mt-6 space-y-3 rounded-xl border border-slate-200 bg-slate-50 p-5">
                <div class="flex items-center justify-between gap-4 text-xs text-slate-500">
                    <span>Biaya sewa dasar</span>
                    <span class="tabular-nums">{{ rupiah($invoice->base_amount) }}</span>
                </div>
                <div class="flex items-center justify-between gap-4 border-t border-slate-200 pt-3">
                    <span class="text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Total tagihan</span>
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
    </div>
</x-app-layout>
