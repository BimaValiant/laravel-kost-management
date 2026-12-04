@auth
    @php
        $notificationUser = auth()->user();
        $unreadCount = $notificationUser->unreadNotifications()->count();
        $recentNotifications = $notificationUser->notifications()->latest()->limit(8)->get();

        $toneClasses = [
            'success' => 'bg-emerald-50 text-emerald-600',
            'warning' => 'bg-amber-50 text-amber-600',
            'danger' => 'bg-red-50 text-red-600',
            'info' => 'bg-blue-50 text-[#254EDB]',
        ];
    @endphp

    <div x-data="{ open: false }" class="relative" @keydown.escape.window="open = false">
        <button type="button" @click="open = !open"
                class="relative grid h-9 w-9 place-items-center rounded-lg border border-slate-200 text-slate-500 transition-colors hover:bg-slate-50 hover:text-slate-900"
                aria-label="Notifikasi" :aria-expanded="open">
            <x-ui.icon name="bell" class="h-[18px] w-[18px]" />
            @if ($unreadCount > 0)
                <span class="absolute -right-1 -top-1 grid h-4 min-w-4 place-items-center rounded-full bg-[#254EDB] px-1 text-[10px] font-bold leading-none text-white">
                    {{ $unreadCount > 9 ? '9+' : $unreadCount }}
                </span>
            @endif
        </button>

        <div x-cloak x-show="open" x-transition.origin.top.right @click.outside="open = false"
             class="absolute right-0 z-50 mt-2 w-[22rem] max-w-[calc(100vw-2rem)] overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl">
            <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-4 py-3">
                <div>
                    <p class="text-sm font-semibold text-slate-900">Notifikasi</p>
                    <p class="mt-0.5 text-[11px] text-slate-500">{{ $unreadCount }} belum dibaca</p>
                </div>
                @if ($unreadCount > 0)
                    <form method="POST" action="{{ route('notifications.read-all') }}">
                        @csrf
                        <button type="submit" class="text-[11px] font-semibold text-[#254EDB] hover:text-[#1E40AF]">Tandai semua</button>
                    </form>
                @endif
            </div>

            <div class="max-h-[24rem] overflow-y-auto">
                @forelse ($recentNotifications as $notification)
                    @php
                        $data = $notification->data;
                        $isUnread = $notification->read_at === null;
                        $tone = $data['tone'] ?? 'info';
                    @endphp
                    <a href="{{ route('notifications.open', $notification->id) }}"
                       class="flex gap-3 border-b border-slate-100 px-4 py-3 transition-colors last:border-b-0 hover:bg-slate-50 {{ $isUnread ? 'bg-blue-50/40' : '' }}">
                        <span class="mt-0.5 grid h-8 w-8 shrink-0 place-items-center rounded-lg {{ $toneClasses[$tone] ?? $toneClasses['info'] }}">
                            <x-ui.icon :name="$data['icon'] ?? 'bell'" class="h-4 w-4" />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="flex items-start justify-between gap-2">
                                <span class="text-[13px] font-semibold leading-snug text-slate-900">{{ $data['title'] ?? 'Notifikasi' }}</span>
                                @if ($isUnread)
                                    <span class="mt-1 h-1.5 w-1.5 shrink-0 rounded-full bg-[#254EDB]"></span>
                                @endif
                            </span>
                            <span class="mt-0.5 block text-xs leading-relaxed text-slate-600">{{ \Illuminate\Support\Str::limit($data['message'] ?? '', 90) }}</span>
                            <span class="mt-1 block text-[11px] text-slate-400">{{ $notification->created_at->diffForHumans() }}</span>
                        </span>
                    </a>
                @empty
                    <div class="px-4 py-10 text-center">
                        <span class="mx-auto grid h-10 w-10 place-items-center rounded-xl bg-blue-50 text-[#254EDB]">
                            <x-ui.icon name="bell" class="h-5 w-5" />
                        </span>
                        <p class="mt-3 text-xs text-slate-500">Belum ada notifikasi.</p>
                    </div>
                @endforelse
            </div>

            <a href="{{ route('notifications.index') }}"
               class="block border-t border-slate-200 bg-slate-50/70 px-4 py-3 text-center text-xs font-semibold text-[#254EDB] transition-colors hover:bg-slate-50">
                Lihat semua notifikasi
            </a>
        </div>
    </div>
@endauth
