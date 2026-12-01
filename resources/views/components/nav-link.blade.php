@props(['active'])

@php
$classes = ($active ?? false)
            ? 'inline-flex items-center border-b-2 border-[#254EDB] px-1 pt-1 text-sm font-semibold text-[#254EDB]'
            : 'inline-flex items-center border-b-2 border-transparent px-1 pt-1 text-sm font-medium text-slate-600 transition-colors hover:border-slate-200 hover:text-[#254EDB]';
@endphp

<a {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
</a>
