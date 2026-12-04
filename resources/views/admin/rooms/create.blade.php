<x-app-layout>
    <x-slot name="header">
        <h1 class="display text-4xl leading-none sm:text-5xl">Tambah kamar</h1>
    </x-slot>

    <div class="max-w-3xl space-y-6">
        @if ($property)
            <p class="text-sm text-muted">Properti: <span class="font-medium text-ink">{{ $property->name }}</span></p>
        @else
            <p class="text-sm text-muted">Pilih properti tujuan, lalu isi detail kamar baru.</p>
        @endif
        @include('admin.partials.messages')

        @include('admin.rooms._form', [
            'room' => null,
            'property' => $property,
            'properties' => $properties,
            'action' => $property ? route('admin.properties.rooms.store', $property) : route('admin.rooms.store'),
            'method' => null,
        ])
    </div>
</x-app-layout>
