<form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="panel space-y-7 p-5 sm:p-8">
    @csrf
    @if ($method)
        @method($method)
    @endif

    <div class="flex items-center gap-3 border-b border-line pb-5">
        <span class="text-[11px] font-semibold uppercase tracking-[0.18em] text-slate-400">01</span>
        <h2 class="display text-2xl">Detail pengeluaran</h2>
    </div>

    <div class="grid grid-cols-1 gap-6 sm:grid-cols-2">
        <x-ui.field label="Judul pengeluaran" for="title" class="sm:col-span-2">
            <input type="text" id="title" name="title" value="{{ old('title', $expense?->title) }}" required class="field" placeholder="Contoh: Bayar listrik gedung">
        </x-ui.field>

        <x-ui.field label="Properti" for="property_id">
            <select id="property_id" name="property_id" required class="field">
                @foreach ($properties as $property)
                    <option value="{{ $property->id }}" @selected(old('property_id', $expense?->property_id) == $property->id)>{{ $property->name }}</option>
                @endforeach
            </select>
        </x-ui.field>

        <x-ui.field label="Kategori" for="category">
            <input type="text" id="category" name="category" value="{{ old('category', $expense?->category) }}" required list="expense-categories" class="field" placeholder="Maintenance / Listrik / Air">
            <datalist id="expense-categories">
                @foreach (['Maintenance', 'Listrik', 'Air', 'Sampah', 'Kebersihan', 'Pajak', 'Lainnya'] as $category)
                    <option value="{{ $category }}"></option>
                @endforeach
            </datalist>
        </x-ui.field>

        <x-ui.field label="Jumlah (Rp)" for="amount">
            <input type="number" id="amount" name="amount" min="0" step="1000" value="{{ old('amount', $expense?->amount) }}" required class="field tabular-nums">
        </x-ui.field>

        <x-ui.field label="Tanggal" for="expense_date">
            <input type="date" id="expense_date" name="expense_date" value="{{ old('expense_date', $expense?->expense_date?->toDateString() ?? now()->toDateString()) }}" required class="field">
        </x-ui.field>

        <x-ui.field label="Bukti / nota" for="receipt" class="sm:col-span-2" hint="JPG, PNG, WEBP, atau PDF maksimal 4 MB. File disimpan privat dan hanya bisa dibuka admin, staff, owner properti terkait.">
            @if ($expense?->receipt_path)
                <div class="mb-2 flex flex-wrap items-center gap-3 text-xs">
                    <a href="{{ route('files.show', ['expenses', basename($expense->receipt_path)]) }}" target="_blank" class="link">Lihat bukti saat ini</a>
                    <label class="inline-flex items-center gap-2 text-slate-600">
                        <input type="checkbox" name="remove_receipt" value="1" class="rounded border-slate-300">
                        Hapus bukti
                    </label>
                </div>
            @endif
            <input type="file" id="receipt" name="receipt" accept=".jpg,.jpeg,.png,.webp,.pdf" class="field py-2">
        </x-ui.field>
    </div>

    <div class="flex flex-wrap items-center gap-4 border-t border-line pt-6">
        <x-ui.button type="submit">{{ $expense ? 'Simpan perubahan' : 'Simpan pengeluaran' }} <x-ui.icon name="arrow-right" /></x-ui.button>
        <a href="{{ route('admin.expenses.index') }}" class="link text-xs">Batal</a>
    </div>
</form>
