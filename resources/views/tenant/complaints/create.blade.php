<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-accent">Laporan</p>
                <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Kirim Laporan Kerusakan</h1>
            </div>
            <a href="{{ route('tenant.complaints.index') }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-slate-600 transition-colors hover:text-slate-900">
                <x-ui.icon name="arrow-left" class="h-4 w-4" />
                Kembali ke Daftar Laporan
            </a>
        </div>
    </x-slot>

    <div class="mx-auto max-w-4xl space-y-6">
        @include('admin.partials.messages')

        @if (! $contract)
            <div class="flex items-start gap-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3.5" role="alert">
                <x-ui.icon name="close" class="mt-0.5 h-4 w-4 shrink-0 text-red-600" />
                <p class="text-sm leading-relaxed text-red-700">
                    Anda belum memiliki kontrak aktif. Hubungi pemilik kost sebelum mengirim laporan.
                </p>
            </div>
        @endif

        <form method="POST" action="{{ route('tenant.complaints.store') }}" enctype="multipart/form-data" class="space-y-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
            @csrf

            <div class="border-b border-slate-100 pb-4">
                <h2 class="text-lg font-bold text-slate-900">Detail Laporan</h2>
                @if ($contract)
                    <p class="mt-1 text-xs text-slate-500">
                        Kamar {{ $contract->room->room_number }} &middot; {{ $contract->room->property->name }}
                    </p>
                @endif
            </div>

            <x-ui.field label="Judul laporan" for="title">
                <input type="text" id="title" name="title" value="{{ old('title') }}" required
                       class="field" placeholder="Contoh: AC kamar tidak berfungsi">
            </x-ui.field>

            <x-ui.field label="Deskripsi kerusakan" for="description" hint="Jelaskan kondisi kerusakan dan kapan mulai terjadi.">
                <textarea id="description" name="description" rows="5" required
                          class="field" placeholder="Ceritakan secara singkat dan jelas...">{{ old('description') }}</textarea>
            </x-ui.field>

            <x-ui.field label="Foto kerusakan (JPG/PNG, maks. 2 MB)" for="photo">
                <input type="file" id="photo" name="photo" accept="image/*" required
                       class="field file:mr-4 file:rounded-lg file:border-0 file:bg-blue-50 file:px-4 file:py-2 file:text-xs file:font-semibold file:text-accent hover:file:bg-blue-100">
            </x-ui.field>

            <div class="flex flex-wrap items-center gap-4 border-t border-slate-100 pt-6">
                <x-ui.button type="submit">
                    Kirim Laporan
                    <x-ui.icon name="arrow-right" class="h-4 w-4" />
                </x-ui.button>
                <a href="{{ route('tenant.complaints.index') }}" class="text-sm font-medium text-slate-600 transition-colors hover:text-slate-900">Batal</a>
            </div>
        </form>
    </div>
</x-app-layout>
