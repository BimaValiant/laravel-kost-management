<form method="GET" action="{{ route($route) }}" class="mb-6 flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
    <div class="min-w-[200px] flex-1 space-y-1.5">
        <label for="month" class="block text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Periode</label>
        <select id="month" name="month" class="field py-2">
            @foreach (month_options(11) as $value => $label)
                <option value="{{ $value }}" @selected($value === $month)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <x-ui.button type="submit" variant="primary">
        Tampilkan
        <x-ui.icon name="arrow-right" class="h-4 w-4" />
    </x-ui.button>
</form>
