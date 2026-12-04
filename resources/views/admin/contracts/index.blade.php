<x-app-layout>
    <x-slot name="header">
        <h1 class="display text-4xl leading-none sm:text-5xl">Kontrak</h1>
    </x-slot>

    <div class="space-y-7"
        x-data="{
            extendOpen: false,
            endOpen: false,
            contractId: null,
            tenantName: '',
            endDate: '',
            roomNumber: '',
            extendUrl: '',
            endUrl: '',
            extendTemplate: @js(route('admin.contracts.extend', '__ID__')),
            endTemplate: @js(route('admin.contracts.end', '__ID__')),
            openExtend(id, name, endDate) {
                this.contractId = id;
                this.tenantName = name;
                this.endDate = endDate;
                this.extendUrl = this.extendTemplate.replace('__ID__', id);
                this.extendOpen = true;
            },
            openEnd(id, name, room) {
                this.contractId = id;
                this.tenantName = name;
                this.roomNumber = room;
                this.endUrl = this.endTemplate.replace('__ID__', id);
                this.endOpen = true;
            },
            closeModals() {
                this.extendOpen = false;
                this.endOpen = false;
            }
        }"
        @keydown.escape.window="closeModals()">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <p class="max-w-lg text-sm leading-relaxed text-muted">Data sewa, periode hunian, dan dokumen penghuni.</p>
            <x-ui.button :href="route('admin.contracts.create')">
                <x-ui.icon name="plus" /> Penghuni &amp; kontrak baru
            </x-ui.button>
        </div>

        @include('admin.partials.messages')

        <form method="GET" action="{{ route('admin.contracts.index') }}" class="grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm md:grid-cols-[1fr_180px_220px_auto_auto] md:items-end">
            <div class="space-y-1.5">
                <label for="search" class="block text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Cari</label>
                <input type="text" id="search" name="search" value="{{ $search }}" placeholder="Penghuni, kamar, properti" class="field py-2">
            </div>
            <div class="space-y-1.5">
                <label for="status" class="block text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Status</label>
                <select id="status" name="status" class="field py-2">
                    <option value="">Semua status</option>
                    @foreach ($statuses as $opt)
                        <option value="{{ $opt }}" @selected($status === $opt)>{{ Str::headline($opt) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="space-y-1.5">
                <label for="property_id" class="block text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Properti</label>
                <select id="property_id" name="property_id" class="field py-2">
                    <option value="">Semua properti</option>
                    @foreach ($properties as $property)
                        <option value="{{ $property->id }}" @selected((int) $propertyId === $property->id)>{{ $property->name }}</option>
                    @endforeach
                </select>
            </div>
            <x-ui.button type="submit">Terapkan</x-ui.button>
            @if ($search !== '' || $status !== '' || $propertyId)
                <a href="{{ route('admin.contracts.index') }}" class="link text-xs md:pb-3">Reset</a>
            @endif
        </form>

        <x-ui.panel flush>
            @if ($contracts->isEmpty())
                <x-ui.empty message="Tidak ada kontrak yang cocok dengan filter." />
            @else
                <div class="hidden overflow-x-auto lg:block">
                    <table class="table-ui">
                        <thead>
                            <tr>
                                <th class="th-ui">Penghuni</th>
                                <th class="th-ui">Kamar</th>
                                <th class="th-ui">Periode</th>
                                <th class="th-ui text-right">Sewa / bulan</th>
                                <th class="th-ui">Jatuh tempo</th>
                                <th class="th-ui">Status</th>
                                <th class="th-ui text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($contracts as $contract)
                                <tr class="row-hover" id="contract-{{ $contract->id }}">
                                    <td class="td-ui">
                                        <p class="text-[13px] font-semibold">{{ $contract->user->name }}</p>
                                        <p class="mt-0.5 text-[11px] text-muted">{{ $contract->user->email }}</p>
                                    </td>
                                    <td class="td-ui text-xs">{{ $contract->room->room_number }} &middot; {{ $contract->room->property->name }}</td>
                                    <td class="td-ui whitespace-nowrap text-xs tabular-nums">{{ $contract->start_date->format('d M Y') }} &ndash; {{ $contract->end_date->format('d M Y') }}</td>
                                    <td class="td-ui whitespace-nowrap text-right text-[13px] font-semibold tabular-nums">{{ rupiah($contract->rent_amount) }}</td>
                                    <td class="td-ui whitespace-nowrap text-xs text-muted">Tanggal {{ $contract->due_day }}</td>
                                    <td class="td-ui">
                                        <x-ui.badge :tone="$contract->isActive() ? 'live' : 'quiet'">{{ Str::headline($contract->status) }}</x-ui.badge>
                                    </td>
                                    <td class="td-ui text-right">
                                        <div class="flex items-center justify-end gap-3 text-[11px] font-semibold">
                                            <a href="{{ route('admin.contracts.edit', $contract) }}" class="link">Edit</a>
                                            @if ($contract->ktp_photo_path)
                                                <a href="{{ route('files.show', ['type' => 'ktp', 'filename' => basename($contract->ktp_photo_path)]) }}" target="_blank" class="link">KTP</a>
                                            @endif
                                            @if ($contract->isActive())
                                                <button type="button"
                                                    @click="openExtend({{ $contract->id }}, @js($contract->user->name), @js($contract->end_date->format('d M Y')))"
                                                    class="text-[#254EDB] underline decoration-[#254EDB]/30 underline-offset-4 transition-colors hover:text-[#1E40AF] hover:decoration-[#254EDB]">
                                                    Perpanjang
                                                </button>
                                                <button type="button"
                                                    @click="openEnd({{ $contract->id }}, @js($contract->user->name), @js($contract->room->room_number))"
                                                    class="text-alert underline decoration-alert/30 underline-offset-4 transition-colors hover:decoration-alert">
                                                    Akhiri Sewa
                                                </button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="divide-y divide-line lg:hidden">
                    @foreach ($contracts as $contract)
                        <div class="space-y-4 p-5">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="text-sm font-semibold">{{ $contract->user->name }}</p>
                                    <p class="mt-1 text-[11px] text-muted">{{ $contract->room->room_number }} &middot; {{ $contract->room->property->name }}</p>
                                </div>
                                <x-ui.badge :tone="$contract->isActive() ? 'live' : 'quiet'">{{ Str::headline($contract->status) }}</x-ui.badge>
                            </div>
                            <dl class="grid grid-cols-2 gap-3 text-[11px]">
                                <div><dt class="eyebrow">Mulai</dt><dd class="mt-1.5 tabular-nums">{{ $contract->start_date->format('d M Y') }}</dd></div>
                                <div><dt class="eyebrow">Selesai</dt><dd class="mt-1.5 tabular-nums">{{ $contract->end_date->format('d M Y') }}</dd></div>
                                <div><dt class="eyebrow">Sewa / bulan</dt><dd class="mt-1.5 font-semibold tabular-nums">{{ rupiah($contract->rent_amount) }}</dd></div>
                            </dl>
                            <div class="flex flex-wrap gap-4 pt-1 text-[11px] font-semibold">
                                <a href="{{ route('admin.contracts.edit', $contract) }}" class="link">Edit</a>
                                @if ($contract->ktp_photo_path)
                                    <a href="{{ route('files.show', ['type' => 'ktp', 'filename' => basename($contract->ktp_photo_path)]) }}" target="_blank" class="link">Lihat KTP</a>
                                @endif
                                @if ($contract->isActive())
                                    <button type="button"
                                        @click="openExtend({{ $contract->id }}, @js($contract->user->name), @js($contract->end_date->format('d M Y')))"
                                        class="text-[#254EDB]">
                                        Perpanjang Sewa
                                    </button>
                                    <button type="button"
                                        @click="openEnd({{ $contract->id }}, @js($contract->user->name), @js($contract->room->room_number))"
                                        class="text-alert">
                                        Akhiri Sewa
                                    </button>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="border-t border-line px-5 py-4">{{ $contracts->links() }}</div>
            @endif
        </x-ui.panel>

        {{-- Modal Perpanjang Sewa --}}
        <div x-show="extendOpen" x-cloak class="fixed inset-0 z-50 overflow-y-auto px-4 py-6 sm:px-0" aria-labelledby="extend-modal-title" role="dialog" aria-modal="true">
            <div x-show="extendOpen" x-transition:enter="ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" x-transition:leave="ease-in duration-150" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0" class="fixed inset-0 bg-slate-900/40 backdrop-blur-[1px]" @click="closeModals()"></div>
            <div x-show="extendOpen" x-transition:enter="ease-out duration-200" x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95" x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100" x-transition:leave="ease-in duration-150" x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100" x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95" class="relative mx-auto w-full max-w-lg overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl">
                <form :action="extendUrl" method="POST">
                    @csrf
                    @method('PATCH')
                    <div class="border-b border-slate-200 px-6 py-5">
                        <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-[#254EDB]">Siklus Kontrak</p>
                        <h2 id="extend-modal-title" class="mt-1 text-lg font-semibold tracking-tight text-slate-900">Perpanjang Sewa</h2>
                        <p class="mt-2 text-sm leading-relaxed text-slate-600">
                            Perpanjang masa sewa <span class="font-semibold text-slate-900" x-text="tenantName"></span>.
                            Selesai saat ini: <span class="font-semibold text-slate-900" x-text="endDate"></span>.
                        </p>
                    </div>
                    <div class="space-y-4 px-6 py-5">
                        <label for="extend-duration" class="block text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Durasi perpanjangan</label>
                        <select id="extend-duration" name="duration" required class="field">
                            <option value="1_month">+1 Bulan</option>
                            <option value="3_months">+3 Bulan</option>
                            <option value="6_months">+6 Bulan</option>
                            <option value="1_year">+1 Tahun</option>
                        </select>
                        <p class="text-xs leading-relaxed text-slate-500">Tanggal selesai kontrak akan diperbarui otomatis. Data penghuni dan kamar tidak berubah.</p>
                    </div>
                    <div class="flex flex-wrap items-center justify-end gap-3 border-t border-slate-200 bg-slate-50/60 px-6 py-4">
                        <button type="button" @click="closeModals()" class="btn-quiet">Batal</button>
                        <button type="submit" class="inline-flex shrink-0 items-center justify-center gap-2 rounded-lg border border-[#254EDB] bg-[#254EDB] px-4 py-2.5 text-sm font-semibold text-white shadow-xs transition-colors duration-150 hover:border-[#1E40AF] hover:bg-[#1E40AF] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#254EDB] focus-visible:ring-offset-2">
                            Simpan Perpanjangan
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Modal Akhiri Sewa --}}
        <div x-show="endOpen" x-cloak class="fixed inset-0 z-50 overflow-y-auto px-4 py-6 sm:px-0" aria-labelledby="end-modal-title" role="dialog" aria-modal="true">
            <div x-show="endOpen" x-transition:enter="ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" x-transition:leave="ease-in duration-150" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0" class="fixed inset-0 bg-slate-900/40 backdrop-blur-[1px]" @click="closeModals()"></div>
            <div x-show="endOpen" x-transition:enter="ease-out duration-200" x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95" x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100" x-transition:leave="ease-in duration-150" x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100" x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95" class="relative mx-auto w-full max-w-lg overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl">
                <form :action="endUrl" method="POST">
                    @csrf
                    @method('PATCH')
                    <div class="border-b border-slate-200 px-6 py-5">
                        <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-[#254EDB]">Siklus Kontrak</p>
                        <h2 id="end-modal-title" class="mt-1 text-lg font-semibold tracking-tight text-slate-900">Akhiri Sewa / Checkout</h2>
                        <p class="mt-2 text-sm leading-relaxed text-slate-600">
                            Konfirmasi checkout untuk <span class="font-semibold text-slate-900" x-text="tenantName"></span>
                            (Kamar <span class="font-semibold text-slate-900" x-text="roomNumber"></span>).
                        </p>
                    </div>
                    <div class="px-6 py-5">
                        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3.5 text-sm leading-relaxed text-amber-900">
                            Kontrak akan berstatus <span class="font-semibold">ended</span>, tanggal selesai dicatat hari ini, dan kamar akan kembali <span class="font-semibold">available</span> di halaman publik.
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center justify-end gap-3 border-t border-slate-200 bg-slate-50/60 px-6 py-4">
                        <button type="button" @click="closeModals()" class="btn-quiet">Batal</button>
                        <button type="submit" class="inline-flex shrink-0 items-center justify-center gap-2 rounded-lg border border-red-600 bg-red-600 px-4 py-2.5 text-sm font-semibold text-white shadow-xs transition-colors duration-150 hover:border-red-700 hover:bg-red-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-600 focus-visible:ring-offset-2">
                            Konfirmasi Akhiri Sewa
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
