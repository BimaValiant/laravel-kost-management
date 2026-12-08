<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-accent">Portal Penghuni</p>
                <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Permintaan Penghuni</h1>
            </div>
            <p class="max-w-md text-sm leading-relaxed text-slate-500">
                Tinjau pengajuan perpanjangan sewa dan perpindahan kamar dari penghuni.
            </p>
        </div>
    </x-slot>

    <div class="space-y-6">
        @include('admin.partials.messages')

        <form method="GET" action="{{ route('admin.requests.index') }}" class="grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm md:grid-cols-[1fr_180px_180px_auto_auto] md:items-end">
            <div class="space-y-1.5">
                <label for="search" class="block text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Cari</label>
                <input type="text" id="search" name="search" value="{{ $search }}" placeholder="Penghuni, kamar, properti" class="field py-2">
            </div>
            <div class="space-y-1.5">
                <label for="status" class="block text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Status</label>
                <select id="status" name="status" class="field py-2">
                    <option value="">Semua status</option>
                    @foreach (\App\Models\TenantRequest::STATUSES as $option)
                        <option value="{{ $option }}" @selected($status === $option)>{{ Str::headline($option) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="space-y-1.5">
                <label for="type" class="block text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Jenis</label>
                <select id="type" name="type" class="field py-2">
                    <option value="">Semua jenis</option>
                    @foreach (\App\Models\TenantRequest::TYPES as $option)
                        <option value="{{ $option }}" @selected($type === $option)>{{ Str::headline($option) }}</option>
                    @endforeach
                </select>
            </div>
            <x-ui.button type="submit">Terapkan</x-ui.button>
            @if ($search !== '' || $status !== '' || $type !== '')
                <a href="{{ route('admin.requests.index') }}" class="link text-xs md:pb-3">Reset</a>
            @endif
        </form>

        @if ($requests->isEmpty())
            <x-ui.empty message="Belum ada permintaan penghuni yang cocok dengan filter." />
        @else
            <div class="space-y-4">
                @foreach ($requests as $tenantRequest)
                    <article class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                        <div class="flex flex-col justify-between gap-4 lg:flex-row lg:items-start">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <x-ui.badge :tone="$tenantRequest->statusTone()">{{ $tenantRequest->statusLabel() }}</x-ui.badge>
                                    <x-ui.badge tone="quiet">{{ $tenantRequest->typeLabel() }}</x-ui.badge>
                                    <span class="text-xs text-slate-400 tabular-nums">{{ $tenantRequest->created_at->format('d M Y H:i') }}</span>
                                </div>

                                <div class="mt-3 grid gap-3 text-sm sm:grid-cols-2">
                                    <div>
                                        <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Penghuni</p>
                                        <p class="mt-1 font-semibold text-slate-900">{{ $tenantRequest->user->name }}</p>
                                        <p class="text-xs text-slate-500">{{ $tenantRequest->user->email }}</p>
                                        <p class="text-xs text-slate-500">{{ $tenantRequest->user->phone ?: 'Nomor HP belum diisi' }}</p>
                                    </div>
                                    <div>
                                        <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Kamar saat ini</p>
                                        <p class="mt-1 font-semibold text-slate-900">
                                            {{ $tenantRequest->contract?->room?->room_number ?? '-' }}
                                        </p>
                                        <p class="text-xs text-slate-500">
                                            {{ $tenantRequest->contract?->room?->property?->name ?? '-' }}
                                            &middot; kontrak berakhir {{ $tenantRequest->contract?->end_date?->format('d M Y') ?? '-' }}
                                        </p>
                                    </div>
                                </div>

                                <div class="mt-4 rounded-xl bg-slate-50 p-4 text-sm">
                                    @if ($tenantRequest->isExtension())
                                        <p class="text-slate-700">
                                            Mengajukan perpanjangan <span class="font-semibold">{{ $tenantRequest->duration_months }} bulan</span>
                                            hingga <span class="font-semibold">{{ $tenantRequest->requested_end_date?->translatedFormat('d F Y') ?? '-' }}</span>.
                                        </p>
                                    @else
                                        <p class="text-slate-700">
                                            Mengajukan pindah ke kamar
                                            <span class="font-semibold">{{ $tenantRequest->preferredRoom?->room_number ?? '-' }}</span>
                                            ({{ $tenantRequest->preferredRoom?->property?->name ?? '-' }},
                                            {{ $tenantRequest->preferredRoom ? rupiah($tenantRequest->preferredRoom->price_monthly) . '/bulan' : '-' }}).
                                        </p>
                                    @endif
                                    @if ($tenantRequest->newContract)
                                        <p class="mt-2 rounded-lg border border-emerald-200 bg-emerald-50/70 px-3 py-2 text-xs leading-relaxed text-emerald-900">
                                            <span class="font-semibold">Kontrak baru:</span>
                                            <a href="{{ route('admin.contracts.edit', $tenantRequest->newContract) }}" class="font-semibold underline decoration-emerald-400 underline-offset-2">
                                                #{{ $tenantRequest->newContract->id }} &middot; Kamar {{ $tenantRequest->newContract->room?->room_number ?? '-' }}
                                            </a>
                                            ({{ $tenantRequest->newContract->room?->property?->name ?? '-' }})
                                        </p>
                                    @endif
                                    @if ($tenantRequest->reason)
                                        <p class="mt-1.5 text-xs leading-relaxed text-slate-600">Alasan: {{ $tenantRequest->reason }}</p>
                                    @endif
                                </div>

                                @if ($tenantRequest->admin_note)
                                    <p class="mt-3 rounded-lg border border-blue-200 bg-blue-50/70 px-3 py-2 text-xs leading-relaxed text-slate-700">
                                        <span class="font-semibold">Catatan admin:</span> {{ $tenantRequest->admin_note }}
                                    </p>
                                @endif
                            </div>

                            <div class="w-full shrink-0 lg:w-80">
                                @if ($tenantRequest->isPending())
                                    <form method="POST" action="{{ route('admin.requests.update', $tenantRequest) }}" class="space-y-3 rounded-xl border border-slate-200 p-4">
                                        @csrf
                                        @method('PATCH')
                                        <x-ui.field label="Keputusan" for="status-{{ $tenantRequest->id }}">
                                            <select id="status-{{ $tenantRequest->id }}" name="status" required class="field">
                                                <option value="approved">Setujui</option>
                                                <option value="rejected">Tolak</option>
                                            </select>
                                        </x-ui.field>
                                        <x-ui.field label="Catatan untuk penghuni" for="note-{{ $tenantRequest->id }}">
                                            <textarea id="note-{{ $tenantRequest->id }}" name="admin_note" rows="3" class="field" placeholder="Opsional"></textarea>
                                        </x-ui.field>
                                        <x-ui.button type="submit" size="sm" class="w-full">Simpan Keputusan</x-ui.button>
                                    </form>
                                @else
                                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 text-xs leading-relaxed text-slate-600">
                                        Diproses {{ $tenantRequest->reviewed_at?->format('d M Y H:i') ?? '-' }}
                                        @if ($tenantRequest->reviewer)
                                            oleh {{ $tenantRequest->reviewer->name }}
                                        @endif
                                    </div>
                                @endif
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>

            @if ($requests instanceof \Illuminate\Contracts\Pagination\Paginator)
                <div>{{ $requests->links() }}</div>
            @endif
        @endif
    </div>
</x-app-layout>
