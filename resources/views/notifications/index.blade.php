@php
    $toneClasses = [
        'success' => 'bg-emerald-50 text-emerald-600',
        'warning' => 'bg-amber-50 text-amber-600',
        'danger' => 'bg-red-50 text-red-600',
        'info' => 'bg-blue-50 text-[#254EDB]',
    ];
    $badgeTones = [
        'success' => 'live',
        'warning' => 'warn',
        'danger' => 'alert',
        'info' => 'live',
    ];
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="display text-4xl leading-none sm:text-5xl">Notifikasi</h1>
    </x-slot>

    <div class="max-w-4xl space-y-6">
        @include('admin.partials.messages')

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="inline-flex rounded-xl border border-slate-200 bg-white p-1 shadow-xs">
                <a href="{{ route('notifications.index') }}"
                   class="rounded-lg px-3.5 py-2 text-xs font-semibold transition-colors {{ $filter !== 'unread' ? 'bg-[#254EDB] text-white' : 'text-slate-600 hover:bg-slate-50' }}">
                    Semua
                </a>
                <a href="{{ route('notifications.index', ['filter' => 'unread']) }}"
                   class="rounded-lg px-3.5 py-2 text-xs font-semibold transition-colors {{ $filter === 'unread' ? 'bg-[#254EDB] text-white' : 'text-slate-600 hover:bg-slate-50' }}">
                    Belum dibaca ({{ $unreadCount }})
                </a>
            </div>

            @if ($unreadCount > 0)
                <form method="POST" action="{{ route('notifications.read-all') }}">
                    @csrf
                    <x-ui.button type="submit" variant="quiet" size="sm">Tandai semua dibaca</x-ui.button>
                </form>
            @endif
        </div>

        <x-ui.panel flush>
            @if ($notifications->isEmpty())
                <x-ui.empty message="{{ $filter === 'unread' ? 'Tidak ada notifikasi yang belum dibaca.' : 'Belum ada notifikasi untuk akun ini.' }}" />
            @else
                <div class="divide-y divide-line">
                    @foreach ($notifications as $notification)
                        @php
                            $data = $notification->data;
                            $isUnread = $notification->read_at === null;
                            $tone = $data['tone'] ?? 'info';
                        @endphp
                        <div class="flex flex-col gap-3 p-5 sm:flex-row sm:items-start sm:gap-4 {{ $isUnread ? 'bg-blue-50/30' : '' }}">
                            <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl {{ $toneClasses[$tone] ?? $toneClasses['info'] }}">
                                <x-ui.icon :name="$data['icon'] ?? 'bell'" class="h-5 w-5" />
                            </span>

                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h2 class="text-sm font-semibold text-slate-900">{{ $data['title'] ?? 'Notifikasi' }}</h2>
                                    @if ($isUnread)
                                        <x-ui.badge tone="accent">Baru</x-ui.badge>
                                    @else
                                        <x-ui.badge tone="{{ $badgeTones[$tone] ?? 'quiet' }}">Dibaca</x-ui.badge>
                                    @endif
                                </div>
                                <p class="mt-1.5 text-sm leading-relaxed text-slate-600">{{ $data['message'] ?? '' }}</p>
                                <p class="mt-2 text-[11px] text-slate-400">{{ $notification->created_at->format('d M Y H:i') }} &middot; {{ $notification->created_at->diffForHumans() }}</p>
                            </div>

                            <div class="flex shrink-0 items-center gap-3">
                                @if (! empty($data['url']))
                                    <a href="{{ route('notifications.open', $notification->id) }}" class="link text-xs font-semibold">Buka &rarr;</a>
                                @endif
                                @if ($isUnread)
                                    <form method="POST" action="{{ route('notifications.read', $notification->id) }}">
                                        @csrf
                                        <button type="submit" class="text-[11px] font-semibold text-slate-500 hover:text-slate-900">Tandai dibaca</button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="border-t border-line px-5 py-4">{{ $notifications->links() }}</div>
            @endif
        </x-ui.panel>
    </div>
</x-app-layout>
