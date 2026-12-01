<x-app-layout>
    <x-slot name="header">
        <h1 class="display text-4xl leading-none sm:text-5xl">Kamar {{ $room->room_number }}</h1>
    </x-slot>

    <div class="max-w-3xl space-y-6">
        <p class="text-sm text-muted">Properti: <span class="font-medium text-ink">{{ $property->name }}</span></p>
        @include('admin.partials.messages')

        @include('admin.rooms._form', [
            'room' => $room,
            'action' => route('admin.properties.rooms.update', [$property, $room]),
            'method' => 'PUT',
        ])
    </div>
</x-app-layout>
