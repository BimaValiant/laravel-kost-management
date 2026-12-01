<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
            <h1 class="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Dashboard Admin</h1>
            <div class="flex flex-wrap items-center gap-2.5">
                <x-ui.button variant="quiet" size="sm" :href="route('admin.properties.create')">
                    <x-ui.icon name="plus" class="h-4 w-4" />
                    Tambah Properti
                </x-ui.button>
                <x-ui.button size="sm" :href="route('admin.contracts.create')">
                    <x-ui.icon name="plus" class="h-4 w-4" />
                    Buat Kontrak
                </x-ui.button>
            </div>
        </div>
    </x-slot>

    <div class="space-y-6">
        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
            <p class="text-xs font-semibold uppercase tracking-wider text-[#254EDB]">Ringkasan Pengelola</p>
            <h2 class="mt-2 text-2xl font-bold tracking-tight text-slate-900">Selamat datang, {{ Auth::user()->name }}.</h2>
            <p class="mt-1 text-sm text-slate-500">Pantau properti, kamar tersedia, dan pengeluaran kost dari satu tempat.</p>
        </div>

        <div class="grid grid-cols-1 gap-6 sm:grid-cols-3">
            <div class="flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="flex items-start justify-between gap-4">
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Total Properti</p>
                    <span class="grid h-10 w-10 place-items-center rounded-xl bg-blue-50 text-[#254EDB]">
                        <x-ui.icon name="building" class="h-5 w-5" />
                    </span>
                </div>
                <p class="mt-4 text-3xl font-bold tracking-tight text-slate-900 tabular-nums">{{ $propertiesCount }}</p>
                <a href="{{ route('admin.properties.index') }}" class="mt-3 text-xs font-semibold text-[#254EDB] hover:text-[#1E40AF]">Kelola properti &rarr;</a>
            </div>

            <div class="flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="flex items-start justify-between gap-4">
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Total Kamar</p>
                    <span class="grid h-10 w-10 place-items-center rounded-xl bg-blue-50 text-[#254EDB]">
                        <x-ui.icon name="door" class="h-5 w-5" />
                    </span>
                </div>
                <p class="mt-4 text-3xl font-bold tracking-tight text-slate-900 tabular-nums">{{ $roomsCount }}</p>
                <a href="{{ route('admin.properties.index') }}" class="mt-3 text-xs font-semibold text-[#254EDB] hover:text-[#1E40AF]">Lihat kamar &rarr;</a>
            </div>

            <div class="flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="flex items-start justify-between gap-4">
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Catatan Pengeluaran</p>
                    <span class="grid h-10 w-10 place-items-center rounded-xl bg-blue-50 text-[#254EDB]">
                        <x-ui.icon name="wallet" class="h-5 w-5" />
                    </span>
                </div>
                <p class="mt-4 text-3xl font-bold tracking-tight text-red-600 tabular-nums">{{ $expensesCount }}</p>
                <a href="{{ route('admin.expenses.index') }}" class="mt-3 text-xs font-semibold text-[#254EDB] hover:text-[#1E40AF]">Kelola pengeluaran &rarr;</a>
            </div>
        </div>
    </div>
</x-app-layout>
