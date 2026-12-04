<x-app-layout>
    <x-slot name="header">
        <h1 class="display text-4xl leading-none sm:text-5xl">Audit Trail</h1>
    </x-slot>

    <div class="space-y-7">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <p class="max-w-2xl text-sm leading-relaxed text-muted">
                Catatan perubahan tagihan, pembayaran Midtrans, dan kontrak beserta pelakunya. Gunakan halaman ini untuk menelusuri riwayat saat terjadi sengketa data.
            </p>
        </div>

        @include('admin.partials.messages')

        <form method="GET" action="{{ route('admin.audit-logs.index') }}" class="grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm md:grid-cols-[1fr_200px_220px_auto_auto] md:items-end">
            <div class="space-y-1.5">
                <label for="search" class="block text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Cari aktivitas</label>
                <input type="text" id="search" name="search" value="{{ $search }}" placeholder="No. tagihan, nama penghuni, atau deskripsi" class="field py-2">
            </div>
            <div class="space-y-1.5">
                <label for="category" class="block text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Kategori</label>
                <select id="category" name="category" class="field py-2">
                    <option value="">Semua kategori</option>
                    @foreach ($categories as $value => $label)
                        <option value="{{ $value }}" @selected($category === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="space-y-1.5">
                <label for="actor" class="block text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Aktor</label>
                <select id="actor" name="actor" class="field py-2">
                    <option value="">Semua aktor</option>
                    <option value="system" @selected($actor === 'system')>Sistem / Midtrans</option>
                    @foreach ($users as $user)
                        <option value="{{ $user->id }}" @selected($actor === (string) $user->id)>{{ $user->name }}</option>
                    @endforeach
                </select>
            </div>
            <x-ui.button type="submit">Terapkan</x-ui.button>
            @if ($search !== '' || $category !== '' || $actor !== '')
                <a href="{{ route('admin.audit-logs.index') }}" class="link text-xs md:pb-3">Reset</a>
            @endif
        </form>

        <x-ui.panel flush>
            @if ($logs->isEmpty())
                <x-ui.empty message="Belum ada aktivitas yang cocok dengan filter." />
            @else
                <div class="hidden overflow-x-auto lg:block">
                    <table class="table-ui">
                        <thead>
                            <tr>
                                <th class="th-ui whitespace-nowrap">Waktu</th>
                                <th class="th-ui">Aktivitas</th>
                                <th class="th-ui">Aktor</th>
                                <th class="th-ui">Subjek</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($logs as $log)
                                <tr class="row-hover align-top">
                                    <td class="td-ui whitespace-nowrap text-xs tabular-nums text-muted">
                                        <p>{{ $log->created_at->format('d M Y') }}</p>
                                        <p class="mt-0.5 text-[11px] text-slate-400">{{ $log->created_at->format('H:i:s') }}</p>
                                    </td>
                                    <td class="td-ui max-w-xl">
                                        <x-ui.badge :tone="$log->tone()">{{ $log->label() }}</x-ui.badge>
                                        <p class="mt-2 text-[13px] leading-relaxed text-slate-700">{{ $log->description }}</p>
                                        @include('admin.audit-logs._changes', ['log' => $log])
                                    </td>
                                    <td class="td-ui">
                                        @if ($log->user)
                                            <p class="text-[13px] font-medium">{{ $log->user->name }}</p>
                                            <p class="mt-0.5 text-[11px] uppercase tracking-[0.12em] text-slate-400">{{ $log->user->role }}</p>
                                        @else
                                            <p class="text-[13px] font-medium">Sistem / Midtrans</p>
                                            <p class="mt-0.5 text-[11px] text-slate-400">Tanpa aktor login</p>
                                        @endif
                                    </td>
                                    <td class="td-ui whitespace-nowrap text-xs">
                                        @if ($log->auditable instanceof \App\Models\Invoice)
                                            <a href="{{ route('admin.invoices.history', $log->auditable) }}" class="link">{{ $log->subjectLabel() }}</a>
                                        @elseif ($log->auditable instanceof \App\Models\Contract)
                                            <a href="{{ route('admin.contracts.edit', $log->auditable) }}" class="link">{{ $log->subjectLabel() }}</a>
                                        @else
                                            <span class="text-slate-500">{{ $log->subjectLabel() }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="divide-y divide-line lg:hidden">
                    @foreach ($logs as $log)
                        <div class="space-y-3 p-5">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-[11px] font-semibold uppercase tracking-[0.18em] text-slate-400">{{ $log->created_at->format('d M Y H:i') }}</p>
                                    <div class="mt-1.5">
                                        <x-ui.badge :tone="$log->tone()">{{ $log->label() }}</x-ui.badge>
                                    </div>
                                </div>
                                @if ($log->auditable instanceof \App\Models\Invoice)
                                    <a href="{{ route('admin.invoices.history', $log->auditable) }}" class="link shrink-0 text-[11px] font-semibold">{{ $log->subjectLabel() }}</a>
                                @elseif ($log->auditable instanceof \App\Models\Contract)
                                    <a href="{{ route('admin.contracts.edit', $log->auditable) }}" class="link shrink-0 text-[11px] font-semibold">{{ $log->subjectLabel() }}</a>
                                @else
                                    <span class="shrink-0 text-[11px] font-semibold text-slate-400">{{ $log->subjectLabel() }}</span>
                                @endif
                            </div>
                            <p class="text-xs leading-relaxed text-slate-700">{{ $log->description }}</p>
                            <p class="text-[11px] text-muted">
                                Aktor: <span class="font-medium text-slate-700">{{ $log->user?->name ?? 'Sistem / Midtrans' }}</span>
                                @if ($log->user)
                                    &middot; {{ ucfirst($log->user->role) }}
                                @endif
                            </p>
                            @include('admin.audit-logs._changes', ['log' => $log])
                        </div>
                    @endforeach
                </div>

                <div class="border-t border-line px-5 py-4">{{ $logs->links() }}</div>
            @endif
        </x-ui.panel>
    </div>
</x-app-layout>
