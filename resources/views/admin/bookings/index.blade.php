<x-app-layout>
    <x-slot name="header">
        <div>
            <p class="eyebrow">Pemesanan</p>
            <h1 class="display mt-1 text-3xl sm:text-4xl">Pengajuan Booking</h1>
        </div>
    </x-slot>

    <div class="space-y-6">
        @include('admin.partials.messages')

        <form method="GET" action="{{ route('admin.bookings.index') }}" class="flex flex-wrap items-end gap-3 rounded-2xl border border-line bg-white p-4">
            <div class="min-w-[200px] flex-1">
                <label for="search" class="label">Cari</label>
                <input type="text" id="search" name="search" value="{{ $search }}" placeholder="Nama, email, no. HP, kamar" class="field py-2">
            </div>
            <div class="w-44">
                <label for="status" class="label">Status</label>
                <select id="status" name="status" class="field py-2">
                    <option value="">Semua status</option>
                    @foreach (\App\Models\Booking::STATUSES as $item)
                        <option value="{{ $item }}" @selected($status === $item)>{{ Str::headline($item) }}</option>
                    @endforeach
                </select>
            </div>
            <x-ui.button type="submit" size="sm">Filter</x-ui.button>
            @if ($search !== '' || $status !== '')
                <a href="{{ route('admin.bookings.index') }}" class="link text-xs">Reset</a>
            @endif
        </form>

        <x-ui.panel title="Daftar pengajuan booking" eyebrow="Booking Online" flush>
            @if ($bookings->isEmpty())
                <x-ui.empty message="Belum ada pengajuan booking." />
            @else
                <div class="overflow-x-auto">
                    <table class="table-ui">
                        <thead>
                            <tr>
                                <th class="th-ui">Pemohon</th>
                                <th class="th-ui">Kamar</th>
                                <th class="th-ui">Rencana Masuk</th>
                                <th class="th-ui">Status</th>
                                <th class="th-ui text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($bookings as $booking)
                                <tr class="row-hover">
                                    <td class="td-ui">
                                        <p class="text-[13px] font-semibold">{{ $booking->name }}</p>
                                        <p class="mt-0.5 font-mono text-[10px] font-semibold tracking-wide text-[#254EDB]">{{ $booking->reference }}</p>
                                        <p class="mt-0.5 text-[11px] text-muted">{{ $booking->phone }} · {{ $booking->email }}</p>
                                        @if ($booking->notes)
                                            <p class="mt-1 text-[11px] text-slate-600">"{{ $booking->notes }}"</p>
                                        @endif
                                    </td>
                                    <td class="td-ui">
                                        <p class="text-[13px] font-medium">Kamar {{ $booking->room->room_number }}</p>
                                        <p class="mt-0.5 text-[11px] text-muted">{{ $booking->room->property->name }}</p>
                                    </td>
                                    <td class="td-ui whitespace-nowrap text-xs">
                                        <p class="font-medium">{{ $booking->move_in_date->translatedFormat('d M Y') }}</p>
                                        <p class="mt-0.5 text-[11px] text-muted">{{ $booking->duration_months }} bulan</p>
                                    </td>
                                    <td class="td-ui">
                                        <x-ui.badge :tone="$booking->status === 'approved' || $booking->status === 'converted' ? 'live' : ($booking->status === 'rejected' || $booking->status === 'cancelled' ? 'alert' : 'warn')">
                                            {{ $booking->statusLabel() }}
                                        </x-ui.badge>
                                        @if ($booking->isOpen() && $booking->expires_at)
                                            <p class="mt-1 text-[10px] text-muted">
                                                Batas: {{ $booking->expires_at->translatedFormat('d M Y H:i') }}
                                            </p>
                                        @endif
                                        @if ($booking->admin_note)
                                            <p class="mt-1 max-w-[220px] whitespace-normal text-[10px] leading-relaxed text-slate-600">
                                                <span class="font-semibold">Catatan admin:</span> {{ $booking->admin_note }}
                                            </p>
                                        @endif
                                    </td>
                                    <td class="td-ui text-right">
                                        @if ($booking->isPending())
                                            <form method="POST" action="{{ route('admin.bookings.approve', $booking) }}" class="ml-auto flex w-56 flex-col gap-2">
                                                @csrf
                                                @method('PATCH')
                                                <label for="admin_note_{{ $booking->id }}" class="sr-only">Catatan admin</label>
                                                <textarea id="admin_note_{{ $booking->id }}" name="admin_note" rows="2" maxlength="500"
                                                    class="field px-3 py-2 text-xs" placeholder="Catatan admin (opsional)">{{ old('admin_note') }}</textarea>
                                                <div class="flex flex-wrap items-center justify-end gap-2">
                                                    <x-ui.button type="submit" size="sm">Setujui</x-ui.button>
                                                    <x-ui.button type="submit" formaction="{{ route('admin.bookings.reject', $booking) }}" variant="quiet" size="sm">Tolak</x-ui.button>
                                                    <x-ui.button type="submit" formaction="{{ route('admin.bookings.cancel', $booking) }}" variant="danger" size="sm">Batalkan</x-ui.button>
                                                </div>
                                            </form>
                                        @elseif ($booking->status === \App\Models\Booking::STATUS_APPROVED && $booking->room->status !== \App\Models\Room::STATUS_OCCUPIED)
                                            <div class="ml-auto flex w-56 flex-col items-end gap-2">
                                                <x-ui.button :href="route('admin.contracts.create', ['booking_id' => $booking->id])" size="sm">
                                                    Buat Kontrak
                                                </x-ui.button>
                                                <form method="POST" action="{{ route('admin.bookings.cancel', $booking) }}" class="w-full space-y-2">
                                                    @csrf
                                                    @method('PATCH')
                                                    <label for="admin_note_{{ $booking->id }}" class="sr-only">Catatan admin</label>
                                                    <textarea id="admin_note_{{ $booking->id }}" name="admin_note" rows="2" maxlength="500"
                                                        class="field px-3 py-2 text-xs" placeholder="Catatan pembatalan (opsional)">{{ old('admin_note') }}</textarea>
                                                    <div class="flex justify-end">
                                                        <x-ui.button type="submit" variant="danger" size="sm">Batalkan</x-ui.button>
                                                    </div>
                                                </form>
                                            </div>
                                        @elseif ($booking->status === \App\Models\Booking::STATUS_CONVERTED)
                                            <div class="ml-auto flex w-56 flex-col items-end gap-2">
                                                @if ($booking->contract)
                                                    <x-ui.button :href="route('admin.contracts.edit', $booking->contract)" variant="quiet" size="sm">
                                                        Lihat Kontrak #{{ $booking->contract->id }}
                                                    </x-ui.button>
                                                @endif
                                                <span class="text-[11px] text-muted">Sudah dikonversi</span>
                                            </div>
                                        @else
                                            <span class="text-[11px] text-muted">
                                                {{ $booking->reviewed_at?->translatedFormat('d M Y H:i') }}
                                            </span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($bookings->hasPages())
                    <div class="border-t border-line px-6 py-4">
                        {{ $bookings->links() }}
                    </div>
                @endif
            @endif
        </x-ui.panel>
    </div>
</x-app-layout>
