<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-accent">Sewa &amp; Dokumen</p>
                <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Kontrak &amp; Permintaan</h1>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <x-ui.button variant="quiet" size="sm" :href="route('tenant.payments.index')">
                    <x-ui.icon name="wallet" class="h-4 w-4 text-slate-500" />
                    Riwayat Pembayaran
                </x-ui.button>
                <a href="{{ route('tenant.dashboard') }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-slate-600 transition-colors hover:text-slate-900">
                    <x-ui.icon name="arrow-left" class="h-4 w-4" />
                    Beranda
                </a>
            </div>
        </div>
    </x-slot>

    <div class="space-y-6">
        @include('admin.partials.messages')

        @if (! $activeContract)
            <div class="flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3.5" role="alert">
                <x-ui.icon name="clock" class="mt-0.5 h-4 w-4 shrink-0 text-amber-600" />
                <p class="text-sm leading-relaxed text-amber-900">
                    Anda belum memiliki kontrak aktif. Perpanjangan sewa dan permintaan pindah kamar dapat diajukan setelah kontrak aktif tersedia.
                </p>
            </div>
        @endif

        @if ($activeContract)
            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
                <div class="flex flex-wrap items-start justify-between gap-5">
                    <div>
                        <div class="flex flex-wrap items-center gap-3">
                            <x-ui.badge tone="live">Kontrak Aktif</x-ui.badge>
                            <span class="text-xs font-medium text-slate-500">{{ $activeContract->room->type }}</span>
                        </div>
                        <h2 class="mt-4 text-2xl font-bold tracking-tight text-slate-900">
                            Kamar {{ $activeContract->room->room_number }}
                        </h2>
                        <p class="mt-1 text-sm text-slate-600">{{ $activeContract->room->property->name }}</p>
                    </div>
                    <x-ui.button :href="route('tenant.contracts.pdf', $activeContract)">
                        <x-ui.icon name="download" class="h-4 w-4" />
                        Unduh Kontrak PDF
                    </x-ui.button>
                </div>

                <dl class="mt-6 grid grid-cols-2 gap-4 rounded-xl bg-slate-50 p-4 text-xs lg:grid-cols-4">
                    <div>
                        <dt class="font-medium text-slate-500">Mulai</dt>
                        <dd class="mt-1 font-semibold text-slate-900 tabular-nums">{{ $activeContract->start_date->format('d M Y') }}</dd>
                    </div>
                    <div>
                        <dt class="font-medium text-slate-500">Selesai</dt>
                        <dd class="mt-1 font-semibold text-slate-900 tabular-nums">{{ $activeContract->end_date->format('d M Y') }}</dd>
                    </div>
                    <div>
                        <dt class="font-medium text-slate-500">Sewa / bulan</dt>
                        <dd class="mt-1 font-semibold text-slate-900 tabular-nums">{{ rupiah($activeContract->rent()) }}</dd>
                    </div>
                    <div>
                        <dt class="font-medium text-slate-500">Jatuh tempo</dt>
                        <dd class="mt-1 font-semibold text-slate-900">Tanggal {{ $activeContract->due_day }}</dd>
                    </div>
                </dl>
            </section>

            @php
                $pendingTypes = $requests->where('status', \App\Models\TenantRequest::STATUS_PENDING)->pluck('type')->all();
            @endphp

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                    <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Perpanjangan</p>
                    <h2 class="mt-1 text-lg font-bold tracking-tight text-slate-900">Ajukan Perpanjangan Sewa</h2>
                    <p class="mt-2 text-sm leading-relaxed text-slate-600">
                        Kontrak saat ini berakhir pada {{ $activeContract->end_date->translatedFormat('d F Y') }}. Pilih durasi perpanjangan yang diinginkan.
                    </p>

                    @if (in_array(\App\Models\TenantRequest::TYPE_EXTENSION, $pendingTypes, true))
                        <div class="mt-5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm leading-relaxed text-amber-900">
                            Permintaan perpanjangan Anda sedang menunggu tinjauan admin.
                        </div>
                    @else
                        <form method="POST" action="{{ route('tenant.requests.store') }}" class="mt-5 space-y-4">
                            @csrf
                            <input type="hidden" name="type" value="{{ \App\Models\TenantRequest::TYPE_EXTENSION }}">

                            <x-ui.field label="Durasi perpanjangan" for="duration_months">
                                <select id="duration_months" name="duration_months" required class="field">
                                    <option value="1" @selected(old('type') === 'extension' && old('duration_months') == 1)>+1 Bulan</option>
                                    <option value="3" @selected(old('type') === 'extension' && old('duration_months') == 3)>+3 Bulan</option>
                                    <option value="6" @selected(old('type') === 'extension' && old('duration_months') == 6)>+6 Bulan</option>
                                    <option value="12" @selected(old('type') === 'extension' && old('duration_months') == 12)>+1 Tahun</option>
                                </select>
                            </x-ui.field>

                            <x-ui.field label="Catatan (opsional)" for="extension_reason">
                                <textarea id="extension_reason" name="reason" rows="3" class="field" placeholder="Contoh: Masih bekerja di kota yang sama.">{{ old('type') === 'extension' ? old('reason') : '' }}</textarea>
                            </x-ui.field>

                            <x-ui.button type="submit">
                                Kirim Permintaan
                                <x-ui.icon name="arrow-right" class="h-4 w-4" />
                            </x-ui.button>
                        </form>
                    @endif
                </section>

                <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                    <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Pindah kamar</p>
                    <h2 class="mt-1 text-lg font-bold tracking-tight text-slate-900">Ajukan Pindah Kamar</h2>
                    <p class="mt-2 text-sm leading-relaxed text-slate-600">
                        Pilih kamar yang tersedia. Admin akan menghubungi Anda untuk konfirmasi ketersediaan dan proses perpindahan.
                    </p>

                    @if (in_array(\App\Models\TenantRequest::TYPE_MOVE, $pendingTypes, true))
                        <div class="mt-5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm leading-relaxed text-amber-900">
                            Permintaan pindah kamar Anda sedang menunggu tinjauan admin.
                        </div>
                    @elseif ($availableRooms->isEmpty())
                        <div class="mt-5 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm leading-relaxed text-slate-600">
                            Belum ada kamar lain yang tersedia saat ini.
                        </div>
                    @else
                        <form method="POST" action="{{ route('tenant.requests.store') }}" class="mt-5 space-y-4">
                            @csrf
                            <input type="hidden" name="type" value="{{ \App\Models\TenantRequest::TYPE_MOVE }}">

                            <x-ui.field label="Kamar tujuan" for="preferred_room_id">
                                <select id="preferred_room_id" name="preferred_room_id" required class="field">
                                    <option value="">Pilih kamar</option>
                                    @foreach ($availableRooms as $room)
                                        <option value="{{ $room->id }}" @selected(old('type') === 'move' && (int) old('preferred_room_id') === $room->id)>
                                            Kamar {{ $room->room_number }} &middot; {{ $room->property->name }} &middot; {{ rupiah($room->price_monthly) }}/bulan
                                        </option>
                                    @endforeach
                                </select>
                            </x-ui.field>

                            <x-ui.field label="Alasan pindah (opsional)" for="move_reason">
                                <textarea id="move_reason" name="reason" rows="3" class="field" placeholder="Contoh: Butuh kamar yang lebih dekat dengan akses jalan.">{{ old('type') === 'move' ? old('reason') : '' }}</textarea>
                            </x-ui.field>

                            <x-ui.button type="submit">
                                Kirim Permintaan
                                <x-ui.icon name="arrow-right" class="h-4 w-4" />
                            </x-ui.button>
                        </form>
                    @endif
                </section>
            </div>
        @endif

        <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-200 px-6 py-4">
                <h2 class="text-base font-semibold text-slate-900">Riwayat Permintaan</h2>
                <p class="mt-0.5 text-xs text-slate-500">Status perpanjangan sewa dan permintaan pindah kamar Anda.</p>
            </div>

            @if ($requests->isEmpty())
                <div class="p-8 text-center text-sm text-slate-500">Belum ada permintaan yang diajukan.</div>
            @else
                <div class="divide-y divide-slate-100">
                    @foreach ($requests as $tenantRequest)
                        <div class="flex flex-col gap-3 px-6 py-4 sm:flex-row sm:items-start sm:justify-between">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="text-sm font-semibold text-slate-900">{{ $tenantRequest->typeLabel() }}</p>
                                    <x-ui.badge :tone="$tenantRequest->statusTone()">{{ $tenantRequest->statusLabel() }}</x-ui.badge>
                                </div>
                                <p class="mt-1 text-xs text-slate-500">
                                    Diajukan {{ $tenantRequest->created_at->format('d M Y H:i') }}
                                    @if ($tenantRequest->contract)
                                        &middot; Kamar {{ $tenantRequest->contract->room?->room_number }}
                                    @endif
                                </p>

                                @if ($tenantRequest->isExtension() && $tenantRequest->requested_end_date)
                                    <p class="mt-2 text-sm text-slate-700">
                                        Perpanjangan {{ $tenantRequest->duration_months }} bulan hingga
                                        <span class="font-semibold">{{ $tenantRequest->requested_end_date->translatedFormat('d F Y') }}</span>.
                                    </p>
                                @endif

                                @if (! $tenantRequest->isExtension() && $tenantRequest->preferredRoom)
                                    <p class="mt-2 text-sm text-slate-700">
                                        Kamar tujuan: <span class="font-semibold">{{ $tenantRequest->preferredRoom->room_number }}</span>
                                        ({{ $tenantRequest->preferredRoom->property?->name }}).
                                    </p>
                                @endif

                                @if ($tenantRequest->newContract)
                                    <p class="mt-2 text-xs text-slate-600">
                                        Kontrak baru:
                                        <a href="{{ route('tenant.contracts.pdf', $tenantRequest->newContract) }}" target="_blank" class="font-semibold text-[#254EDB] underline decoration-[#254EDB]/30 underline-offset-2">
                                            #KTR-{{ str_pad((string) $tenantRequest->newContract->id, 5, '0', STR_PAD_LEFT) }} &middot; Kamar {{ $tenantRequest->newContract->room?->room_number ?? '-' }}
                                        </a>
                                    </p>
                                @endif

                                @if ($tenantRequest->reason)
                                    <p class="mt-1 text-xs leading-relaxed text-slate-500">Catatan Anda: {{ $tenantRequest->reason }}</p>
                                @endif

                                @if ($tenantRequest->admin_note)
                                    <p class="mt-2 rounded-lg border border-blue-200 bg-blue-50/70 px-3 py-2 text-xs leading-relaxed text-slate-700">
                                        <span class="font-semibold">Catatan admin:</span> {{ $tenantRequest->admin_note }}
                                    </p>
                                @endif
                            </div>

                            @if ($tenantRequest->reviewed_at)
                                <p class="shrink-0 text-xs text-slate-400 tabular-nums">
                                    Diproses {{ $tenantRequest->reviewed_at->format('d M Y') }}
                                </p>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-200 px-6 py-4">
                <h2 class="text-base font-semibold text-slate-900">Dokumen Kontrak</h2>
                <p class="mt-0.5 text-xs text-slate-500">Unduh kontrak aktif maupun riwayat kontrak Anda.</p>
            </div>

            @if ($contracts->isEmpty())
                <div class="p-8 text-center text-sm text-slate-500">Belum ada dokumen kontrak.</div>
            @else
                <div class="divide-y divide-slate-100">
                    @foreach ($contracts as $contract)
                        <div class="flex flex-wrap items-center justify-between gap-4 px-6 py-4">
                            <div>
                                <p class="text-sm font-semibold text-slate-900">
                                    Kontrak #KTR-{{ str_pad((string) $contract->id, 5, '0', STR_PAD_LEFT) }}
                                    <span class="ml-1 text-xs font-medium text-slate-500">Kamar {{ $contract->room?->room_number }}</span>
                                </p>
                                <p class="mt-1 text-xs text-slate-500">
                                    {{ $contract->start_date->format('d M Y') }} &ndash; {{ $contract->end_date->format('d M Y') }}
                                    &middot; {{ rupiah($contract->rent()) }}/bulan
                                </p>
                            </div>
                            <div class="flex items-center gap-3">
                                <x-ui.badge :tone="$contract->isActive() ? 'live' : 'quiet'">{{ Str::headline($contract->status) }}</x-ui.badge>
                                <a href="{{ route('tenant.contracts.pdf', $contract) }}" target="_blank" class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 transition-colors hover:bg-slate-50">
                                    <x-ui.icon name="download" class="h-3.5 w-3.5" />
                                    Unduh PDF
                                </a>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>
    </div>
</x-app-layout>
