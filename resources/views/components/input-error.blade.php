@props(['messages'])

@if ($messages)
    <ul {{ $attributes->merge(['class' => 'space-y-1 text-xs leading-relaxed text-red-600']) }}>
        @foreach ((array) $messages as $message)
            <li>&rarr; {{ $message }}</li>
        @endforeach
    </ul>
@endif
