<x-app-layout>
    <x-slot name="header">
        <h1 class="display text-4xl leading-none sm:text-5xl">Edit halaman</h1>
    </x-slot>

    <div class="max-w-3xl space-y-6">
        @include('admin.partials.messages')
        @include('admin.pages._form', ['page' => $page])
    </div>
</x-app-layout>
