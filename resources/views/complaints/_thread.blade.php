@php
    $threadAction = $action ?? null;
    $emptyText = $emptyText ?? 'Belum ada komentar. Mulai diskusi dengan pengelola.';
@endphp

<div class="rounded-xl border border-slate-200 bg-slate-50/60 p-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Diskusi</p>
        <span class="text-[11px] text-slate-400">{{ $complaint->comments->count() }} komentar</span>
    </div>

    <div class="mt-3 space-y-3">
        @forelse ($complaint->comments as $comment)
            @php
                $isAdminComment = $comment->user?->isAdmin() ?? false;
                $initials = collect(preg_split('/\s+/', trim((string) $comment->user?->name)))
                    ->filter()
                    ->map(fn ($word) => mb_substr($word, 0, 1))
                    ->take(2)
                    ->implode('');
            @endphp
            <div class="flex items-start gap-2.5">
                <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full {{ $isAdminComment ? 'bg-blue-100 text-[#254EDB]' : 'bg-white text-slate-600 ring-1 ring-slate-200' }} text-[11px] font-bold">
                    {{ $initials ?: '?' }}
                </span>
                <div class="min-w-0 flex-1 rounded-xl border border-slate-200 bg-white px-3.5 py-2.5">
                    <div class="flex flex-wrap items-center gap-2">
                        <p class="text-xs font-semibold text-slate-900">{{ $comment->user?->name ?? 'Pengguna' }}</p>
                        <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $isAdminComment ? 'bg-blue-50 text-[#254EDB]' : 'bg-slate-100 text-slate-500' }}">
                            {{ $isAdminComment ? 'Pengelola' : 'Penghuni' }}
                        </span>
                        <span class="text-[10px] text-slate-400">{{ $comment->created_at->format('d M Y H:i') }}</span>
                    </div>
                    <p class="mt-1.5 whitespace-pre-line text-sm leading-relaxed text-slate-700">{{ $comment->body }}</p>
                </div>
            </div>
        @empty
            <p class="text-xs text-slate-500">{{ $emptyText }}</p>
        @endforelse
    </div>

    @if ($threadAction)
        <form method="POST" action="{{ $threadAction }}" class="mt-4 flex flex-col gap-2 sm:flex-row sm:items-end">
            @csrf
            <x-ui.field label="Tulis komentar" for="body-{{ $complaint->id }}" class="min-w-0 flex-1">
                <textarea id="body-{{ $complaint->id }}" name="body" rows="2" required maxlength="2000"
                          class="field" placeholder="Tambahkan informasi atau pertanyaan..."></textarea>
            </x-ui.field>
            <x-ui.button type="submit" size="sm">
                Kirim
                <x-ui.icon name="arrow-right" class="h-4 w-4" />
            </x-ui.button>
        </form>
    @endif
</div>
