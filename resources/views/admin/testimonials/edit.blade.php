<x-app-layout>
    <x-slot name="header">
        <h1 class="display text-4xl leading-none sm:text-5xl">Edit testimoni</h1>
    </x-slot>

    <div class="max-w-3xl space-y-6">
        @include('admin.partials.messages')
        @include('admin.testimonials._form', ['testimonial' => $testimonial])
    </div>
</x-app-layout>
