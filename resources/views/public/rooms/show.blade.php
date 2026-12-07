@extends('layouts.public')

@section('title', 'Kamar '.$room->room_number.' — '.$room->property->name)
@section('meta_description', \Illuminate\Support\Str::limit(strip_tags($room->property->description ?? ''), 150) ?: site_setting('seo.meta_description'))

@section('content')
    @php
        $galleryUrls = collect($room->allPhotoPaths())
            ->map(fn ($path) => asset('storage/'.$path))
            ->values()
            ->all();

        $isAvailable = $room->isAvailable();
        $statusLabels = [
            \App\Models\Room::STATUS_AVAILABLE => 'Tersedia',
            \App\Models\Room::STATUS_OCCUPIED => 'Terisi',
            \App\Models\Room::STATUS_BOOKED => 'Dipesan',
            \App\Models\Room::STATUS_MAINTENANCE => 'Perbaikan',
        ];
        $facilities = $room->facilities ?? [];
        $facilityIcons = [
            'AC' => 'snowflake',
            'WiFi' => 'wifi',
            'Kamar Mandi Dalam' => 'bath',
            'Kamar Mandi Luar' => 'bath',
            'Kasur' => 'bed',
            'Lemari' => 'door',
            'Meja Belajar' => 'file',
            'Dapur' => 'home',
        ];
    @endphp

    <div class="border-b border-slate-100 bg-[#F8FAFC]">
        <div class="mx-auto flex max-w-7xl flex-wrap items-center gap-2 px-5 py-4 text-xs text-slate-500 sm:px-8">
            <a href="{{ route('home') }}" class="transition-colors hover:text-[#254EDB]">Beranda</a>
            <span aria-hidden="true">/</span>
            <a href="{{ route('home') }}#kamar" class="transition-colors hover:text-[#254EDB]">Kamar</a>
            <span aria-hidden="true">/</span>
            <a href="{{ route('properties.show', $room->property) }}" class="transition-colors hover:text-[#254EDB]">{{ $room->property->name }}</a>
            <span aria-hidden="true">/</span>
            <span class="font-medium text-[#0F172A]">Kamar {{ $room->room_number }}</span>
        </div>
    </div>

    <section class="bg-[#F8FAFC] pb-16 pt-8 sm:pt-10">
        <div class="mx-auto max-w-7xl px-5 sm:px-8">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-3 py-1 text-xs font-semibold text-slate-600">{{ $room->type }}</span>
                        <span class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold {{ $isAvailable ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-200 text-slate-600' }}">
                            <span class="h-1.5 w-1.5 rounded-full {{ $isAvailable ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
                            {{ $statusLabels[$room->status] ?? ucfirst($room->status) }}
                        </span>
                    </div>
                    <h1 class="mt-3 text-3xl font-bold tracking-tight text-[#0F172A] sm:text-4xl">Kamar {{ $room->room_number }}</h1>
                    <p class="mt-2 flex items-start gap-1.5 text-sm text-slate-500">
                        <x-ui.icon name="map-pin" class="mt-0.5 h-4 w-4 shrink-0 text-slate-400" />
                        <span>{{ $room->property->name }} &middot; {{ $room->property->address }}</span>
                    </p>
                </div>
                <div class="sm:text-right">
                    <p class="text-3xl font-bold tracking-tight text-[#0F172A] tabular-nums">{{ rupiah($room->price_monthly) }}</p>
                    <p class="text-xs font-medium text-slate-500">per bulan</p>
                </div>
            </div>

            <div class="mt-8 grid gap-8 lg:grid-cols-[minmax(0,1.65fr)_minmax(0,1fr)]">
                <div class="space-y-8">
                    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                        @if ($galleryUrls === [])
                            <div class="flex aspect-[16/10] flex-col items-center justify-center gap-3 bg-gradient-to-br from-slate-100 to-slate-200 text-slate-400">
                                <x-ui.icon name="camera" class="h-8 w-8" />
                                <p class="text-sm font-medium">Foto kamar belum tersedia</p>
                            </div>
                        @else
                            <div x-data="{ slide: 0, slides: @js($galleryUrls) }">
                                <div class="relative aspect-[16/10] bg-slate-100">
                                    <img :src="slides[slide]" alt="Foto Kamar {{ $room->room_number }} di {{ $room->property->name }}" class="h-full w-full object-cover">
                                    <template x-if="slides.length > 1">
                                        <div>
                                            <button type="button" @click="slide = (slide - 1 + slides.length) % slides.length" class="absolute left-3 top-1/2 -translate-y-1/2 rounded-full bg-white/90 px-2.5 py-1 text-sm font-bold text-slate-800 shadow hover:bg-white" aria-label="Foto sebelumnya">&lsaquo;</button>
                                            <button type="button" @click="slide = (slide + 1) % slides.length" class="absolute right-3 top-1/2 -translate-y-1/2 rounded-full bg-white/90 px-2.5 py-1 text-sm font-bold text-slate-800 shadow hover:bg-white" aria-label="Foto berikutnya">&rsaquo;</button>
                                            <span class="absolute bottom-4 right-4 rounded-md bg-slate-900/70 px-2 py-0.5 text-[11px] font-medium text-white tabular-nums" x-text="`${slide + 1}/${slides.length}`"></span>
                                        </div>
                                    </template>
                                </div>

                                @if (count($galleryUrls) > 1)
                                    <div class="flex gap-2 overflow-x-auto p-3">
                                        @foreach ($galleryUrls as $index => $url)
                                            <button type="button" @click="slide = {{ $index }}" class="h-16 w-24 shrink-0 overflow-hidden rounded-lg border transition-colors" :class="slide === {{ $index }} ? 'border-[#254EDB]' : 'border-slate-200'">
                                                <img src="{{ $url }}" alt="Thumbnail foto {{ $index + 1 }}" class="h-full w-full object-cover" loading="lazy">
                                            </button>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @endif
                    </div>

                    <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-7">
                        <h2 class="text-xl font-bold tracking-tight text-[#0F172A]">Fasilitas kamar</h2>
                        @if ($facilities === [])
                            <p class="mt-3 text-sm text-slate-500">Fasilitas standar. Hubungi pengelola untuk rincian lengkap.</p>
                        @else
                            <div class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-3">
                                @foreach ($facilities as $facility)
                                    <div class="flex items-center gap-2.5 rounded-xl border border-slate-200 bg-slate-50/60 px-3.5 py-3">
                                        <x-ui.icon :name="$facilityIcons[$facility] ?? 'check-circle'" class="h-4 w-4 shrink-0 text-[#254EDB]" />
                                        <span class="text-xs font-medium text-slate-700">{{ $facility }}</span>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-7">
                        <h2 class="text-xl font-bold tracking-tight text-[#0F172A]">Tentang {{ $room->property->name }}</h2>
                        <p class="mt-3 text-sm leading-relaxed text-slate-600">
                            {{ $room->property->description ?: 'Properti ini dikelola langsung oleh tim kami dengan fasilitas yang terawat dan pengelolaan sewa yang transparan.' }}
                        </p>
                        <dl class="mt-6 grid gap-4 border-t border-slate-100 pt-5 text-sm sm:grid-cols-2">
                            <div>
                                <dt class="text-xs font-semibold uppercase tracking-wider text-slate-400">Tipe kamar</dt>
                                <dd class="mt-1 font-medium text-[#0F172A]">{{ $room->type }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold uppercase tracking-wider text-slate-400">Status</dt>
                                <dd class="mt-1 font-medium text-[#0F172A]">{{ $statusLabels[$room->status] ?? ucfirst($room->status) }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold uppercase tracking-wider text-slate-400">Alamat</dt>
                                <dd class="mt-1 font-medium text-[#0F172A]">{{ $room->property->address }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold uppercase tracking-wider text-slate-400">Harga sewa</dt>
                                <dd class="mt-1 font-medium text-[#0F172A]">{{ rupiah($room->price_monthly) }} / bulan</dd>
                            </div>
                        </dl>
                        <a href="{{ route('properties.show', $room->property) }}" class="mt-6 inline-flex items-center gap-2 text-sm font-semibold text-[#254EDB] transition-colors hover:text-[#1E40AF]">
                            Lihat semua kamar di properti ini
                            <x-ui.icon name="arrow-right" class="h-4 w-4" />
                        </a>
                    </div>
                </div>

                <aside class="lg:sticky lg:top-24 lg:self-start">
                    <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-lg shadow-slate-900/5 sm:p-7">
                        <p class="text-xs font-semibold uppercase tracking-[0.16em] text-[#254EDB]">Ajukan sewa</p>
                        <p class="mt-2 flex items-end gap-1">
                            <span class="text-3xl font-bold tracking-tight text-[#0F172A] tabular-nums">{{ rupiah($room->price_monthly) }}</span>
                            <span class="pb-1 text-xs font-medium text-slate-500">/ bulan</span>
                        </p>

                        @if ($isAvailable)
                            <form method="POST" action="{{ route('bookings.store') }}" class="mt-5 space-y-3.5">
                                @csrf
                                <input type="hidden" name="room_id" value="{{ $room->id }}">
                                @error('room_id')
                                    <p class="rounded-lg bg-red-50 px-3 py-2 text-xs font-medium text-red-600">{{ $message }}</p>
                                @enderror

                                <div>
                                    <label for="name" class="block text-xs font-semibold text-slate-700">Nama lengkap</label>
                                    <input id="name" type="text" name="name" value="{{ old('name') }}" required class="mt-1 block w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                                    @error('name')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                                </div>

                                <div>
                                    <label for="email" class="block text-xs font-semibold text-slate-700">Email</label>
                                    <input id="email" type="email" name="email" value="{{ old('email') }}" required class="mt-1 block w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                                    @error('email')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                                </div>

                                <div>
                                    <label for="phone" class="block text-xs font-semibold text-slate-700">No. WhatsApp / HP</label>
                                    <input id="phone" type="text" name="phone" value="{{ old('phone') }}" required placeholder="08xxxxxxxxxx" class="mt-1 block w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                                    @error('phone')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                                </div>

                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label for="move_in_date" class="block text-xs font-semibold text-slate-700">Tanggal masuk</label>
                                        <input id="move_in_date" type="date" name="move_in_date" value="{{ old('move_in_date', now()->toDateString()) }}" min="{{ now()->toDateString() }}" required class="mt-1 block w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm">
                                        @error('move_in_date')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                                    </div>
                                    <div>
                                        <label for="duration_months" class="block text-xs font-semibold text-slate-700">Durasi (bulan)</label>
                                        <input id="duration_months" type="number" name="duration_months" value="{{ old('duration_months', 1) }}" min="1" max="24" required class="mt-1 block w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm">
                                        @error('duration_months')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                                    </div>
                                </div>

                                <div>
                                    <label for="notes" class="block text-xs font-semibold text-slate-700">Catatan (opsional)</label>
                                    <textarea id="notes" name="notes" rows="2" class="mt-1 block w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm" placeholder="Contoh: ingin survei lokasi besok sore">{{ old('notes') }}</textarea>
                                </div>

                                <button type="submit" class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-[#254EDB] px-5 py-3 text-sm font-semibold text-white shadow-sm shadow-[#254EDB]/25 transition-colors hover:bg-[#1E40AF]">
                                    <x-ui.icon name="calendar" class="h-4 w-4" />
                                    Ajukan Booking
                                </button>
                            </form>

                            <a href="{{ wa_booking_url($room) }}" target="_blank" rel="noopener" class="mt-3 inline-flex w-full items-center justify-center gap-2 rounded-xl border border-slate-200 bg-white px-5 py-3 text-sm font-semibold text-slate-700 transition-colors hover:bg-slate-50">
                                <x-ui.icon name="whatsapp" class="h-4 w-4 text-emerald-600" />
                                Tanya via WhatsApp
                            </a>
                        @else
                            <div class="mt-5 rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm leading-relaxed text-slate-600">
                                Kamar ini sedang {{ strtolower($statusLabels[$room->status] ?? 'tidak tersedia') }}. Hubungi pengelola untuk informasi ketersediaan berikutnya.
                            </div>
                            <a href="{{ site_whatsapp_url('Halo, saya ingin menanyakan ketersediaan kamar '.$room->room_number.' di '.$room->property->name.'.') }}" target="_blank" rel="noopener" class="mt-3 inline-flex w-full items-center justify-center gap-2 rounded-xl bg-[#254EDB] px-5 py-3 text-sm font-semibold text-white transition-colors hover:bg-[#1E40AF]">
                                <x-ui.icon name="whatsapp" class="h-4 w-4" />
                                Hubungi Pengelola
                            </a>
                        @endif

                        <p class="mt-4 text-center text-[11px] leading-relaxed text-slate-400">Data Anda hanya digunakan untuk memproses pengajuan booking.</p>
                    </div>
                </aside>
            </div>
        </div>
    </section>

    @if ($relatedRooms->isNotEmpty())
        <section class="border-t border-slate-100 bg-white py-16 sm:py-20">
            <div class="mx-auto max-w-7xl px-5 sm:px-8">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-[0.18em] text-[#254EDB]">Pilihan lain</p>
                        <h2 class="mt-2 text-2xl font-bold tracking-tight text-[#0F172A] sm:text-3xl">Kamar lain yang tersedia</h2>
                    </div>
                    <a href="{{ route('home') }}#kamar" class="text-sm font-semibold text-[#254EDB] transition-colors hover:text-[#1E40AF]">Lihat semua kamar &rarr;</a>
                </div>

                <div class="mt-8 grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($relatedRooms as $related)
                        @php
                            $relatedPhoto = $related->allPhotoPaths()[0] ?? null;
                        @endphp
                        <a href="{{ route('rooms.show', $related) }}" class="group overflow-hidden rounded-2xl border border-slate-200 bg-white transition-all duration-300 hover:-translate-y-0.5 hover:border-slate-300 hover:shadow-xl hover:shadow-slate-900/5">
                            <div class="aspect-[4/3] overflow-hidden bg-slate-100">
                                @if ($relatedPhoto)
                                    <img src="{{ asset('storage/'.$relatedPhoto) }}" alt="Foto Kamar {{ $related->room_number }}" class="h-full w-full object-cover transition-transform duration-500 group-hover:scale-[1.03]" loading="lazy">
                                @else
                                    <div class="flex h-full items-center justify-center bg-gradient-to-br from-slate-100 to-slate-200 text-slate-400">
                                        <x-ui.icon name="camera" class="h-7 w-7" />
                                    </div>
                                @endif
                            </div>
                            <div class="p-5">
                                <div class="flex items-center justify-between gap-3">
                                    <h3 class="text-base font-bold text-[#0F172A]">Kamar {{ $related->room_number }}</h3>
                                    <span class="rounded-md border border-slate-200 px-2 py-0.5 text-[11px] font-medium text-slate-600">{{ $related->type }}</span>
                                </div>
                                <p class="mt-1.5 text-xs text-slate-500">{{ $related->property->name }}</p>
                                <p class="mt-3 text-lg font-bold text-[#0F172A] tabular-nums">{{ rupiah($related->price_monthly) }} <span class="text-xs font-medium text-slate-500">/ bulan</span></p>
                            </div>
                        </a>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    <section class="border-t border-slate-100 bg-[#F8FAFC] py-16 sm:py-20">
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
