@props(['href' => null, 'compact' => false])

@php
    $target = $href ?? route('home');
@endphp

<a href="{{ $target }}" {{ $attributes->merge(['class' => 'group inline-flex items-center gap-2.5']) }} aria-label="Beranda">
    <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-[#254EDB] text-white shadow-sm shadow-[#254EDB]/30 transition-colors duration-150 group-hover:bg-[#1E40AF]">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="h-5 w-5" aria-hidden="true">
            <path d="M3 10.5 12 3l9 7.5" />
            <path d="M5.5 9.5V20a1 1 0 0 0 1 1h11a1 1 0 0 0 1-1V9.5" />
            <path d="M10 21v-5.5a1 1 0 0 1 1-1h2a1 1 0 0 1 1 1V21" />
        </svg>
    </span>
    @unless ($compact)
        <span class="flex flex-col leading-none">
            <span class="text-sm font-bold tracking-tight text-[#0F172A]">{{ config('app.name', 'Kos/Kontrakan') }}</span>
            <span class="mt-1 text-[10px] font-semibold uppercase tracking-[0.18em] text-slate-400">Hunian Modern</span>
        </span>
    @endunless
</a>
