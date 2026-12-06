<x-guest-layout>
    <div class="text-center">
        <p class="text-xs font-semibold uppercase tracking-[0.18em] text-[#254EDB]">Booking Online</p>
        <h1 class="mt-2 text-2xl font-bold tracking-tight text-[#0F172A]">Cek Status Booking</h1>
        <p class="mt-2 text-sm leading-relaxed text-slate-500">
            Masukkan kode booking yang Anda terima saat mengajukan sewa untuk melihat status pengajuan.
        </p>
    </div>

    @if (session('success'))
        <div class="mt-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-900" role="status">
            {{ session('success') }}
        </div>
    @endif

    @if (session('error'))
        <div class="mt-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-800" role="alert">
            {{ session('error') }}
        </div>
    @endif

    <form method="GET" action="{{ route('bookings.status') }}" class="mt-6 space-y-3">
        <div>
            <label for="reference" class="block text-xs font-semibold text-slate-700">Kode booking</label>
            <input
                id="reference"
                type="text"
                name="reference"
                value="{{ old('reference', $reference) }}"
                placeholder="Contoh: BK-AB12CD34EF"
                required
                autocomplete="off"
                class="mt-1.5 block w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm font-medium uppercase tracking-wide text-slate-900 outline-none transition focus:border-[#254EDB] focus:ring-2 focus:ring-[#254EDB]/15"
            >
            @error('reference')
                <p class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <button type="submit" class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-[#254EDB] px-4 py-2.5 text-sm font-semibold text-white shadow-sm shadow-[#254EDB]/25 transition-colors hover:bg-[#1E40AF]">
            <x-ui.icon name="search" class="h-4 w-4" />
            Lihat Status
        </button>
    </form>

    @if ($lookupError)
        <div class="mt-5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900" role="alert">
            {{ $lookupError }}
        </div>
    @endif

    @if ($booking)
        @php
            $tone = match ($booking->status) {
                \App\Models\Booking::STATUS_APPROVED, \App\Models\Booking::STATUS_CONVERTED => 'live',
                \App\Models\Booking::STATUS_REJECTED, \App\Models\Booking::STATUS_CANCELLED => 'alert',
                default => 'warn',
            };
        @endphp

        <div class="mt-6 space-y-5 border-t border-slate-100 pt-6">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-400">Kode booking</p>
                    <p class="mt-0.5 text-sm font-bold tracking-wide text-slate-900">{{ $booking->reference }}</p>
                </div>
                <x-ui.badge :tone="$tone">{{ $booking->statusLabel() }}</x-ui.badge>
            </div>

            <dl class="space-y-3 rounded-xl bg-slate-50 p-4 text-sm">
                <div class="flex items-start justify-between gap-4">
                    <dt class="text-slate-500">Nama</dt>
                    <dd class="text-right font-semibold text-slate-800">{{ $booking->name }}</dd>
                </div>
                <div class="flex items-start justify-between gap-4">
                    <dt class="text-slate-500">Kamar</dt>
                    <dd class="text-right font-semibold text-slate-800">
                        {{ $booking->room->room_number }}
                        <span class="block text-[11px] font-medium text-slate-500">{{ $booking->room->property->name }}</span>
                    </dd>
                </div>
                <div class="flex items-start justify-between gap-4">
                    <dt class="text-slate-500">Rencana masuk</dt>
                    <dd class="text-right font-semibold text-slate-800">{{ $booking->move_in_date->translatedFormat('d M Y') }}</dd>
                </div>
                <div class="flex items-start justify-between gap-4">
                    <dt class="text-slate-500">Durasi sewa</dt>
                    <dd class="text-right font-semibold text-slate-800">{{ $booking->duration_months }} bulan</dd>
                </div>
                @if ($booking->isOpen() && $booking->expires_at)
                    <div class="flex items-start justify-between gap-4">
                        <dt class="text-slate-500">Batas konfirmasi</dt>
                        <dd class="text-right font-semibold text-amber-700">{{ $booking->expires_at->translatedFormat('d M Y H:i') }}</dd>
                    </div>
                @endif
            </dl>

            @if ($booking->admin_note)
                <div class="rounded-xl border border-slate-200 px-4 py-3 text-xs leading-relaxed text-slate-600">
                    <span class="font-semibold text-slate-800">Catatan admin:</span> {{ $booking->admin_note }}
                </div>
            @endif

            @if ($booking->isConverted() && $booking->contract)
                <p class="text-center text-xs leading-relaxed text-slate-500">
                    Booking ini sudah menjadi kontrak sewa #{{ $booking->contract->id }}. Silakan masuk ke portal penghuni untuk mengakses tagihan.
                </p>
            @elseif ($booking->isOpen())
                <div class="rounded-xl border border-slate-200 p-4">
                    <p class="text-sm font-semibold text-slate-800">Ingin membatalkan pengajuan?</p>
                    <p class="mt-1 text-xs leading-relaxed text-slate-500">
                        Konfirmasi dengan email yang Anda gunakan saat booking. Kamar akan kembali tersedia setelah dibatalkan.
                    </p>

                    <form method="POST" action="{{ route('bookings.cancel') }}" class="mt-3 space-y-3"
                        onsubmit="return confirm('Batalkan booking ini?');">
                        @csrf
                        <input type="hidden" name="reference" value="{{ $booking->reference }}">
                        <div>
                            <label for="email" class="block text-xs font-semibold text-slate-700">Email booking</label>
                            <input
                                id="email"
                                type="email"
                                name="email"
                                value="{{ old('email') }}"
                                required
                                class="mt-1.5 block w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"
                            >
                            @error('email')
                                <p class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        @error('reference')
                            <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
                        <button type="submit" class="inline-flex w-full items-center justify-center rounded-xl border border-red-200 bg-red-50 px-4 py-2.5 text-sm font-semibold text-red-700 transition-colors hover:bg-red-100">
                            Batalkan Booking
                        </button>
                    </form>
                </div>
            @endif
        </div>
    @endif
</x-guest-layout>
