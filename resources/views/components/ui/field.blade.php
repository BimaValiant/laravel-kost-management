@props(['label' => null, 'for' => null, 'hint' => null])

<div {{ $attributes->merge(['class' => 'space-y-1.5']) }}>
    @if ($label)
        <label @if ($for) for="{{ $for }}" @endif class="block text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">
            {{ $label }}
        </label>
    @endif

    {{ $slot }}

    @if ($hint)
        <p class="text-xs leading-relaxed text-slate-500">{{ $hint }}</p>
    @endif
</div>
