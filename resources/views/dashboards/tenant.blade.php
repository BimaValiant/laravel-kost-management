<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
            <div>
                <p class="text-xs font-medium text-slate-500">{{ now()->translatedFormat('l, d F Y') }}</p>
                <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">
                    Halo, {{ Auth::user()->name }}
                </h1>
            </div>
            <div class="flex items-center gap-3">
                <x-ui.button variant="quiet" size="sm" :href="route('tenant.invoices.index')">
                    <x-ui.icon name="receipt" class="h-4 w-4 text-slate-500" />
                    Semua Tagihan
                </x-ui.button>
                <x-ui.button variant="quiet" size="sm" :href="route('tenant.contracts.index')">
                    <x-ui.icon name="file" class="h-4 w-4 text-slate-500" />
                    Kontrak &amp; Sewa
                </x-ui.button>
                <x-ui.button size="sm" :href="route('tenant.complaints.create')">
                    <x-ui.icon name="plus" class="h-4 w-4" />
                    Lapor Kerusakan
                </x-ui.button>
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

        <!-- Kartu Status Hunian (Clean White, 2-Kolom Desktop) -->
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-3 lg:items-stretch">
                <!-- Kolom Kiri (2 bagian): Info Kamar & Status Kontrak -->
                <div class="flex flex-col justify-between lg:col-span-2">
                    @if ($contract)
                        <div>
                            <div class="flex flex-wrap items-center gap-3">
                                <x-ui.badge tone="live">Kontrak Aktif</x-ui.badge>
                                <span class="text-xs font-medium text-slate-500">{{ $contract->room->type }}</span>
                            </div>

                            <h2 class="mt-4 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">
                                Kamar {{ $contract->room->room_number }}
                            </h2>

                            <div class="mt-2 flex items-center gap-2 text-sm text-slate-600">
                                <x-ui.icon name="building" class="h-4 w-4 shrink-0 text-slate-400" />
                                <span>{{ $contract->room->property->name }}</span>
                            </div>
                        </div>

                        @if (!empty($contract->room->facilities))
                            <div class="mt-6 flex flex-wrap gap-2 border-t border-slate-100 pt-5">
                                @foreach (array_slice($contract->room->facilities, 0, 6) as $facility)
                                    <span class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs font-medium text-slate-700">
                                        <x-ui.icon name="check" class="h-3 w-3 text-accent" />
                                        {{ $facility }}
                                    </span>
                                @endforeach
                            </div>
                        @endif
                    @else
                        <div class="flex flex-col items-start justify-center py-2">
                            <x-ui.badge tone="warn">Belum Ada Kontrak</x-ui.badge>
                            <h2 class="mt-4 text-2xl font-bold tracking-tight text-slate-900">
                                Anda belum memiliki kontrak hunian aktif
                            </h2>
                            <p class="mt-2 max-w-lg text-sm leading-relaxed text-slate-600">
                                Jelajahi katalog kamar kosong yang tersedia atau hubungi pemilik kost untuk aktivasi kontrak kamar Anda.
                            </p>
                            <div class="mt-5">
                                <x-ui.button :href="route('home')">
                                    Lihat Kamar Tersedia
                                    <x-ui.icon name="arrow-right" class="h-4 w-4" />
                                </x-ui.button>
                            </div>
                        </div>
                    @endif
                </div>

                <!-- Kolom Kanan (1 bagian): Ringkasan Masa Sewa -->
                <div class="flex flex-col justify-between gap-4 rounded-xl border border-slate-200/80 bg-slate-50 p-5">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Sisa Masa Sewa</p>
                        <p class="mt-2 text-3xl font-bold tracking-tight tabular-nums {{ $contract ? 'text-accent' : 'text-slate-400' }}">
                            {{ $remainingDays }}
                            <span class="text-sm font-medium text-slate-500">hari</span>
                        </p>
                    </div>

                    <div class="space-y-3 border-t border-slate-200/80 pt-4 text-sm">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-500">Jatuh tempo</span>
                            <span class="font-semibold text-slate-900 tabular-nums">
                                {{ $contract ? 'Tanggal '.$contract->due_day : '-' }}
                            </span>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-500">Periode sewa</span>
                            <span class="text-right font-medium text-slate-800 tabular-nums">
                                {{ $contract?->start_date?->format('d M Y') ?? '-' }} &ndash; {{ $contract?->end_date?->format('d M Y') ?? '-' }}
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Grid 3 Kartu Statistik -->
        <section class="grid grid-cols-1 gap-6 md:grid-cols-3">
            <div class="flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="flex items-start justify-between gap-4">
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Tagihan Belum Dibayar</p>
                    <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-red-50 text-red-600">
                        <x-ui.icon name="receipt" class="h-5 w-5" />
                    </span>
                </div>
                <p class="mt-4 text-2xl font-bold tracking-tight tabular-nums {{ $unpaidAmount > 0 ? 'text-red-600' : 'text-slate-900' }} sm:text-3xl">
                    {{ rupiah($unpaidAmount) }}
                </p>
                <p class="mt-2 text-xs text-slate-500">{{ $unpaidCount }} tagihan menunggu pembayaran</p>
            </div>

            <div class="flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="flex items-start justify-between gap-4">
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Komplain Berjalan</p>
                    <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-blue-50 text-[#254EDB]">
                        <x-ui.icon name="message" class="h-5 w-5" />
                    </span>
                </div>
                <p class="mt-4 text-2xl font-bold tracking-tight text-slate-900 tabular-nums sm:text-3xl">
                    {{ $activeComplaints }}
                </p>
                <p class="mt-2 text-xs text-slate-500">Menunggu atau sedang diproses</p>
            </div>

            <div class="flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="flex items-start justify-between gap-4">
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Alamat Properti</p>
                    <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-blue-50 text-[#254EDB]">
                        <x-ui.icon name="map-pin" class="h-5 w-5" />
                    </span>
                </div>
                <p class="mt-4 line-clamp-2 text-base font-semibold leading-snug text-slate-900">
                    {{ $contract?->room->property->address ?? 'Belum ada alamat hunian' }}
                </p>
                <p class="mt-2 text-xs text-slate-500">Lokasi hunian Anda saat ini</p>
            </div>
        </section>

        <!-- Grid 2 Kolom Bawah: Tagihan Terbaru & Komplain Terbaru -->
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <!-- Tagihan Terbaru -->
            <section class="flex flex-col rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-6 py-4">
                    <div>
                        <h2 class="text-base font-semibold text-slate-900">Tagihan Terbaru</h2>
                        <p class="mt-0.5 text-xs text-slate-500">Rincian tagihan sewa bulanan Anda</p>
                    </div>
                    <a href="{{ route('tenant.invoices.index') }}" class="text-xs font-semibold text-accent transition-colors hover:text-accent-hover">
                        Lihat semua &rarr;
                    </a>
                </div>

                @if ($invoices->isEmpty())
                    <div class="flex flex-1 items-center justify-center p-8 text-center">
                        <p class="text-sm text-slate-500">Belum ada tagihan untuk akun Anda.</p>
                    </div>
                @else
                    <div class="divide-y divide-slate-100">
                        @foreach ($invoices as $invoice)
                            <div class="flex flex-wrap items-center justify-between gap-4 px-6 py-4 transition-colors hover:bg-slate-50/70">
                                <div class="min-w-0">
                                    <p class="text-xs font-medium text-slate-500">{{ $invoice->billing_month->translatedFormat('F Y') }}</p>
                                    <p class="mt-0.5 text-sm font-semibold text-slate-900">{{ $invoice->invoice_number }}</p>
                                    <p class="mt-0.5 text-xs text-slate-500">Jatuh tempo {{ $invoice->due_date->format('d M Y') }}</p>
                                </div>

                                <div class="flex items-center gap-3">
                                    <div class="text-right">
                                        <p class="text-sm font-bold text-slate-900 tabular-nums">{{ rupiah($invoice->isPartial() ? $invoice->remainingAmount() : $invoice->total_amount) }}</p>
                                        <span class="mt-1 inline-block text-xs font-semibold {{ $invoice->isPaid() ? 'text-accent' : ($invoice->isClosed() ? 'text-slate-500' : 'text-red-600') }}">
                                            {{ $invoice->isPartial() ? 'Sisa / '.$invoice->statusLabel() : $invoice->statusLabel() }}
                                        </span>
                                    </div>
                                    @if ($invoice->isPayable())
                                        <form method="POST" action="{{ route('tenant.invoices.pay', $invoice) }}">
                                            @csrf
                                            <x-ui.button type="submit" size="sm">{{ $invoice->isPartial() ? 'Bayar Sisa' : 'Bayar Sekarang' }}</x-ui.button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>

            <!-- Komplain Terbaru -->
            <section class="flex flex-col rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-6 py-4">
                    <div>
                        <h2 class="text-base font-semibold text-slate-900">Komplain Terbaru</h2>
                        <p class="mt-0.5 text-xs text-slate-500">Status laporan kerusakan atau kendala kamar</p>
                    </div>
                    <a href="{{ route('tenant.complaints.index') }}" class="text-xs font-semibold text-accent transition-colors hover:text-accent-hover">
                        Lihat semua &rarr;
                    </a>
                </div>

                @if ($recentComplaints->isEmpty())
                    <div class="flex flex-1 flex-col items-center justify-center p-8 text-center">
                        <p class="text-sm text-slate-500">Belum ada laporan kerusakan yang dikirim.</p>
                        <x-ui.button variant="quiet" size="sm" class="mt-4" :href="route('tenant.complaints.create')">
                            <x-ui.icon name="plus" class="h-4 w-4" />
                            Buat Laporan Baru
                        </x-ui.button>
                    </div>
                @else
                    <div class="divide-y divide-slate-100">
                        @foreach ($recentComplaints as $complaint)
                            <div class="flex items-start justify-between gap-4 px-6 py-4 transition-colors hover:bg-slate-50/70">
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-slate-900">{{ $complaint->title }}</p>
                                    <p class="mt-0.5 line-clamp-1 text-xs text-slate-500">{{ $complaint->description }}</p>
                                    <p class="mt-1 text-[11px] text-slate-400">
                                        {{ $complaint->created_at->format('d M Y') }} &middot; Kamar {{ $complaint->room->room_number }}
                                    </p>
                                </div>
                                <x-ui.badge :tone="$complaint->status === 'resolved' ? 'live' : ($complaint->status === 'in_progress' ? 'warn' : 'quiet')">
                                    {{ Str::headline($complaint->status) }}
                                </x-ui.badge>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>
        </div>
    </div>
</x-app-layout>
