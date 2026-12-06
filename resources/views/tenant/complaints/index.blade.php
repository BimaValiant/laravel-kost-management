<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-accent">Laporan</p>
                <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Lapor Kerusakan</h1>
            </div>
            <x-ui.button :href="route('tenant.complaints.create')">
                <x-ui.icon name="plus" class="h-4 w-4" />
                Kirim Laporan Baru
            </x-ui.button>
        </div>
    </x-slot>

    <div class="space-y-6">
        @include('admin.partials.messages')

        @if ($complaints->isEmpty())
            <x-ui.empty message="Belum ada laporan kerusakan. Semua kondisi kamar tercatat baik." />
        @else
            <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                @foreach ($complaints as $complaint)
                    <article class="flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                        <div>
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-xs font-medium text-slate-500">
                                        {{ $complaint->created_at->format('d M Y H:i') }} &middot; Kamar {{ $complaint->room->room_number }}
                                    </p>
                                    <h2 class="mt-1.5 text-lg font-bold tracking-tight text-slate-900">{{ $complaint->title }}</h2>
                                </div>
                                <x-ui.badge :tone="$complaint->status === 'resolved' ? 'live' : ($complaint->status === 'in_progress' ? 'warn' : 'quiet')">
                                    {{ Str::headline($complaint->status) }}
                                </x-ui.badge>
                            </div>

                            <p class="mt-3 whitespace-pre-line text-sm leading-relaxed text-slate-600">{{ $complaint->description }}</p>
                        </div>

                        <div class="mt-5 space-y-4">
                            @if ($complaint->photo_path)
                                <a href="{{ route('files.show', ['type' => 'complaints', 'filename' => basename($complaint->photo_path)]) }}" target="_blank" class="inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-medium text-slate-700 transition-colors hover:bg-slate-100">
                                    <x-ui.icon name="camera" class="h-3.5 w-3.5 text-slate-500" />
                                    Lihat foto kerusakan
                                </a>
                            @endif

                            @if ($complaint->admin_reply)
                                <div class="rounded-xl border border-blue-200 bg-blue-50/70 px-4 py-3">
                                    <p class="text-xs font-semibold uppercase tracking-wider text-accent">Tanggapan Pemilik</p>
                                    <p class="mt-1.5 whitespace-pre-line text-sm leading-relaxed text-slate-700">{{ $complaint->admin_reply }}</p>
                                </div>
                            @endif

                            @include('complaints._thread', [
                                'complaint' => $complaint,
                                'action' => route('tenant.complaints.comments.store', $complaint),
                            ])
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </div>
</x-app-layout>
