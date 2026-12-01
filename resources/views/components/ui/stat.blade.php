@props(['label', 'value', 'note' => null, 'tone' => 'default', 'icon' => null])

@php
    $tones = [
        'default' => 'text-slate-900',
        'accent' => 'text-accent',
        'alert' => 'text-red-600',
        'muted' => 'text-slate-600',
    ];
@endphp

<div {{ $attributes->merge(['class' => 'flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-6 shadow-sm transition-colors duration-150 hover:border-slate-300']) }}>
    <div class="flex items-start justify-between gap-4">
        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">{{ $label }}</p>
        @if ($icon)
            <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-blue-50 text-[#254EDB]">
                <x-ui.icon :name="$icon" class="h-5 w-5" />
            </span>
        @endif
    </div>
    <p class="mt-4 text-2xl font-bold tracking-tight tabular-nums sm:text-3xl {{ $tones[$tone] ?? $tones['default'] }}">{{ $value }}</p>
    @if ($note)
        <p class="mt-2 text-xs leading-relaxed text-slate-500">{{ $note }}</p>
    @endif
</div>
