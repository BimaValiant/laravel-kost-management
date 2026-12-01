@props(['active'])

@php
$classes = ($active ?? false)
            ? 'block w-full border-l-2 border-[#254EDB] bg-blue-50 px-4 py-3 text-sm font-semibold text-[#254EDB]'
            : 'block w-full border-l-2 border-transparent px-4 py-3 text-sm font-medium text-slate-600 transition-colors hover:border-slate-200 hover:bg-slate-50 hover:text-[#254EDB]';
@endphp

<a {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
</a>
