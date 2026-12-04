<x-app-layout>
    <x-slot name="header">
        <h1 class="display text-4xl leading-none sm:text-5xl">Komplain</h1>
    </x-slot>

    <div class="space-y-7">
        @include('admin.partials.messages')

        <form method="GET" action="{{ route('admin.complaints.index') }}" class="flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="min-w-[220px] flex-1 space-y-1.5">
                <label for="search" class="block text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Cari komplain</label>
                <input type="text" id="search" name="search" value="{{ $search }}" placeholder="Judul, isi, penghuni, kamar, properti" class="field py-2">
            </div>
            <div class="min-w-[180px] space-y-1.5">
                <label for="status" class="block text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Status</label>
                <select id="status" name="status" class="field py-2">
                    <option value="">Semua status</option>
                    @foreach (\App\Models\Complaint::STATUSES as $option)
                        <option value="{{ $option }}" @selected($status === $option)>{{ Str::headline($option) }}</option>
                    @endforeach
                </select>
            </div>
            <x-ui.button type="submit">Terapkan</x-ui.button>
            @if ($search !== '' || $status !== '')
                <a href="{{ route('admin.complaints.index') }}" class="link text-xs">Reset</a>
            @endif
        </form>

        <x-ui.panel flush>
            @if ($complaints->isEmpty())
                <x-ui.empty message="Belum ada komplain yang masuk." />
            @else
                <div class="hidden overflow-x-auto md:block">
                    <table class="table-ui">
                        <thead>
                            <tr>
                                <th class="th-ui">Judul</th>
                                <th class="th-ui">Penghuni / kamar</th>
                                <th class="th-ui">Tanggal</th>
                                <th class="th-ui">Status</th>
                                <th class="th-ui text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($complaints as $complaint)
                                <tr class="row-hover">
                                    <td class="td-ui max-w-sm">
                                        <p class="text-[13px] font-medium">{{ $complaint->title }}</p>
                                        <p class="mt-1 line-clamp-1 text-[11px] text-muted">{{ $complaint->description }}</p>
                                    </td>
                                    <td class="td-ui">
                                        <p class="text-xs">{{ $complaint->user->name }}</p>
                                        <p class="mt-0.5 text-[11px] text-muted">Kamar {{ $complaint->room->room_number }} &middot; {{ $complaint->room->property->name }}</p>
                                    </td>
                                    <td class="td-ui whitespace-nowrap text-xs tabular-nums text-muted">{{ $complaint->created_at->format('d M Y H:i') }}</td>
                                    <td class="td-ui">
                                        <x-ui.badge :tone="$complaint->status === 'resolved' ? 'live' : ($complaint->status === 'in_progress' ? 'warn' : 'quiet')">
                                            {{ Str::headline($complaint->status) }}
                                        </x-ui.badge>
                                    </td>
                                    <td class="td-ui text-right">
                                        <a href="{{ route('admin.complaints.edit', $complaint) }}" class="link text-[11px] font-semibold">Proses &rarr;</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="divide-y divide-line md:hidden">
                    @foreach ($complaints as $complaint)
                        <div class="space-y-3 p-5">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="text-[11px] font-semibold uppercase tracking-[0.18em] text-slate-400">{{ $complaint->created_at->format('d M Y H:i') }}</p>
                                    <h3 class="display mt-1.5 text-xl">{{ $complaint->title }}</h3>
                                    <p class="mt-1 text-[11px] text-muted">{{ $complaint->user->name }} · Kamar {{ $complaint->room->room_number }}</p>
                                </div>
                                <x-ui.badge :tone="$complaint->status === 'resolved' ? 'live' : ($complaint->status === 'in_progress' ? 'warn' : 'quiet')">
                                    {{ Str::headline($complaint->status) }}
                                </x-ui.badge>
                            </div>
                            <p class="line-clamp-2 text-xs leading-relaxed text-muted">{{ $complaint->description }}</p>
                            <a href="{{ route('admin.complaints.edit', $complaint) }}" class="link text-[11px] font-semibold">Proses laporan &rarr;</a>
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($complaints instanceof \Illuminate\Contracts\Pagination\Paginator)
                <div class="border-t border-line px-5 py-4">{{ $complaints->links() }}</div>
            @endif
        </x-ui.panel>
    </div>
</x-app-layout>
