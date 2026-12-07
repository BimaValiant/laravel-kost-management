<form method="GET" action="{{ route($route) }}" class="mb-6 flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
    <div class="min-w-[200px] flex-1 space-y-1.5">
        <label for="month" class="block text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Periode</label>
        <input type="month" id="month" name="month" value="{{ $month }}" class="field py-2">
    </div>
    @isset($properties)
        <div class="min-w-[200px] space-y-1.5">
            <label for="property_id" class="block text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Properti</label>
            <select id="property_id" name="property_id" class="field py-2">
                <option value="">Semua properti</option>
                @foreach ($properties as $property)
                    <option value="{{ $property->id }}" @selected((int) ($selectedProperty ?? 0) === $property->id)>{{ $property->name }}</option>
                @endforeach
            </select>
        </div>
    @endisset
    <x-ui.button type="submit" variant="primary">
        Tampilkan
        <x-ui.icon name="arrow-right" class="h-4 w-4" />
    </x-ui.button>
</form>
