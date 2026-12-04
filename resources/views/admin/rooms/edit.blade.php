<x-app-layout>
    <x-slot name="header">
        <h1 class="display text-4xl leading-none sm:text-5xl">Kamar {{ $room->room_number }}</h1>
    </x-slot>

    <div class="max-w-3xl space-y-6">
        <p class="text-sm text-muted">
            Properti: <span class="font-medium text-ink">{{ ($property ?? $room->property)->name }}</span>
        </p>
        @include('admin.partials.messages')

        @include('admin.rooms._form', [
            'room' => $room,
            'property' => $property,
            'properties' => $properties,
            'action' => $property ? route('admin.properties.rooms.update', [$property, $room]) : route('admin.rooms.update', $room),
            'method' => 'PUT',
        ])
    </div>
</x-app-layout>
