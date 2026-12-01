@props(['title' => null, 'eyebrow' => null, 'flush' => false])

<section {{ $attributes->merge(['class' => 'rounded-2xl border border-slate-200 bg-white shadow-sm'.($flush ? ' overflow-hidden' : '')]) }}>
    @if ($title || $eyebrow || isset($action))
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-6 py-5">
            <div class="min-w-0">
                @if ($eyebrow)
                    <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">{{ $eyebrow }}</p>
                @endif
                @if ($title)
                    <h2 class="mt-0.5 text-lg font-semibold tracking-tight text-slate-900">{{ $title }}</h2>
                @endif
            </div>
            @if (isset($action))
                <div class="shrink-0">{{ $action }}</div>
            @endif
        </div>
    @endif

    <div class="{{ $flush ? '' : 'p-5 sm:p-6' }}">{{ $slot }}</div>
</section>
