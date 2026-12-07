@php
    $photoUrl = fn ($testimonial) => $testimonial->photo_path ? asset('storage/'.$testimonial->photo_path) : null;
    $initials = fn ($name) => \Illuminate\Support\Str::of($name)
        ->explode(' ')
        ->filter()
        ->take(2)
        ->map(fn ($part) => mb_substr($part, 0, 1))
        ->implode('');
@endphp

@if ($testimonials->isEmpty())
    <div class="mt-12 rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-14 text-center">
        <div class="mx-auto grid h-12 w-12 place-items-center rounded-full bg-slate-100 text-slate-400">
            <x-ui.icon name="message" class="h-5 w-5" />
        </div>
        <h3 class="mt-4 text-base font-semibold text-[#0F172A]">Belum ada testimoni</h3>
        <p class="mx-auto mt-1.5 max-w-md text-sm leading-relaxed text-slate-500">Cerita penghuni akan tampil di sini setelah ditambahkan oleh pengelola.</p>
    </div>
@else
    <div class="mt-12 grid grid-cols-1 gap-6 md:grid-cols-3">
        @foreach ($testimonials as $testimonial)
            <figure class="group relative h-[420px] overflow-hidden rounded-2xl bg-slate-100">
                @if ($photoUrl($testimonial))
                    <img
                        src="{{ $photoUrl($testimonial) }}"
                        alt="Foto {{ $testimonial->name }}, penghuni"
                        class="absolute inset-0 h-full w-full object-cover transition-transform duration-700 group-hover:scale-105"
                        loading="lazy"
                    >
                @else
                    <div class="absolute inset-0 bg-gradient-to-br from-[#254EDB] via-[#1E40AF] to-slate-900">
                        <span class="absolute inset-0 grid place-items-center text-7xl font-bold tracking-tight text-white/25">{{ $initials($testimonial->name) }}</span>
                    </div>
                @endif
                <div class="absolute inset-x-0 bottom-0 h-3/4 bg-gradient-to-t from-white via-white/90 to-transparent"></div>
                <figcaption class="relative flex h-full flex-col justify-end p-6">
                    <div class="flex gap-0.5 text-[#254EDB]">
                        @for ($i = 0; $i < max(1, min(5, $testimonial->rating)); $i++)
                            <x-ui.icon name="star" class="h-4 w-4 fill-current" />
                        @endfor
                    </div>
                    <blockquote class="mt-3 text-sm leading-relaxed text-slate-700">
                        &ldquo;{{ $testimonial->quote }}&rdquo;
                    </blockquote>
                    <div class="mt-4">
                        <p class="text-sm font-bold text-[#254EDB]">{{ $testimonial->name }}</p>
                        @if ($testimonial->role)
                            <p class="mt-0.5 text-xs text-slate-500">{{ $testimonial->role }}</p>
                        @endif
                    </div>
                </figcaption>
            </figure>
        @endforeach
    </div>
@endif
