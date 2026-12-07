<x-app-layout>
    <x-slot name="header">
        <h1 class="display text-4xl leading-none sm:text-5xl">Pengeluaran</h1>
    </x-slot>

    <div class="space-y-7">
        @include('admin.partials.messages')
        @include('admin.partials.month-filter', ['month' => $month, 'route' => 'admin.expenses.index'])

        <form method="GET" action="{{ route('admin.expenses.index') }}" class="flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <input type="hidden" name="month" value="{{ $month }}">
            <div class="min-w-[220px] flex-1 space-y-1.5">
                <label for="search" class="block text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Cari pengeluaran</label>
                <input type="text" id="search" name="search" value="{{ $search }}" placeholder="Judul, kategori, atau properti" class="field py-2">
            </div>
            <div class="min-w-[200px] space-y-1.5">
                <label for="property_id" class="block text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Properti</label>
                <select id="property_id" name="property_id" class="field py-2">
                    <option value="">Semua properti</option>
                    @foreach ($properties as $property)
                        <option value="{{ $property->id }}" @selected((int) $selectedProperty === $property->id)>{{ $property->name }}</option>
                    @endforeach
                </select>
            </div>
            <x-ui.button type="submit">Terapkan</x-ui.button>
            @if ($search !== '' || $selectedProperty)
                <a href="{{ route('admin.expenses.index', ['month' => $month]) }}" class="link text-xs">Reset</a>
            @endif
        </form>

        <div class="flex flex-wrap items-end justify-between gap-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div>
                <p class="eyebrow">{{ $totalLabel }}</p>
                <p class="display mt-2 text-3xl tabular-nums sm:text-4xl">{{ rupiah($total) }}</p>
            </div>
            <x-ui.button :href="route('admin.expenses.create')">
                <x-ui.icon name="plus" /> Tambah pengeluaran
            </x-ui.button>
        </div>

        <x-ui.panel flush>
            @if ($expenses->isEmpty())
                <x-ui.empty message="Belum ada pengeluaran pada bulan ini." />
            @else
                <div class="hidden overflow-x-auto md:block">
                    <table class="table-ui">
                        <thead>
                            <tr>
                                <th class="th-ui">Tanggal</th>
                                <th class="th-ui">Judul</th>
                                <th class="th-ui">Kategori</th>
                                <th class="th-ui">Properti</th>
                                <th class="th-ui text-right">Jumlah</th>
                                <th class="th-ui text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($expenses as $expense)
                                <tr class="row-hover">
                                    <td class="td-ui whitespace-nowrap text-xs tabular-nums text-muted">{{ $expense->expense_date->format('d M Y') }}</td>
                                    <td class="td-ui text-[13px] font-medium">{{ $expense->title }}</td>
                                    <td class="td-ui"><x-ui.badge>{{ $expense->category }}</x-ui.badge></td>
                                    <td class="td-ui text-xs text-muted">{{ $expense->property->name }}</td>
                                    <td class="td-ui text-right text-[13px] font-semibold tabular-nums">{{ rupiah($expense->amount) }}</td>
                                    <td class="td-ui text-right">
                                        <div class="flex items-center justify-end gap-4 text-[11px] font-semibold">
                                            @if ($expense->receipt_path)
                                                <a href="{{ route('files.show', ['expenses', basename($expense->receipt_path)]) }}" target="_blank" class="link">Bukti</a>
                                            @endif
                                            <a href="{{ route('admin.expenses.edit', $expense) }}" class="link">Edit</a>
                                            <form method="POST" action="{{ route('admin.expenses.destroy', $expense) }}" onsubmit="return confirm('Hapus pengeluaran ini?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-alert underline decoration-alert/30 underline-offset-4 hover:decoration-alert">Hapus</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="divide-y divide-line md:hidden">
                    @foreach ($expenses as $expense)
                        <div class="space-y-3 p-5">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="text-[11px] font-semibold uppercase tracking-[0.18em] text-slate-400">{{ $expense->expense_date->format('d M Y') }}</p>
                                    <p class="mt-1.5 text-sm font-semibold">{{ $expense->title }}</p>
                                    <p class="mt-0.5 text-[11px] text-muted">{{ $expense->property->name }}</p>
                                </div>
                                <p class="display shrink-0 text-xl tabular-nums">{{ rupiah($expense->amount) }}</p>
                            </div>
                            <div class="flex items-center justify-between gap-3 pt-1">
                                <x-ui.badge>{{ $expense->category }}</x-ui.badge>
                                <div class="flex items-center gap-4 text-[11px] font-semibold">
                                    <a href="{{ route('admin.expenses.edit', $expense) }}" class="link">Edit</a>
                                    <form method="POST" action="{{ route('admin.expenses.destroy', $expense) }}" onsubmit="return confirm('Hapus pengeluaran ini?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-alert">Hapus</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($expenses instanceof \Illuminate\Contracts\Pagination\Paginator)
                <div class="border-t border-line px-5 py-4">{{ $expenses->links() }}</div>
            @endif
        </x-ui.panel>
    </div>
</x-app-layout>
