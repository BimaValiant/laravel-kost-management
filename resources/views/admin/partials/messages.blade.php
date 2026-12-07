@if (session('success'))
    <div class="mb-6 flex items-start gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3.5" role="alert">
        <x-ui.icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" />
        <p class="text-sm leading-relaxed text-slate-800">{{ session('success') }}</p>
    </div>
@endif

@if (session('error'))
    <div class="mb-6 flex items-start gap-3 rounded-2xl border border-red-200 bg-red-50 px-4 py-3.5" role="alert">
        <x-ui.icon name="close" class="mt-0.5 h-4 w-4 shrink-0 text-red-600" />
        <p class="text-sm leading-relaxed text-red-700">{{ session('error') }}</p>
    </div>
@endif

@if ($errors->any())
    <div class="mb-6 rounded-2xl border border-red-200 bg-red-50 px-4 py-3.5" role="alert">
        <p class="text-xs font-semibold uppercase tracking-wider text-red-700">Periksa kembali input Anda</p>
        <ul class="mt-2.5 space-y-1">
            @foreach ($errors->all() as $error)
                <li class="flex gap-2 text-sm leading-relaxed text-red-700"><span>&bull;</span>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

@if (session('import_errors') && count(session('import_errors')) > 0)
    <div class="mb-6 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3.5" role="alert">
        <p class="text-xs font-semibold uppercase tracking-wider text-amber-800">Sebagian baris tidak diimpor</p>
        <ul class="mt-2.5 space-y-1">
            @foreach (session('import_errors') as $error)
                <li class="flex gap-2 text-sm leading-relaxed text-amber-800"><span>&bull;</span>{{ $error }}</li>
            @endforeach
        </ul>
        @if (count(session('import_errors')) >= 20)
            <p class="mt-2 text-xs text-amber-700">Hanya 20 kesalahan pertama yang ditampilkan.</p>
        @endif
    </div>
@endif
