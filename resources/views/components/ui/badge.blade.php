@props(['tone' => 'quiet'])

@php
    $tones = [
        'live' => 'border-blue-200 bg-blue-50 text-accent',
        'accent' => 'border-accent bg-accent text-white',
        'quiet' => 'border-slate-200 bg-slate-50 text-slate-600',
        'dark' => 'border-accent bg-accent text-white',
        'warn' => 'border-amber-200 bg-amber-50 text-amber-800',
        'alert' => 'border-red-200 bg-red-50 text-red-700',
    ];
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-1 text-xs font-medium leading-none '.($tones[$tone] ?? $tones['quiet'])]) }}>
    @if (in_array($tone, ['live', 'accent', 'dark'], true))
        <span class="h-1.5 w-1.5 rounded-full {{ in_array($tone, ['accent', 'dark'], true) ? 'bg-white' : 'bg-accent' }}"></span>
    @endif
    {{ $slot }}
</span>
