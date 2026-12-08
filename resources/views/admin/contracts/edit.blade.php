<x-app-layout>
    <x-slot name="header">
        <h1 class="display text-4xl leading-none sm:text-5xl">Kontrak {{ $contract->user->name }}</h1>
    </x-slot>

    <div class="max-w-4xl space-y-6">
        @include('admin.partials.messages')

        <div class="flex justify-end">
            <a href="{{ route('admin.audit-logs.index', ['search' => 'Kontrak #'.$contract->id]) }}" class="link text-xs font-semibold">
                Riwayat perubahan kontrak &rarr;
            </a>
        </div>

        <form method="POST" action="{{ route('admin.contracts.update', $contract) }}" enctype="multipart/form-data" class="space-y-6"
            x-data="{
                roomId: {{ (int) old('room_id', $contract->room_id) }},
                rent: {{ (float) old('monthly_rent', $contract->rent()) }},
                currentRoomId: {{ (int) $contract->room_id }},
                syncRoomPrice(event) {
                    if (this.roomId === this.currentRoomId) {
                        return;
                    }

                    const price = event.target.selectedOptions[0]?.dataset.price;

                    if (price) {
                        this.rent = Number(price);
                    }
                }
            }">
            @csrf
            @method('PUT')

            <section class="panel p-5 sm:p-8">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line pb-5">
                    <div class="flex items-center gap-3">
                        <span class="text-[11px] font-semibold uppercase tracking-[0.18em] text-slate-400">01</span>
                        <h2 class="display text-2xl">Data kontrak</h2>
                    </div>
                    @if ($contract->ktp_photo_path)
                        <a href="{{ route('files.show', ['type' => 'ktp', 'filename' => basename($contract->ktp_photo_path)]) }}" target="_blank" class="text-xs font-semibold text-[#254EDB] transition-colors hover:text-[#1E40AF]">Lihat KTP saat ini</a>
                    @endif
                </div>

                <div class="mt-7 rounded-xl border border-blue-200 bg-blue-50 px-4 py-3.5 text-sm leading-relaxed text-slate-700">
                    <p class="font-semibold text-[#254EDB]">Siklus kontrak otomatis</p>
                    <p class="mt-1">Mengganti kamar berarti memindahkan penghuni: kontrak lama diakhiri hari ini dan kontrak baru dibuat untuk kamar tujuan. Status kontrak tidak diubah dari halaman ini; gunakan aksi <span class="font-semibold">Perpanjang Sewa</span> atau <span class="font-semibold">Akhiri Sewa / Checkout</span> di daftar kontrak.</p>
                </div>

                <div class="mt-7 grid grid-cols-1 gap-6 sm:grid-cols-2">
                    <x-ui.field label="Penghuni" class="sm:col-span-2">
                        <div class="field bg-slate-50 text-slate-700">{{ $contract->user->name }} &middot; {{ $contract->user->email }}</div>
                    </x-ui.field>

                    <x-ui.field label="Kamar" for="room_id" class="sm:col-span-2" hint="Kamar saat ini dan kamar yang masih tersedia. Jika kamar diganti, kontrak baru dimulai hari ini, tanggal selesai mengikuti isian di bawah, dan harga sewa otomatis mengikuti harga kamar tujuan. Tagihan bulan berjalan pada kontrak lama dipangkas sampai H-1 dan tagihan bulan berikutnya yang belum dibayar di-void.">
                        @if ($contract->isActive())
                            <select id="room_id" name="room_id" class="field" x-model.number="roomId" @change="syncRoomPrice($event)">
                                @foreach ($rooms as $room)
                                    <option value="{{ $room->id }}" data-price="{{ (float) $room->price_monthly }}" @selected((int) old('room_id', $contract->room_id) === $room->id)>
                                        {{ $room->property->name }} &mdash; {{ $room->room_number }} ({{ Str::headline($room->status) }}) &middot; {{ rupiah($room->price_monthly) }}/bulan
                                    </option>
                                @endforeach
                            </select>
                        @else
                            <div class="field bg-slate-50 text-slate-700">{{ $contract->room->property->name }} &mdash; {{ $contract->room->room_number }} ({{ Str::headline($contract->room->status) }})</div>
                        @endif
                    </x-ui.field>

                    <x-ui.field label="Status kontrak">
                        <div class="field bg-slate-50 text-slate-700">{{ Str::headline($contract->status) }}</div>
                    </x-ui.field>

                    <x-ui.field label="Jatuh tempo tiap bulan" for="due_day">
                        <select id="due_day" name="due_day" required class="field">
                            @for ($day = 1; $day <= 31; $day++)
                                <option value="{{ $day }}" @selected(old('due_day', $contract->due_day) == $day)>Tanggal {{ $day }}</option>
                            @endfor
                        </select>
                    </x-ui.field>

                    <x-ui.field label="Harga sewa per bulan (Rp)" for="monthly_rent" hint="Harga terkunci di kontrak. Tagihan baru memakai harga ini; tagihan yang sudah terbit tidak berubah. Saat kamar diganti, harga otomatis mengikuti kamar tujuan dan masih dapat disesuaikan.">
                        <input type="number" id="monthly_rent" name="monthly_rent" min="0" step="1000" value="{{ old('monthly_rent', (float) $contract->rent()) }}" required class="field tabular-nums" x-model.number="rent">
                    </x-ui.field>

                    <x-ui.field label="Alasan perubahan harga (opsional)" for="price_change_reason" hint="Dicatat pada riwayat perubahan harga.">
                        <input type="text" id="price_change_reason" name="price_change_reason" value="{{ old('price_change_reason') }}" placeholder="Contoh: penyesuaian harga tahunan" class="field">
                    </x-ui.field>

                    <x-ui.field label="Tanggal efektif harga baru (opsional)" for="effective_date">
                        <input type="date" id="effective_date" name="effective_date" value="{{ old('effective_date') }}" class="field">
                    </x-ui.field>

                    <x-ui.field label="Tanggal mulai sewa" for="start_date" hint="Saat kamar diganti, kontrak baru otomatis dimulai hari ini sehingga isian ini tidak dipakai.">
                        <input type="date" id="start_date" name="start_date" value="{{ old('start_date', $contract->start_date->toDateString()) }}" required class="field" x-bind:readonly="roomId !== currentRoomId">
                    </x-ui.field>
                    <x-ui.field label="Tanggal selesai sewa" for="end_date">
                        <input type="date" id="end_date" name="end_date" value="{{ old('end_date', $contract->end_date->toDateString()) }}" required class="field">
                    </x-ui.field>

                    <x-ui.field label="Kontak darurat" for="emergency_contact" class="sm:col-span-2">
                        <input type="text" id="emergency_contact" name="emergency_contact" value="{{ old('emergency_contact', $contract->emergency_contact) }}" required class="field">
                    </x-ui.field>
                    <x-ui.field label="Ganti foto KTP (opsional)" for="ktp_photo" class="sm:col-span-2">
                        <input type="file" id="ktp_photo" name="ktp_photo" accept="image/*" class="field file:mr-4 file:rounded-lg file:border-0 file:bg-blue-50 file:px-4 file:py-2 file:text-xs file:font-semibold file:text-[#254EDB] hover:file:bg-blue-100">
                    </x-ui.field>
                </div>
            </section>

            <div class="flex flex-wrap items-center gap-4 border-t border-line pt-6">
                <x-ui.button type="submit">Simpan perubahan <x-ui.icon name="arrow-right" /></x-ui.button>
                <a href="{{ route('admin.contracts.index') }}" class="link text-xs">Batal</a>
            </div>
        </form>

        <x-ui.panel title="Riwayat perubahan harga" eyebrow="02 / Histori" flush>
            @if ($contract->priceHistories->isEmpty())
                <x-ui.empty message="Belum ada perubahan harga sewa untuk kontrak ini." />
            @else
                <div class="overflow-x-auto">
                    <table class="table-ui">
                        <thead>
                            <tr>
                                <th class="th-ui">Tanggal</th>
                                <th class="th-ui text-right">Harga lama</th>
                                <th class="th-ui text-right">Harga baru</th>
                                <th class="th-ui">Alasan</th>
                                <th class="th-ui">Diubah oleh</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($contract->priceHistories as $history)
                                <tr class="row-hover">
                                    <td class="td-ui whitespace-nowrap text-xs tabular-nums">
                                        {{ $history->effective_date?->format('d M Y') ?? $history->created_at->format('d M Y') }}
                                    </td>
                                    <td class="td-ui text-right text-xs tabular-nums">{{ rupiah($history->old_rent) }}</td>
                                    <td class="td-ui text-right text-xs font-semibold tabular-nums">{{ rupiah($history->new_rent) }}</td>
                                    <td class="td-ui text-xs text-muted">{{ $history->reason ?: '—' }}</td>
                                    <td class="td-ui text-xs text-muted">{{ $history->changedBy?->name ?? 'Sistem' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panel>
    </div>
</x-app-layout>
