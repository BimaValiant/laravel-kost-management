@props([
    'variant' => 'primary',
    'href' => null,
    'size' => 'md',
    'type' => 'button',
])

@php
    $base = 'inline-flex shrink-0 items-center justify-center gap-2 rounded-lg border font-semibold transition-colors duration-150 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-2 focus-visible:ring-offset-white disabled:cursor-not-allowed disabled:opacity-45';
    $sizes = [
        'sm' => 'px-3.5 py-2 text-xs',
        'md' => 'px-4 py-2.5 text-sm',
        'lg' => 'px-5 py-3 text-sm',
    ];
    $tones = [
        'primary' => 'border-accent bg-accent text-white shadow-xs hover:border-accent-hover hover:bg-accent-hover',
        'dark' => 'border-slate-900 bg-slate-900 text-white shadow-xs hover:border-slate-800 hover:bg-slate-800',
        'quiet' => 'border-slate-200 bg-white text-slate-700 shadow-xs hover:border-slate-300 hover:bg-slate-50 hover:text-slate-900',
        'danger' => 'border-red-200 bg-white text-red-600 hover:border-red-600 hover:bg-red-600 hover:text-white',
    ];
    $classes = $base.' '.($sizes[$size] ?? $sizes['md']).' '.($tones[$variant] ?? $tones['primary']);
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</button>
@endif
