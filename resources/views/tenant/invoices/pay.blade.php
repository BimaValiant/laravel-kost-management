<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-accent">Pembayaran Midtrans</p>
                <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Bayar Tagihan</h1>
            </div>
            <a href="{{ route('tenant.invoices.index') }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-slate-600 transition-colors hover:text-slate-900">
                <x-ui.icon name="arrow-left" class="h-4 w-4" />
                Kembali ke Tagihan
            </a>
        </div>
    </x-slot>

    <div class="mx-auto max-w-4xl space-y-6">
        @include('admin.partials.messages')

        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
            <div class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-100 pb-6">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">{{ $invoice->invoice_number }}</p>
                    <p class="mt-2 text-3xl font-bold tracking-tight text-slate-900 tabular-nums sm:text-4xl">{{ rupiah($invoice->isPartial() ? $invoice->remainingAmount() : $invoice->total_amount) }}</p>
                    <p class="mt-1.5 text-sm text-slate-500">
                        {{ $invoice->isPartial() ? 'Sisa tagihan' : 'Total tagihan' }} &middot; jatuh tempo {{ $invoice->due_date->format('d M Y') }}
                    </p>
                </div>
                <x-ui.badge tone="warn">Menunggu Pembayaran</x-ui.badge>
            </div>

            <dl class="mt-6 grid grid-cols-1 gap-4 rounded-xl bg-slate-50 p-5 sm:grid-cols-2">
                <div>
                    <dt class="text-xs font-medium text-slate-500">Bulan tagihan</dt>
                    <dd class="mt-1 text-sm font-semibold text-slate-900">{{ $invoice->billing_month->translatedFormat('F Y') }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium text-slate-500">Kamar</dt>
                    <dd class="mt-1 text-sm font-semibold text-slate-900">{{ $invoice->contract->room->room_number }} &middot; {{ $invoice->contract->room->property->name }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium text-slate-500">Sewa dasar</dt>
                    <dd class="mt-1 text-sm font-semibold text-slate-900 tabular-nums">{{ rupiah($invoice->base_amount) }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium text-slate-500">Biaya tambahan</dt>
                    <dd class="mt-1 text-sm font-semibold text-slate-900 tabular-nums">{{ rupiah($invoice->additional_fee) }}</dd>
                </div>
                @if ((float) $invoice->amount_paid > 0)
                    <div>
                        <dt class="text-xs font-medium text-slate-500">Sudah dibayar</dt>
                        <dd class="mt-1 text-sm font-semibold text-emerald-700 tabular-nums">{{ rupiah($invoice->amount_paid) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium text-slate-500">Sisa yang ditagih Midtrans</dt>
                        <dd class="mt-1 text-sm font-semibold text-[#254EDB] tabular-nums">{{ rupiah($invoice->remainingAmount()) }}</dd>
                    </div>
                @endif
            </dl>

            <div class="mt-6 rounded-xl border border-blue-200 bg-blue-50/70 px-4 py-3.5">
                <p class="text-xs leading-relaxed text-slate-700">
                    Pilih QRIS atau Virtual Account pada jendela pembayaran Midtrans. Status tagihan akan berubah otomatis menjadi lunas setelah pembayaran terkonfirmasi.
                </p>
            </div>

            <div class="mt-6 flex flex-wrap items-center gap-4 border-t border-slate-100 pt-6">
                <x-ui.button id="pay-button" type="button" size="lg">
                    Bayar dengan Midtrans
                    <x-ui.icon name="arrow-right" class="h-4 w-4" />
                </x-ui.button>
                <a href="{{ route('tenant.invoices.index') }}" class="text-sm font-medium text-slate-600 transition-colors hover:text-slate-900">Kembali</a>
            </div>
        </section>
    </div>

    <script src="{{ $snap_js_url }}" data-client-key="{{ $client_key }}"></script>
    <script>
        document.getElementById('pay-button').addEventListener('click', function () {
            window.snap.pay(@json($token), {
                onSuccess: function () {
                    window.location.href = '{{ route('tenant.invoices.index', ['payment' => 'success']) }}';
                },
                onPending: function () {
                    window.location.href = '{{ route('tenant.invoices.index', ['payment' => 'pending']) }}';
                },
                onError: function () {
                    window.location.href = '{{ route('tenant.invoices.index', ['payment' => 'error']) }}';
                },
                onClose: function () {
                    // Tetap di halaman ini jika popup ditutup.
                }
            });
        });
    </script>
</x-app-layout>
