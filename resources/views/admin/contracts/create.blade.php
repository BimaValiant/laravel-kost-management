<x-app-layout>
    <x-slot name="header">
        <h1 class="display text-4xl leading-none sm:text-5xl">Penghuni &amp; kontrak baru</h1>
    </x-slot>

    <div class="max-w-4xl space-y-6">
        @include('admin.partials.messages')

        @if ($booking)
            <div class="rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-xs font-medium text-slate-800">
                Data penghuni dan kamar diisi otomatis dari pengajuan booking #{{ $booking->id }} ({{ $booking->name }}).
            </div>
        @endif

        @php
            $oldTenantId = old('user_id');
            $suggestedTenantId = $booking ? $tenants->firstWhere('email', $booking->email)?->id : null;
            $selectedTenantId = $oldTenantId !== null
                ? ($tenants->contains('id', (int) $oldTenantId) ? (int) $oldTenantId : null)
                : $suggestedTenantId;
        @endphp

        <form method="POST" action="{{ route('admin.contracts.store') }}" enctype="multipart/form-data" class="space-y-6"
            x-data="{ existingTenant: @js((bool) $selectedTenantId) }">
            @csrf
            @if ($booking)
                <input type="hidden" name="booking_id" value="{{ $booking->id }}">
            @elseif (old('booking_id'))
                <input type="hidden" name="booking_id" value="{{ old('booking_id') }}">
            @endif

            <section class="panel p-5 sm:p-8">
                <div class="flex items-center gap-3 border-b border-line pb-5">
                    <span class="text-[11px] font-semibold uppercase tracking-[0.18em] text-slate-400">01</span>
                    <div>
                        <h2 class="display text-2xl">Data penghuni</h2>
                        <p class="mt-1 text-[11px] text-muted">Hubungkan akun tenant yang sudah mendaftar sendiri, atau buat akun baru.</p>
                    </div>
                </div>

                <div class="mt-7 space-y-6">
                    <x-ui.field label="Akun tenant" for="user_id" hint="Pilih akun tenant yang sudah mendaftar sendiri di halaman publik. Biarkan kosong untuk membuat akun baru.">
                        <select id="user_id" name="user_id" class="field" x-on:change="existingTenant = $event.target.value !== ''">
                            <option value="">&mdash; Buat akun baru &mdash;</option>
                            @foreach ($tenants as $tenant)
                                <option value="{{ $tenant->id }}" @selected((string) $selectedTenantId === (string) $tenant->id)>
                                    {{ $tenant->name }} &mdash; {{ $tenant->email }}
                                </option>
                            @endforeach
                        </select>
                        @if ($tenants->isEmpty())
                            <p class="mt-2 text-xs font-medium text-slate-500">Belum ada akun tenant terdaftar tanpa kontrak aktif. Isi data di bawah untuk membuat akun baru.</p>
                        @endif
                    </x-ui.field>

                    <div x-show="existingTenant" x-cloak class="rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-xs leading-relaxed text-slate-700">
                        Akun tenant yang dipilih akan dihubungkan ke kontrak ini. Nama, email, dan kata sandi akun tidak diubah.
                    </div>

                    <div class="grid grid-cols-1 gap-6 sm:grid-cols-2" x-show="! existingTenant" x-cloak>
                        <x-ui.field label="Nama lengkap" for="name">
                            <input type="text" id="name" name="name" value="{{ old('name', $booking?->name) }}" required class="field" autocomplete="name" x-bind:disabled="existingTenant">
                        </x-ui.field>
                        <x-ui.field label="Email" for="email">
                            <input type="email" id="email" name="email" value="{{ old('email', $booking?->email) }}" required class="field" autocomplete="email" x-bind:disabled="existingTenant">
                        </x-ui.field>
                        <x-ui.field label="Nomor WhatsApp" for="phone" hint="Opsional, dipakai untuk notifikasi tagihan.">
                            <input type="text" id="phone" name="phone" value="{{ old('phone', $booking?->phone) }}" class="field" placeholder="08xxxxxxxxxx" x-bind:disabled="existingTenant">
                        </x-ui.field>
                        <x-ui.field label="Kata sandi akun" for="password" hint="Minimal 8 karakter. Sampaikan ke penghuni setelah pendaftaran.">
                            <input type="text" id="password" name="password" value="{{ old('password') }}" required minlength="8" class="field" x-bind:disabled="existingTenant">
                        </x-ui.field>
                    </div>
                </div>
            </section>

            <section class="panel p-5 sm:p-8">
                <div class="flex items-center gap-3 border-b border-line pb-5">
                    <span class="text-[11px] font-semibold uppercase tracking-[0.18em] text-slate-400">02</span>
                    <h2 class="display text-2xl">Data kontrak</h2>
                </div>

                <div class="mt-7 grid grid-cols-1 gap-6 sm:grid-cols-2">
                    <x-ui.field label="Pilih kamar" for="room_id" class="sm:col-span-2" hint="Hanya kamar berstatus tersedia yang ditampilkan. Harga sewa dikunci dari harga kamar saat kontrak ini dibuat.">
                        <select id="room_id" name="room_id" required class="field">
                            <option value="">-- Pilih kamar --</option>
                            @foreach ($rooms as $room)
                                <option value="{{ $room->id }}" @selected(old('room_id', $booking?->room_id) == $room->id)>
                                    {{ $room->property->name }} &mdash; {{ $room->room_number }} ({{ rupiah($room->price_monthly) }}/bulan){{ $room->status === \App\Models\Room::STATUS_BOOKED ? ' [Booked]' : '' }}
                                </option>
                            @endforeach
                        </select>
                        @if ($rooms->isEmpty())
                            <p class="mt-2 text-xs font-medium text-red-600">Tidak ada kamar berstatus available.</p>
                        @endif
                    </x-ui.field>

                    @php
                        $defaultStart = $booking?->move_in_date?->toDateString() ?? now()->toDateString();
                        $defaultEnd = $booking?->move_in_date
                            ? $booking->move_in_date->copy()->addMonths($booking->duration_months)->toDateString()
                            : now()->addYear()->toDateString();
                    @endphp
                    <x-ui.field label="Tanggal mulai sewa" for="start_date">
                        <input type="date" id="start_date" name="start_date" value="{{ old('start_date', $defaultStart) }}" required class="field">
                    </x-ui.field>
                    <x-ui.field label="Tanggal selesai sewa" for="end_date">
                        <input type="date" id="end_date" name="end_date" value="{{ old('end_date', $defaultEnd) }}" required class="field">
                    </x-ui.field>
                    <x-ui.field label="Jatuh tempo tiap bulan" for="due_day">
                        <select id="due_day" name="due_day" required class="field">
                            @for ($day = 1; $day <= 31; $day++)
                                <option value="{{ $day }}" @selected(old('due_day', 5) == $day)>Tanggal {{ $day }}</option>
                            @endfor
                        </select>
                    </x-ui.field>
                    <x-ui.field label="Status kontrak" for="status">
                        <select id="status" name="status" required class="field">
                            @foreach ($statuses as $status)
                                <option value="{{ $status }}" @selected(old('status', 'active') === $status)>{{ Str::headline($status) }}</option>
                            @endforeach
                        </select>
                    </x-ui.field>
                    <x-ui.field label="Kontak darurat" for="emergency_contact" class="sm:col-span-2">
                        <input type="text" id="emergency_contact" name="emergency_contact" value="{{ old('emergency_contact') }}" required class="field" placeholder="Nama & nomor telepon">
                    </x-ui.field>
                    <x-ui.field label="Foto KTP (JPG/PNG, maks. 2 MB)" for="ktp_photo" class="sm:col-span-2">
                        <input type="file" id="ktp_photo" name="ktp_photo" accept="image/*" required class="field file:mr-4 file:rounded-lg file:border-0 file:bg-blue-50 file:px-4 file:py-2 file:text-xs file:font-semibold file:text-[#254EDB] hover:file:bg-blue-100">
                    </x-ui.field>
                </div>
            </section>

            <div class="flex flex-wrap items-center gap-4 border-t border-line pt-6">
                <x-ui.button type="submit">Simpan kontrak <x-ui.icon name="arrow-right" /></x-ui.button>
                <a href="{{ route('admin.contracts.index') }}" class="link text-xs">Batal</a>
            </div>
        </form>
    </div>
</x-app-layout>
