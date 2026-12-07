@extends('layouts.public')

@section('title', $property->name)
@section('meta_description', \Illuminate\Support\Str::limit(strip_tags($property->description ?? ''), 150) ?: site_setting('seo.meta_description'))

@section('content')
    @php
        $heroPhoto = $property->rooms
            ->flatMap(fn ($room) => $room->allPhotoPaths())
            ->first();

        $statusLabels = [
            \App\Models\Room::STATUS_AVAILABLE => 'Tersedia',
            \App\Models\Room::STATUS_OCCUPIED => 'Terisi',
            \App\Models\Room::STATUS_BOOKED => 'Dipesan',
            \App\Models\Room::STATUS_MAINTENANCE => 'Perbaikan',
        ];
    @endphp

    <div class="border-b border-slate-100 bg-[#F8FAFC]">
        <div class="mx-auto flex max-w-7xl flex-wrap items-center gap-2 px-5 py-4 text-xs text-slate-500 sm:px-8">
            <a href="{{ route('home') }}" class="transition-colors hover:text-[#254EDB]">Beranda</a>
            <span aria-hidden="true">/</span>
            <a href="{{ route('home') }}#kamar" class="transition-colors hover:text-[#254EDB]">Kamar</a>
            <span aria-hidden="true">/</span>
            <span class="font-medium text-[#0F172A]">{{ $property->name }}</span>
        </div>
    </div>

    <section class="relative overflow-hidden bg-gradient-to-b from-sky-100/70 via-sky-50/30 to-white">
        <div class="mx-auto max-w-7xl px-5 pb-12 pt-10 sm:px-8 sm:pt-14">
            <div class="grid gap-8 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)] lg:items-center">
                <div>
                    <span class="inline-flex items-center gap-2 rounded-full border border-[#254EDB]/10 bg-white/70 px-3.5 py-1.5 text-[11px] font-semibold uppercase tracking-[0.16em] text-[#254EDB] backdrop-blur">
                        <span class="h-1.5 w-1.5 rounded-full bg-[#254EDB]"></span>
                        Properti
                    </span>
                    <h1 class="mt-5 text-3xl font-bold tracking-tight text-[#0F172A] sm:text-4xl md:text-5xl">{{ $property->name }}</h1>
                    <p class="mt-3 flex items-start gap-2 text-sm text-slate-600">
                        <x-ui.icon name="map-pin" class="mt-0.5 h-4 w-4 shrink-0 text-slate-400" />
                        <span>{{ $property->address }}</span>
                    </p>
                    @if ($property->description)
                        <p class="mt-5 max-w-2xl text-sm leading-relaxed text-slate-600 sm:text-base">{{ $property->description }}</p>
                    @endif

                    <div class="mt-7 flex flex-wrap gap-3">
                        <span class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-[#0F172A] shadow-sm">
                            <x-ui.icon name="door" class="h-4 w-4 text-[#254EDB]" />
                            {{ $availableRooms->count() }} kamar tersedia
                        </span>
                        <span class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-[#0F172A] shadow-sm">
                            <x-ui.icon name="building" class="h-4 w-4 text-[#254EDB]" />
                            {{ $rooms->count() }} total kamar
                        </span>
                        <a href="{{ site_whatsapp_url('Halo, saya ingin bertanya tentang properti '.$property->name.'.') }}" target="_blank" rel="noopener" class="inline-flex items-center gap-2 rounded-xl bg-[#254EDB] px-4 py-2.5 text-sm font-semibold text-white shadow-sm shadow-[#254EDB]/25 transition-colors hover:bg-[#1E40AF]">
                            <x-ui.icon name="whatsapp" class="h-4 w-4" />
                            Hubungi Pengelola
                        </a>
                    </div>
                </div>

                <div class="relative">
                    <div class="absolute -inset-3 rounded-3xl bg-white/60"></div>
                    <div class="relative overflow-hidden rounded-2xl shadow-xl shadow-slate-900/10">
                        @if ($heroPhoto)
                            <img src="{{ asset('storage/'.$heroPhoto) }}" alt="Foto {{ $property->name }}" class="aspect-[4/3] w-full object-cover">
                        @else
                            <div class="flex aspect-[4/3] flex-col items-center justify-center gap-3 bg-gradient-to-br from-slate-100 to-slate-200 text-slate-400">
                                <x-ui.icon name="building" class="h-9 w-9" />
                                <p class="text-sm font-medium">Foto properti belum tersedia</p>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="bg-[#F8FAFC] py-16 sm:py-20">
        <div class="mx-auto max-w-7xl px-5 sm:px-8">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.18em] text-[#254EDB]">Katalog kamar</p>
                    <h2 class="mt-2 text-2xl font-bold tracking-tight text-[#0F172A] sm:text-3xl">Kamar di {{ $property->name }}</h2>
                </div>
                <p class="text-sm text-slate-500">Klik kamar untuk melihat detail, fasilitas, dan mengajukan booking.</p>
            </div>

            @if ($rooms->isEmpty())
                <div class="mt-10 rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-16 text-center">
                    <div class="mx-auto grid h-12 w-12 place-items-center rounded-full bg-slate-100 text-slate-400">
                        <x-ui.icon name="door" class="h-5 w-5" />
                    </div>
                    <h3 class="mt-4 text-base font-semibold text-[#0F172A]">Belum ada kamar</h3>
                    <p class="mx-auto mt-1.5 max-w-sm text-sm leading-relaxed text-slate-500">Kamar untuk properti ini belum ditambahkan. Hubungi pengelola untuk informasi lebih lanjut.</p>
                </div>
            @else
                <div class="mt-10 grid grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-3">
                    @foreach ($rooms as $room)
                        @php
                            $photo = $room->allPhotoPaths()[0] ?? null;
                        @endphp
                        <article class="group flex flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white transition-all duration-300 hover:-translate-y-0.5 hover:border-slate-300 hover:shadow-xl hover:shadow-slate-900/5">
                            <a href="{{ route('rooms.show', $room) }}" class="block aspect-[4/3] overflow-hidden bg-slate-100">
                                @if ($photo)
                                    <img src="{{ asset('storage/'.$photo) }}" alt="Foto Kamar {{ $room->room_number }}" class="h-full w-full object-cover transition-transform duration-500 group-hover:scale-[1.03]" loading="lazy">
                                @else
                                    <div class="flex h-full items-center justify-center bg-gradient-to-br from-slate-100 to-slate-200 text-slate-400">
                                        <x-ui.icon name="camera" class="h-7 w-7" />
                                    </div>
                                @endif
                            </a>

                            <div class="flex flex-1 flex-col p-5 sm:p-6">
                                <div class="flex items-start justify-between gap-3">
                                    <div>
                                        <h3 class="text-lg font-bold tracking-tight text-[#0F172A]">Kamar {{ $room->room_number }}</h3>
                                        <p class="mt-0.5 text-xs text-slate-500">{{ $room->type }}</p>
                                    </div>
                                    <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $room->isAvailable() ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                                        <span class="h-1.5 w-1.5 rounded-full {{ $room->isAvailable() ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
                                        {{ $statusLabels[$room->status] ?? ucfirst($room->status) }}
                                    </span>
                                </div>

                                @if (! empty($room->facilities))
                                    <div class="mt-4 flex flex-wrap gap-1.5">
                                        @foreach (array_slice($room->facilities, 0, 3) as $facility)
                                            <span class="rounded-md border border-slate-200 px-2 py-0.5 text-[11px] font-medium text-slate-600">{{ $facility }}</span>
                                        @endforeach
                                        @if (count($room->facilities) > 3)
                                            <span class="rounded-md border border-slate-200 px-2 py-0.5 text-[11px] font-medium text-slate-500">+{{ count($room->facilities) - 3 }}</span>
                                        @endif
                                    </div>
                                @endif

                                <div class="mt-auto flex items-end justify-between gap-3 border-t border-slate-100 pt-5">
                                    <p class="text-lg font-bold tracking-tight text-[#0F172A] tabular-nums">{{ rupiah($room->price_monthly) }} <span class="text-xs font-medium text-slate-500">/ bulan</span></p>
                                    <a href="{{ route('rooms.show', $room) }}" class="inline-flex items-center gap-1.5 text-xs font-semibold text-[#254EDB] transition-colors hover:text-[#1E40AF]">
                                        Detail
                                        <x-ui.icon name="arrow-right" class="h-3.5 w-3.5" />
                                    </a>
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    <section class="border-t border-slate-100 bg-white py-16 sm:py-20">
        <div class="mx-auto max-w-7xl px-5 sm:px-8">
            <div class="grid gap-4 md:grid-cols-2 md:items-end">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.18em] text-[#254EDB]">Testimoni</p>
                    <h2 class="mt-2 text-2xl font-bold tracking-tight text-[#0F172A] sm:text-3xl">Cerita dari Penghuni Kami</h2>
                </div>
                <p class="max-w-md text-sm leading-relaxed text-slate-500 md:justify-self-end md:text-right">
                    Pengalaman nyata mereka yang sudah menempati kamar dan merasakan langsung kenyamanan hunian kami.
                </p>
            </div>

            @include('public.partials.testimonials')
        </div>
    </section>
@endsection
