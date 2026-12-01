<x-app-layout>
    <x-slot name="header">
        <h1 class="display text-4xl leading-none sm:text-5xl">Dashboard</h1>
    </x-slot>

    <x-ui.panel eyebrow="01 / Akses">
        <p class="display text-2xl leading-tight sm:text-3xl">Anda telah masuk ke sistem.</p>
        <p class="mt-3 text-sm leading-relaxed text-muted">
            Gunakan navigasi untuk mengelola hunian, tagihan, atau laporan penghuni.
        </p>
        <x-ui.button :href="url('/dashboard')" class="mt-7">
            Buka dashboard <x-ui.icon name="arrow-right" />
        </x-ui.button>
    </x-ui.panel>
</x-app-layout>
