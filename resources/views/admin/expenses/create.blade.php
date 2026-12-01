<x-app-layout>
    <x-slot name="header">
        <h1 class="display text-4xl leading-none sm:text-5xl">Tambah pengeluaran</h1>
    </x-slot>

    <div class="max-w-3xl space-y-6">
        @include('admin.partials.messages')

        @include('admin.expenses._form', [
            'expense' => null,
            'action' => route('admin.expenses.store'),
            'method' => null,
        ])
    </div>
</x-app-layout>
