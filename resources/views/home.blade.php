<!DOCTYPE html>
<html lang="id" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#254EDB">
    <meta name="description" content="Temukan kamar kost dan kontrakan modern siap huni dengan fasilitas lengkap, harga transparan, dan booking langsung via WhatsApp.">
    <title>{{ config('app.name', 'Kos/Kontrakan') }} &mdash; Hunian Modern Siap Huni</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>[x-cloak]{display:none !important;}</style>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-white font-sans text-[#0F172A] antialiased">
@php
    $properties = $rooms->pluck('property')->unique('id')->values();
    $roomTypes = $rooms->pluck('type')->unique()->sort()->values();
    $startingPrice = $rooms->min('price_monthly');
    $brandName = config('app.name', 'Kos/Kontrakan');
    $dashboardUrl = auth()->check()
        ? (auth()->user()->isAdmin() ? route('admin.dashboard') : route('tenant.dashboard'))
        : null;

    // Fallback foto arsitektur modern (Unsplash) jika kamar belum memiliki foto sendiri.
    $roomPhotos = [
        'https://images.unsplash.com/photo-1615874959474-d609969a20ed?auto=format&fit=crop&w=1200&q=80',
        'https://images.unsplash.com/photo-1505693416388-ac5ce068fe85?auto=format&fit=crop&w=1200&q=80',
        'https://images.unsplash.com/photo-1616594039964-ae9021a400a0?auto=format&fit=crop&w=1200&q=80',
        'https://images.unsplash.com/photo-1540518614846-7eded433c457?auto=format&fit=crop&w=1200&q=80',
        'https://images.unsplash.com/photo-1600607687939-ce8a6c25118c?auto=format&fit=crop&w=1200&q=80',
        'https://images.unsplash.com/photo-1616486338812-3dadae4b4ace?auto=format&fit=crop&w=1200&q=80',
    ];

    $roomIndex = $rooms->map(function ($room) {
        return [
            'category' => str_contains(strtolower($room->type), 'kontrakan') ? 'Kontrakan' : 'Kost',
            'propertyId' => $room->property_id,
            'type' => $room->type,
            'price' => (float) $room->price_monthly,
        ];
    })->values();

    $priceOptions = [1500000, 2000000, 2500000, 3000000, 5000000];

    $benefits = [
        ['icon' => 'shield-check', 'title' => 'Kamar Terkurasi', 'description' => 'Setiap unit melewati pemeriksaan kebersihan, keamanan, dan kelengkapan fasilitas sebelum siap dihuni.'],
        ['icon' => 'wallet', 'title' => 'Pembayaran Otomatis', 'description' => 'Tagihan bulanan tercatat rapi dan dapat dibayar online melalui QRIS atau virtual account tanpa antre.'],
        ['icon' => 'bolt', 'title' => 'Proses Cepat', 'description' => 'Pilih kamar, konfirmasi lewat WhatsApp, lalu jadwalkan survei. Semua selesai dalam hitungan hari.'],
    ];

    $faqs = [
        ['q' => 'Apakah semua kamar yang tampil di katalog masih kosong?', 'a' => 'Ya. Katalog hanya menampilkan kamar dengan status tersedia secara real-time, sehingga Anda tidak perlu menanyakan kamar yang sudah terisi.'],
        ['q' => 'Bagaimana cara melakukan booking atau survei lokasi?', 'a' => 'Klik tombol Booking via WA pada kamar yang Anda minati. Anda akan langsung terhubung dengan pengelola melalui pesan WhatsApp yang sudah berisi nomor kamar, tipe, dan harga sewa.'],
        ['q' => 'Bagaimana sistem pembayaran sewa bulanan setelah menjadi penghuni?', 'a' => 'Penghuni mendapatkan akses ke Portal Penghuni untuk melihat rincian tagihan bulanan dan membayarnya secara praktis melalui Midtrans (QRIS atau Virtual Account).'],
        ['q' => 'Apakah harga sewa sudah termasuk listrik dan air?', 'a' => 'Harga sewa yang tertera adalah harga dasar bulanan. Rincian pemakaian listrik dan air akan ditampilkan secara transparan pada tagihan di Portal Penghuni.'],
        ['q' => 'Apakah bisa melaporkan kerusakan fasilitas kamar?', 'a' => 'Tentu. Melalui Portal Penghuni, Anda dapat mengirim laporan kerusakan beserta foto agar segera ditindaklanjuti oleh tim pengelola.'],
    ];
@endphp

<script>
    window.homeData = @json($roomIndex);
</script>

<div x-data="{
    category: 'Semua',
    propertyId: '',
    type: '',
    maxPrice: '',
    openFaq: 0,
    mobileOpen: false,
    bookingOpen: {{ $errors->has('room_id') || $errors->has('name') || $errors->has('email') || $errors->has('phone') || $errors->has('move_in_date') ? 'true' : 'false' }},
    bookingRoomId: '{{ old('room_id', '') }}',
    bookingRoomLabel: '{{ old('room_id') ? 'Kamar terpilih' : '' }}',
    openBooking(id, label) {
        this.bookingRoomId = String(id);
        this.bookingRoomLabel = label;
        this.bookingOpen = true;
    },
    rooms: window.homeData || [],
    matches(room) {
        const categoryMatch = this.category === 'Semua' || room.category === this.category;
        const propertyMatch = !this.propertyId || String(room.propertyId) === String(this.propertyId);
        const typeMatch = !this.type || room.type === this.type;
        const priceMatch = !this.maxPrice || Number(room.price) <= Number(this.maxPrice);
        return categoryMatch && propertyMatch && typeMatch && priceMatch;
    },
    get visibleCount() {
        return this.rooms.filter((room) => this.matches(room)).length;
    },
    get activeFilters() {
        return this.category !== 'Semua' || this.propertyId !== '' || this.type !== '' || this.maxPrice !== '';
    },
    resetFilters() {
        this.category = 'Semua';
        this.propertyId = '';
        this.type = '';
        this.maxPrice = '';
    },
    goToCatalog() {
        const target = document.getElementById('kamar');
        if (target) {
            target.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    }
}">

    {{-- ============================================================
         1. TOP NAVBAR
    ============================================================ --}}
    <header class="sticky top-0 z-50 border-b border-slate-100 bg-white/90 backdrop-blur-md">
        <div class="mx-auto flex h-20 max-w-7xl items-center justify-between gap-4 px-5 sm:px-8 lg:grid lg:grid-cols-3">
            <nav class="hidden items-center gap-7 lg:flex" aria-label="Navigasi utama">
                <a href="#beranda" class="text-sm font-semibold text-[#0F172A] transition-colors hover:text-[#254EDB]">Beranda</a>
                <a href="#kamar" class="text-sm font-medium text-slate-500 transition-colors hover:text-[#254EDB]">Kamar</a>
                <a href="{{ route('bookings.status') }}" class="text-sm font-medium text-slate-500 transition-colors hover:text-[#254EDB]">Cek Booking</a>
                <a href="#keunggulan" class="text-sm font-medium text-slate-500 transition-colors hover:text-[#254EDB]">Keunggulan</a>
                <a href="#faq" class="text-sm font-medium text-slate-500 transition-colors hover:text-[#254EDB]">FAQ</a>
            </nav>

            <div class="flex items-center justify-start lg:justify-center">
                <a href="{{ route('home') }}" class="inline-flex items-center gap-2.5" aria-label="Beranda {{ $brandName }}">
                    <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-[#254EDB] text-white shadow-sm shadow-[#254EDB]/30">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="h-5 w-5" aria-hidden="true">
                            <path d="M3 10.5 12 3l9 7.5" />
                            <path d="M5.5 9.5V20a1 1 0 0 0 1 1h11a1 1 0 0 0 1-1V9.5" />
                            <path d="M10 21v-5.5a1 1 0 0 1 1-1h2a1 1 0 0 1 1 1V21" />
                        </svg>
                    </span>
                    <span class="flex flex-col leading-none">
                        <span class="max-w-[10rem] truncate text-sm font-bold tracking-tight text-[#0F172A] sm:max-w-none">{{ $brandName }}</span>
                        <span class="mt-1 text-[10px] font-semibold uppercase tracking-[0.18em] text-slate-400">Hunian Modern</span>
                    </span>
                </a>
            </div>

            <div class="hidden items-center justify-end gap-1.5 lg:flex">
                @auth
                    <span class="mr-1 hidden max-w-[9rem] truncate text-xs font-medium text-slate-400 xl:inline">
                        Halo, {{ \Illuminate\Support\Str::of(auth()->user()->name)->explode(' ')->first() }}
                    </span>
                    <a href="{{ $dashboardUrl }}" class="inline-flex items-center gap-2 rounded-lg bg-[#254EDB] px-4 py-2.5 text-sm font-semibold text-white shadow-sm shadow-[#254EDB]/25 transition-colors hover:bg-[#1E40AF]">
                        Dashboard
                        <x-ui.icon name="arrow-up-right" class="h-4 w-4" />
                    </a>
                @else
                    <a href="{{ route('login') }}" class="rounded-lg px-3.5 py-2.5 text-sm font-semibold text-slate-600 transition-colors hover:bg-slate-50 hover:text-[#0F172A]">Masuk</a>
                    @if (Route::has('register'))
                        <a href="{{ route('register') }}" class="inline-flex items-center rounded-lg bg-[#254EDB] px-4 py-2.5 text-sm font-semibold text-white shadow-sm shadow-[#254EDB]/25 transition-colors hover:bg-[#1E40AF]">Daftar</a>
                    @endif
                @endauth
            </div>

            <button
                type="button"
                @click="mobileOpen = !mobileOpen"
                class="inline-flex h-10 w-10 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition-colors hover:bg-slate-50 lg:hidden"
                :aria-expanded="mobileOpen"
                aria-label="Buka menu navigasi"
            >
                <x-ui.icon name="menu" class="h-5 w-5" x-show="!mobileOpen" />
                <x-ui.icon name="close" class="h-5 w-5" x-show="mobileOpen" />
            </button>
        </div>

        <div x-show="mobileOpen" x-cloak x-transition.opacity.duration.150ms class="border-t border-slate-100 bg-white lg:hidden">
            <nav class="mx-auto flex max-w-7xl flex-col px-5 py-3 sm:px-8" aria-label="Navigasi mobile">
                <a href="#beranda" @click="mobileOpen = false" class="rounded-lg px-3 py-2.5 text-sm font-semibold text-[#0F172A] hover:bg-slate-50">Beranda</a>
                <a href="#kamar" @click="mobileOpen = false" class="rounded-lg px-3 py-2.5 text-sm font-medium text-slate-600 hover:bg-slate-50">Kamar</a>
                <a href="{{ route('bookings.status') }}" @click="mobileOpen = false" class="rounded-lg px-3 py-2.5 text-sm font-medium text-slate-600 hover:bg-slate-50">Cek Booking</a>
                <a href="#keunggulan" @click="mobileOpen = false" class="rounded-lg px-3 py-2.5 text-sm font-medium text-slate-600 hover:bg-slate-50">Keunggulan</a>
                <a href="#faq" @click="mobileOpen = false" class="rounded-lg px-3 py-2.5 text-sm font-medium text-slate-600 hover:bg-slate-50">FAQ</a>

                <div class="mt-3 flex items-center gap-2 border-t border-slate-100 pt-4">
                    @auth
                        <a href="{{ $dashboardUrl }}" class="inline-flex flex-1 items-center justify-center gap-2 rounded-lg bg-[#254EDB] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#1E40AF]">
                            Dashboard
                            <x-ui.icon name="arrow-up-right" class="h-4 w-4" />
                        </a>
                    @else
                        <a href="{{ route('login') }}" class="inline-flex flex-1 items-center justify-center rounded-lg border border-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Masuk</a>
                        @if (Route::has('register'))
                            <a href="{{ route('register') }}" class="inline-flex flex-1 items-center justify-center rounded-lg bg-[#254EDB] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#1E40AF]">Daftar</a>
                        @endif
                    @endauth
                </div>
            </nav>
        </div>
    </header>

    <main>
        {{-- ============================================================
             2. HERO + FLOATING FILTER BAR
        ============================================================ --}}
        <section id="beranda" class="relative scroll-mt-24 overflow-hidden bg-gradient-to-b from-sky-100/80 via-sky-50/40 to-white">
            <div class="pointer-events-none absolute -left-32 top-10 h-72 w-72 rounded-full bg-sky-200/40 blur-3xl"></div>
            <div class="pointer-events-none absolute -right-24 top-40 h-80 w-80 rounded-full bg-blue-100/50 blur-3xl"></div>

            <div class="relative mx-auto max-w-7xl px-5 pb-8 pt-12 sm:px-8 sm:pt-16">
                <div class="grid gap-6 md:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)] md:items-end">
                    <div>
                        <span class="inline-flex items-center gap-2 rounded-full border border-[#254EDB]/10 bg-white/70 px-3.5 py-1.5 text-[11px] font-semibold uppercase tracking-[0.16em] text-[#254EDB] backdrop-blur">
                            <span class="h-1.5 w-1.5 rounded-full bg-[#254EDB]"></span>
                            Properti Modern Terkurasi
                        </span>
                        <h1 class="mt-5 max-w-3xl text-4xl font-bold leading-[1.08] tracking-tight text-[#0F172A] sm:text-5xl md:text-6xl">
                            Temukan Kamar Kost yang Terasa Seperti Rumah.
                        </h1>
                    </div>
                    <p class="max-w-md text-sm leading-relaxed text-slate-500 sm:text-base md:justify-self-end md:pb-2">
                        Dari kamar minimalis hingga unit eksklusif, pilih hunian dengan fasilitas lengkap, harga sewa bulanan yang transparan, dan proses booking langsung via WhatsApp.
                    </p>
                </div>

                <div class="relative mt-9 sm:mt-12">
                    <div class="relative overflow-hidden rounded-3xl shadow-xl shadow-slate-900/10">
                        <img
                            src="https://images.unsplash.com/photo-1512917774080-9991f1c4c750?auto=format&fit=crop&w=1800&q=80"
                            alt="Bangunan kost modern dengan fasad putih bersih dan area terbuka"
                            class="h-[320px] w-full object-cover sm:h-[420px] lg:h-[500px]"
                            fetchpriority="high"
                        >
                        <div class="absolute inset-0 bg-gradient-to-t from-slate-900/45 via-slate-900/5 to-transparent"></div>

                        <div class="absolute left-5 top-5 inline-flex items-center gap-2 rounded-full border border-white/60 bg-white/95 px-3.5 py-1.5 text-xs font-semibold text-[#0F172A] shadow-sm backdrop-blur sm:left-6 sm:top-6">
                            <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                            {{ $rooms->count() }} Kamar Tersedia &middot; {{ $properties->count() }} Properti
                        </div>
                    </div>

                    <div class="relative z-10 mx-auto -mt-20 max-w-5xl px-1 sm:-mt-24 sm:px-6">
                        <div class="mb-3 flex flex-wrap items-center gap-2">
                            @foreach (['Semua', 'Kost', 'Kontrakan'] as $tab)
                                <button
                                    type="button"
                                    @click="category = '{{ $tab }}'"
                                    :class="category === '{{ $tab }}'
                                        ? 'border-[#254EDB] bg-[#254EDB] text-white shadow-lg shadow-[#254EDB]/30'
                                        : 'border-white/70 bg-white/90 text-slate-600 shadow-sm backdrop-blur hover:bg-white hover:text-[#0F172A]'"
                                    class="rounded-full border px-4 py-2 text-xs font-semibold transition-all duration-150"
                                >
                                    {{ $tab }}
                                </button>
                            @endforeach
                        </div>

                        <form @submit.prevent="goToCatalog()" class="rounded-2xl border border-slate-100 bg-white p-4 shadow-lg shadow-slate-900/5 sm:p-5">
                            <div class="grid gap-4 md:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)_minmax(0,1fr)_auto] md:items-end">
                                <div>
                                    <label for="filter-property" class="mb-1.5 block text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Pilih Properti / Lokasi</label>
                                    <div class="relative">
                                        <select id="filter-property" x-model="propertyId" class="w-full appearance-none rounded-xl border border-slate-200 bg-slate-50/70 py-3 pl-3.5 pr-9 text-sm font-medium text-[#0F172A] outline-none transition focus:border-[#254EDB] focus:bg-white focus:ring-2 focus:ring-[#254EDB]/15">
                                            <option value="">Semua properti</option>
                                            @foreach ($properties as $property)
                                                <option value="{{ $property->id }}">{{ $property->name }}</option>
                                            @endforeach
                                        </select>
                                        <x-ui.icon name="chevron-down" class="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                    </div>
                                </div>

                                <div>
                                    <label for="filter-type" class="mb-1.5 block text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Tipe Kamar</label>
                                    <div class="relative">
                                        <select id="filter-type" x-model="type" class="w-full appearance-none rounded-xl border border-slate-200 bg-slate-50/70 py-3 pl-3.5 pr-9 text-sm font-medium text-[#0F172A] outline-none transition focus:border-[#254EDB] focus:bg-white focus:ring-2 focus:ring-[#254EDB]/15">
                                            <option value="">Semua tipe</option>
                                            @foreach ($roomTypes as $roomType)
                                                <option value="{{ $roomType }}">{{ $roomType }}</option>
                                            @endforeach
                                        </select>
                                        <x-ui.icon name="chevron-down" class="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                    </div>
                                </div>

                                <div>
                                    <label for="filter-price" class="mb-1.5 block text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Harga Maksimal</label>
                                    <div class="relative">
                                        <select id="filter-price" x-model="maxPrice" class="w-full appearance-none rounded-xl border border-slate-200 bg-slate-50/70 py-3 pl-3.5 pr-9 text-sm font-medium text-[#0F172A] outline-none transition focus:border-[#254EDB] focus:bg-white focus:ring-2 focus:ring-[#254EDB]/15">
                                            <option value="">Semua harga</option>
                                            @foreach ($priceOptions as $price)
                                                <option value="{{ $price }}">&le; {{ rupiah($price) }}</option>
                                            @endforeach
                                        </select>
                                        <x-ui.icon name="chevron-down" class="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                    </div>
                                </div>

                                <button type="submit" class="inline-flex h-[46px] w-full items-center justify-center gap-2 rounded-xl bg-[#254EDB] px-6 text-sm font-semibold text-white shadow-lg shadow-[#254EDB]/25 transition-colors hover:bg-[#1E40AF] md:w-auto">
                                    <x-ui.icon name="search" class="h-4 w-4" />
                                    Cari Kamar
                                </button>
                            </div>

                            <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-3.5">
                                <p class="text-xs font-medium text-slate-500">
                                    @if ($startingPrice)
                                        Harga mulai <span class="font-semibold text-[#0F172A]">{{ rupiah($startingPrice) }}</span> / bulan
                                    @else
                                        Harga sewa transparan tanpa biaya tersembunyi
                                    @endif
                                </p>
                                <button type="button" @click="resetFilters()" x-show="activeFilters" x-cloak class="text-xs font-semibold text-[#254EDB] transition-colors hover:text-[#1E40AF]">
                                    Reset filter
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </section>

        {{-- ============================================================
             3. KEUNGGULAN
        ============================================================ --}}
        <section id="keunggulan" class="scroll-mt-24 bg-white py-20 sm:py-24">
            <div class="mx-auto max-w-7xl px-5 sm:px-8">
                <div class="grid gap-4 md:grid-cols-2 md:items-end">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-[0.18em] text-[#254EDB]">Keunggulan</p>
                        <h2 class="mt-3 text-3xl font-bold tracking-tight text-[#0F172A] sm:text-4xl">Mengapa Memilih Kami?</h2>
                    </div>
                    <p class="max-w-md text-sm leading-relaxed text-slate-500 md:justify-self-end md:text-right">
                        Kejelasan informasi kamar, fasilitas yang terawat, dan pengelolaan sewa bulanan yang tertata rapi untuk kenyamanan Anda.
                    </p>
                </div>

                <div class="mt-12 grid grid-cols-1 gap-6 md:grid-cols-3">
                    @foreach ($benefits as $benefit)
                        <div class="group rounded-2xl bg-[#F8FAFC] p-6 ring-1 ring-slate-100 transition-all duration-300 hover:-translate-y-1 hover:bg-white hover:shadow-xl hover:shadow-slate-900/5 hover:ring-slate-200 sm:p-7">
                            <div class="flex items-center justify-between">
                                <div class="grid h-12 w-12 place-items-center rounded-2xl bg-white text-[#254EDB] shadow-sm ring-1 ring-slate-200/60">
                                    <x-ui.icon :name="$benefit['icon']" class="h-5 w-5" />
                                </div>
                                <span class="text-xs font-bold tracking-[0.2em] text-slate-300">0{{ $loop->iteration }}</span>
                            </div>
                            <h3 class="mt-6 text-lg font-bold tracking-tight text-[#0F172A]">{{ $benefit['title'] }}</h3>
                            <p class="mt-2 text-sm leading-relaxed text-slate-500">{{ $benefit['description'] }}</p>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- ============================================================
             4. KATALOG KAMAR
        ============================================================ --}}
        <section id="kamar" class="scroll-mt-24 bg-[#F8FAFC] py-20 sm:py-24">
            <div class="mx-auto max-w-7xl px-5 sm:px-8">
                <div class="flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-[0.18em] text-[#254EDB]">Katalog Kamar</p>
                        <h2 class="mt-3 text-3xl font-bold tracking-tight text-[#0F172A] sm:text-4xl">Kamar Tersedia Untukmu</h2>
                    </div>
                    <div class="flex items-center gap-3 text-sm text-slate-500">
                        <span class="hidden h-px w-10 bg-slate-300 sm:block"></span>
                        <p>
                            <span class="font-semibold text-[#0F172A]" x-text="visibleCount">{{ $rooms->count() }}</span>
                            dari {{ $rooms->count() }} kamar
                        </p>
                    </div>
                </div>

                @if ($rooms->isEmpty())
                    <div class="mt-12 flex flex-col items-center justify-center rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-16 text-center">
                        <div class="grid h-12 w-12 place-items-center rounded-full bg-slate-100 text-slate-400">
                            <x-ui.icon name="door" class="h-5 w-5" />
                        </div>
                        <h3 class="mt-4 text-base font-semibold text-[#0F172A]">Belum ada kamar tersedia</h3>
                        <p class="mt-1.5 max-w-sm text-sm leading-relaxed text-slate-500">Katalog sedang diperbarui. Silakan cek kembali beberapa hari lagi atau hubungi pengelola langsung.</p>
                    </div>
                @else
                    <div class="mt-12 grid grid-cols-1 gap-8 md:grid-cols-2">
                        @foreach ($rooms as $room)
                            @php
                                $facilities = $room->facilities ?? [];
                                $category = str_contains(strtolower($room->type), 'kontrakan') ? 'Kontrakan' : 'Kost';
                            @endphp

                            <article
                                x-show="matches({
                                    category: '{{ $category }}',
                                    propertyId: {{ $room->property_id }},
                                    type: '{{ $room->type }}',
                                    price: {{ (float) $room->price_monthly }}
                                })"
                                x-transition.opacity.duration.200ms
                                class="group flex flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white transition-all duration-300 hover:-translate-y-0.5 hover:border-slate-300 hover:shadow-xl hover:shadow-slate-900/5"
                            >
                                @php
                                    $galleryUrls = collect($room->allPhotoPaths())
                                        ->map(fn ($path) => asset('storage/'.$path))
                                        ->values()
                                        ->all();
                                    if ($galleryUrls === []) {
                                        $galleryUrls = [$roomPhotos[$loop->index % count($roomPhotos)]];
                                    }
                                @endphp
                                <div class="relative aspect-[4/3] overflow-hidden bg-slate-100" x-data="{ slide: 0, slides: @js($galleryUrls) }">
                                    <img
                                        src="{{ $galleryUrls[0] }}"
                                        :src="slides[slide]"
                                        alt="Foto kamar {{ $room->room_number }} di {{ $room->property->name }}"
                                        class="h-full w-full object-cover transition-transform duration-500 group-hover:scale-[1.03]"
                                        loading="lazy"
                                    >
                                    <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-slate-900/30 via-transparent to-transparent"></div>

                                    <template x-if="slides.length > 1">
                                        <div>
                                            <button type="button" @click.stop="slide = (slide - 1 + slides.length) % slides.length" class="absolute left-3 top-1/2 -translate-y-1/2 rounded-full bg-white/85 px-2 py-1 text-xs font-bold text-slate-800 shadow hover:bg-white" aria-label="Foto sebelumnya">&lsaquo;</button>
                                            <button type="button" @click.stop="slide = (slide + 1) % slides.length" class="absolute right-3 top-1/2 -translate-y-1/2 rounded-full bg-white/85 px-2 py-1 text-xs font-bold text-slate-800 shadow hover:bg-white" aria-label="Foto berikutnya">&rsaquo;</button>
                                            <span class="absolute bottom-4 right-4 rounded-md bg-slate-900/70 px-2 py-0.5 text-[11px] font-medium text-white tabular-nums" x-text="`${slide + 1}/${slides.length}`"></span>
                                        </div>
                                    </template>

                                    <span class="absolute bottom-4 left-4 inline-flex items-center gap-1.5 rounded-md bg-[#254EDB] px-3 py-1 text-xs font-semibold text-white shadow-sm">
                                        Tersedia
                                    </span>

                                    <span class="absolute right-4 top-4 rounded-md border border-white/50 bg-white/90 px-3 py-1 text-xs font-semibold text-slate-700 backdrop-blur-sm">
                                        {{ $room->type }}
                                    </span>
                                </div>

                                <div class="flex flex-1 flex-col p-6 sm:p-7">
                                    <h3 class="text-xl font-bold tracking-tight text-[#0F172A]">Kamar {{ $room->room_number }}</h3>
                                    <p class="mt-1.5 flex items-start gap-1.5 text-sm text-slate-500">
                                        <x-ui.icon name="map-pin" class="mt-0.5 h-4 w-4 shrink-0 text-slate-400" />
                                        <span>{{ $room->property->name }} &middot; {{ $room->property->address }}</span>
                                    </p>

                                    <div class="mt-5 flex flex-wrap gap-2">
                                        @forelse (array_slice($facilities, 0, 4) as $facility)
                                            <span class="rounded-md border border-slate-200 px-2.5 py-1 text-xs font-medium text-slate-600">{{ $facility }}</span>
                                        @empty
                                            <span class="rounded-md border border-slate-200 px-2.5 py-1 text-xs font-medium text-slate-400">Fasilitas standar</span>
                                        @endforelse
                                        @if (count($facilities) > 4)
                                            <span class="rounded-md border border-slate-200 px-2.5 py-1 text-xs font-medium text-slate-500">+{{ count($facilities) - 4 }}</span>
                                        @endif
                                    </div>

                                    <div class="mt-auto pt-6">
                                        <div class="flex flex-col gap-4 border-t border-slate-100 pt-5 sm:flex-row sm:items-end sm:justify-between">
                                            <div class="inline-flex items-center gap-2 text-sm font-medium text-slate-600">
                                                <span class="relative flex h-2 w-2">
                                                    <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-70"></span>
                                                    <span class="relative inline-flex h-2 w-2 rounded-full bg-emerald-500"></span>
                                                </span>
                                                Status: Tersedia
                                            </div>

                                            <div class="flex flex-wrap items-center gap-3 sm:justify-end">
                                                <div class="mr-1">
                                                    <p class="text-xl font-bold tracking-tight text-[#0F172A] tabular-nums">
                                                        {{ rupiah($room->price_monthly) }}
                                                        <span class="text-xs font-medium text-slate-500">/ bulan</span>
                                                    </p>
                                                </div>

                                                <button
                                                    type="button"
                                                    @click="openBooking({{ $room->id }}, 'Kamar {{ $room->room_number }} · {{ $room->property->name }}')"
                                                    class="inline-flex items-center justify-center gap-2 rounded-lg bg-[#254EDB] px-4 py-2.5 text-sm font-semibold text-white shadow-sm shadow-[#254EDB]/25 transition-colors hover:bg-[#1E40AF]"
                                                >
                                                    Ajukan Booking
                                                </button>

                                                <a href="{{ wa_booking_url($room) }}" target="_blank" rel="noopener" class="inline-flex items-center justify-center gap-2 rounded-lg border border-slate-200 bg-white px-3.5 py-2.5 text-sm font-semibold text-slate-700 transition-colors hover:bg-slate-50">
                                                    <x-ui.icon name="whatsapp" class="h-4 w-4 text-emerald-600" />
                                                    WA
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </article>
                        @endforeach
                    </div>

                    <div x-show="visibleCount === 0" x-cloak class="mt-10 rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-16 text-center">
                        <div class="mx-auto grid h-12 w-12 place-items-center rounded-full bg-slate-100 text-slate-400">
                            <x-ui.icon name="search" class="h-5 w-5" />
                        </div>
                        <h3 class="mt-4 text-base font-semibold text-[#0F172A]">Kamar tidak ditemukan</h3>
                        <p class="mx-auto mt-1.5 max-w-sm text-sm leading-relaxed text-slate-500">Coba ubah lokasi, tipe kamar, atau batas harga untuk melihat pilihan kamar lainnya.</p>
                        <button type="button" @click="resetFilters()" class="mt-5 inline-flex items-center gap-2 rounded-lg bg-[#254EDB] px-4 py-2.5 text-xs font-semibold text-white transition-colors hover:bg-[#1E40AF]">
                            Reset filter
                        </button>
                    </div>

                    <div class="mt-10 flex justify-center" x-show="activeFilters" x-cloak>
                        <button type="button" @click="resetFilters()" class="inline-flex items-center gap-2 text-xs font-semibold text-slate-500 transition-colors hover:text-[#254EDB]">
                            <x-ui.icon name="close" class="h-3.5 w-3.5" />
                            Reset semua filter pencarian
                        </button>
                    </div>
                @endif
            </div>
        </section>

        {{-- ============================================================
             5. TENTANG KAMI
        ============================================================ --}}
        <section id="tentang" class="scroll-mt-24 bg-white py-20 sm:py-24">
            <div class="mx-auto max-w-7xl px-5 sm:px-8">
                <div class="grid gap-12 md:grid-cols-2 md:items-center lg:gap-20">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-[0.18em] text-[#254EDB]">Tentang Kami</p>
                        <h2 class="mt-3 text-3xl font-bold tracking-tight text-[#0F172A] sm:text-4xl">
                            Lebih Dari Sekadar<br class="hidden sm:block"> Tempat Tinggal
                        </h2>
                        <p class="mt-5 text-sm leading-relaxed text-slate-500 sm:text-base">
                            Kami percaya hunian yang baik bukan hanya soal lokasi dan harga. {{ $brandName }} menghadirkan kamar yang bersih, fasilitas yang berfungsi dengan baik, serta pengelolaan yang transparan agar Anda bisa fokus pada hal-hal yang lebih penting.
                        </p>
                        <p class="mt-4 text-sm leading-relaxed text-slate-500 sm:text-base">
                            Setiap properti dikelola langsung oleh tim kami, mulai dari proses survei, kontrak sewa, pembayaran bulanan, hingga penanganan laporan kerusakan.
                        </p>

                        <ul class="mt-7 space-y-3">
                            <li class="flex items-start gap-3 text-sm text-slate-600">
                                <x-ui.icon name="check-circle" class="mt-0.5 h-5 w-5 shrink-0 text-[#254EDB]" />
                                Pengelolaan profesional dan responsif setiap hari.
                            </li>
                            <li class="flex items-start gap-3 text-sm text-slate-600">
                                <x-ui.icon name="check-circle" class="mt-0.5 h-5 w-5 shrink-0 text-[#254EDB]" />
                                Fasilitas terawat dengan jadwal kebersihan rutin.
                            </li>
                            <li class="flex items-start gap-3 text-sm text-slate-600">
                                <x-ui.icon name="check-circle" class="mt-0.5 h-5 w-5 shrink-0 text-[#254EDB]" />
                                Pembayaran dan tagihan tercatat secara digital.
                            </li>
                        </ul>

                        <a href="#keunggulan" class="mt-8 inline-flex items-center gap-2 rounded-lg bg-[#254EDB] px-5 py-3 text-sm font-semibold text-white shadow-sm shadow-[#254EDB]/25 transition-colors hover:bg-[#1E40AF]">
                            Selengkapnya
                            <x-ui.icon name="arrow-right" class="h-4 w-4" />
                        </a>
                    </div>

                    <div class="relative mx-auto w-full max-w-md md:max-w-none">
                        <div class="absolute -inset-3 rounded-3xl bg-[#F8FAFC] sm:-inset-4"></div>
                        <div class="relative">
                            <img
                                src="https://images.unsplash.com/photo-1545324418-cc1a3fa10c00?auto=format&fit=crop&w=1000&q=80"
                                alt="Bangunan kost modern dengan fasad vertikal dan jendela besar"
                                class="aspect-[4/5] w-full rounded-2xl object-cover shadow-xl shadow-slate-900/10"
                                loading="lazy"
                            >

                            <span class="absolute -left-3 top-10 inline-flex items-center gap-1.5 whitespace-nowrap rounded-full bg-[#254EDB] px-3 py-1.5 text-xs font-semibold text-white shadow-md shadow-[#254EDB]/30">
                                <x-ui.icon name="wifi" class="h-3.5 w-3.5" />
                                WiFi Cepat
                            </span>

                            <span class="absolute -right-3 top-1/2 inline-flex -translate-y-1/2 items-center gap-1.5 whitespace-nowrap rounded-full bg-[#254EDB] px-3 py-1.5 text-xs font-semibold text-white shadow-md shadow-[#254EDB]/30">
                                <x-ui.icon name="shield-check" class="h-3.5 w-3.5" />
                                Keamanan 24/7
                            </span>

                            <span class="absolute -left-2 bottom-10 inline-flex items-center gap-1.5 whitespace-nowrap rounded-full bg-[#254EDB] px-3 py-1.5 text-xs font-semibold text-white shadow-md shadow-[#254EDB]/30">
                                <x-ui.icon name="map-pin" class="h-3.5 w-3.5" />
                                Lokasi Strategis
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- ============================================================
             6. TESTIMONI + FAQ
        ============================================================ --}}
        <section id="testimoni" class="scroll-mt-24 border-t border-slate-100 bg-white py-20 sm:py-24">
            <div class="mx-auto max-w-7xl px-5 sm:px-8">
                <div class="grid gap-4 md:grid-cols-2 md:items-end">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-[0.18em] text-[#254EDB]">Testimoni</p>
                        <h2 class="mt-3 text-3xl font-bold tracking-tight text-[#0F172A] sm:text-4xl">Cerita dari Penghuni Kami</h2>
                    </div>
                    <p class="max-w-md text-sm leading-relaxed text-slate-500 md:justify-self-end md:text-right">
                        Pengalaman nyata mereka yang sudah menempati kamar dan merasakan langsung kenyamanan hunian kami.
                    </p>
                </div>

                <div class="mt-12 grid grid-cols-1 gap-6 md:grid-cols-3">
                    <figure class="group relative h-[420px] overflow-hidden rounded-2xl bg-slate-100">
                        <img
                            src="https://images.unsplash.com/photo-1494790108377-be9c29b29330?auto=format&fit=crop&w=900&q=80"
                            alt="Foto Nadia Putri, penghuni kost"
                            class="absolute inset-0 h-full w-full object-cover transition-transform duration-700 group-hover:scale-105"
                            loading="lazy"
                        >
                        <div class="absolute inset-x-0 bottom-0 h-3/4 bg-gradient-to-t from-white via-white/90 to-transparent"></div>
                        <figcaption class="relative flex h-full flex-col justify-end p-6">
                            <div class="flex gap-0.5 text-[#254EDB]">
                                @for ($i = 0; $i < 5; $i++)
                                    <x-ui.icon name="star" class="h-4 w-4 fill-current" />
                                @endfor
                            </div>
                            <blockquote class="mt-3 text-sm leading-relaxed text-slate-700">
                                &ldquo;Kamar bersih, fasilitas lengkap, dan proses booking-nya cepat. Seminggu setelah survei saya sudah bisa langsung pindah.&rdquo;
                            </blockquote>
                            <div class="mt-4">
                                <p class="text-sm font-bold text-[#254EDB]">Nadia Putri</p>
                                <p class="mt-0.5 text-xs text-slate-500">Penghuni {{ $properties->first()->name ?? 'Kost Melati' }}</p>
                            </div>
                        </figcaption>
                    </figure>

                    <figure class="group relative h-[420px] overflow-hidden rounded-2xl bg-slate-100">
                        <img
                            src="https://images.unsplash.com/photo-1500648767791-00dcc994a43e?auto=format&fit=crop&w=900&q=80"
                            alt="Foto Rizky Pratama, penghuni kost"
                            class="absolute inset-0 h-full w-full object-cover transition-transform duration-700 group-hover:scale-105"
                            loading="lazy"
                        >
                        <div class="absolute inset-x-0 bottom-0 h-3/4 bg-gradient-to-t from-white via-white/90 to-transparent"></div>
                        <figcaption class="relative flex h-full flex-col justify-end p-6">
                            <div class="flex gap-0.5 text-[#254EDB]">
                                @for ($i = 0; $i < 5; $i++)
                                    <x-ui.icon name="star" class="h-4 w-4 fill-current" />
                                @endfor
                            </div>
                            <blockquote class="mt-3 text-sm leading-relaxed text-slate-700">
                                &ldquo;Pembayaran bulanan lewat portal sangat praktis. Tagihan jelas, tidak perlu tanya-tanya lagi ke pengelola.&rdquo;
                            </blockquote>
                            <div class="mt-4">
                                <p class="text-sm font-bold text-[#254EDB]">Rizky Pratama</p>
                                <p class="mt-0.5 text-xs text-slate-500">Penghuni {{ $properties->first()->name ?? 'Kost Melati' }}</p>
                            </div>
                        </figcaption>
                    </figure>

                    <figure class="group relative h-[420px] overflow-hidden rounded-2xl bg-slate-100">
                        <img
                            src="https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=900&q=80"
                            alt="Foto Salsabila Rahma, penghuni kost"
                            class="absolute inset-0 h-full w-full object-cover transition-transform duration-700 group-hover:scale-105"
                            loading="lazy"
                        >
                        <div class="absolute inset-x-0 bottom-0 h-3/4 bg-gradient-to-t from-white via-white/90 to-transparent"></div>
                        <figcaption class="relative flex h-full flex-col justify-end p-6">
                            <div class="flex gap-0.5 text-[#254EDB]">
                                @for ($i = 0; $i < 5; $i++)
                                    <x-ui.icon name="star" class="h-4 w-4 fill-current" />
                                @endfor
                            </div>
                            <blockquote class="mt-3 text-sm leading-relaxed text-slate-700">
                                &ldquo;Lokasinya strategis dan keamanannya nyaman. Laporan kerusakan juga cepat ditindaklanjuti oleh tim.&rdquo;
                            </blockquote>
                            <div class="mt-4">
                                <p class="text-sm font-bold text-[#254EDB]">Salsabila Rahma</p>
                                <p class="mt-0.5 text-xs text-slate-500">Penghuni {{ $properties->first()->name ?? 'Kost Melati' }}</p>
                            </div>
                        </figcaption>
                    </figure>
                </div>

                <div id="faq" class="mt-20 scroll-mt-24 sm:mt-24">
                    <div class="mx-auto max-w-3xl">
                        <div class="text-center">
                            <p class="text-xs font-semibold uppercase tracking-[0.18em] text-[#254EDB]">FAQ</p>
                            <h2 class="mt-3 text-3xl font-bold tracking-tight text-[#0F172A] sm:text-4xl">Pertanyaan yang Sering Diajukan</h2>
                            <p class="mx-auto mt-3 max-w-lg text-sm leading-relaxed text-slate-500">
                                Belum menemukan jawaban yang Anda cari? Hubungi pengelola langsung melalui WhatsApp, kami siap membantu.
                            </p>
                        </div>

                        <div class="mt-10 divide-y divide-slate-200 overflow-hidden rounded-xl border border-slate-200 bg-[#F8FAFC]">
                            @foreach ($faqs as $index => $faq)
                                <div>
                                    <button
                                        type="button"
                                        @click="openFaq = openFaq === {{ $index }} ? -1 : {{ $index }}"
                                        class="flex w-full items-center justify-between gap-4 px-5 py-5 text-left sm:px-6"
                                        :aria-expanded="openFaq === {{ $index }}"
                                    >
                                        <span class="text-sm font-semibold text-[#0F172A] sm:text-[15px]">{{ $faq['q'] }}</span>
                                        <span
                                            class="grid h-8 w-8 shrink-0 place-items-center rounded-full border text-lg font-medium leading-none transition-colors duration-200"
                                            :class="openFaq === {{ $index }} ? 'border-[#254EDB] bg-[#254EDB] text-white' : 'border-slate-200 bg-white text-slate-500'"
                                            x-text="openFaq === {{ $index }} ? 'âˆ’' : '+'"
                                        >+</span>
                                    </button>
                                    <div x-show="openFaq === {{ $index }}" x-cloak x-transition.opacity.duration.200ms class="-mt-1 px-5 pb-5 text-sm leading-relaxed text-slate-600 sm:px-6">
                                        {{ $faq['a'] }}
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </main>

    {{-- ============================================================
         7. CTA + FOOTER (FULL WIDTH ROYAL BLUE)
    ============================================================ --}}
    <footer class="bg-[#254EDB] text-white">
        <div class="relative overflow-hidden">
            <div class="pointer-events-none absolute -right-24 -top-32 h-80 w-80 rounded-full bg-white/10 blur-2xl"></div>
            <div class="pointer-events-none absolute -left-20 bottom-0 h-72 w-72 rounded-full bg-[#1E40AF]/40 blur-3xl"></div>

            <div class="relative mx-auto max-w-4xl px-5 py-16 text-center sm:px-8 sm:py-20">
                <p class="text-xs font-semibold uppercase tracking-[0.2em] text-white/70">Mulai Hunian Barumu</p>
                <h2 class="mt-4 text-3xl font-bold tracking-tight text-white sm:text-4xl md:text-5xl">
                    Siap Menemukan Kamar Impianmu?
                </h2>
                <p class="mx-auto mt-4 max-w-xl text-sm leading-relaxed text-white/75 sm:text-base">
                    Jelajahi kamar yang tersedia, pilih sesuai kebutuhan, dan hubungi pengelola langsung untuk menjadwalkan survei.
                </p>
                <a href="#kamar" class="mt-8 inline-flex items-center gap-2 rounded-lg bg-white px-6 py-3.5 text-sm font-semibold text-[#254EDB] shadow-lg shadow-slate-900/10 transition-colors hover:bg-slate-100">
                    Lihat Kamar Tersedia
                    <x-ui.icon name="arrow-right" class="h-4 w-4" />
                </a>
            </div>
        </div>

        <div class="border-t border-white/15">
            <div class="mx-auto max-w-7xl px-5 py-14 sm:px-8">
                <div class="grid gap-10 sm:grid-cols-2 lg:grid-cols-[1.5fr_1fr_1fr_1fr]">
                    <div>
                        <a href="{{ route('home') }}" class="inline-flex items-center gap-2.5" aria-label="Beranda {{ $brandName }}">
                            <span class="grid h-10 w-10 place-items-center rounded-xl bg-white/15 text-white ring-1 ring-white/20">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="h-5 w-5" aria-hidden="true">
                                    <path d="M3 10.5 12 3l9 7.5" />
                                    <path d="M5.5 9.5V20a1 1 0 0 0 1 1h11a1 1 0 0 0 1-1V9.5" />
                                    <path d="M10 21v-5.5a1 1 0 0 1 1-1h2a1 1 0 0 1 1 1V21" />
                                </svg>
                            </span>
                            <span class="flex flex-col leading-none">
                                <span class="text-sm font-bold tracking-tight text-white">{{ $brandName }}</span>
                                <span class="mt-1 text-[10px] font-semibold uppercase tracking-[0.18em] text-white/70">Hunian Modern</span>
                            </span>
                        </a>
                        <p class="mt-5 max-w-xs text-sm leading-relaxed text-white/70">
                            Hunian kost dan kontrakan modern yang bersih, aman, dan dikelola secara profesional untuk kenyamanan setiap penghuni.
                        </p>
                        <div class="mt-6 flex items-center gap-2.5">
                            <a href="https://instagram.com" target="_blank" rel="noopener" aria-label="Instagram" class="grid h-9 w-9 place-items-center rounded-full border border-white/20 bg-white/10 text-white transition-colors hover:bg-white hover:text-[#254EDB]">
                                <x-ui.icon name="instagram" class="h-4 w-4" />
                            </a>
                            <a href="https://facebook.com" target="_blank" rel="noopener" aria-label="Facebook" class="grid h-9 w-9 place-items-center rounded-full border border-white/20 bg-white/10 text-white transition-colors hover:bg-white hover:text-[#254EDB]">
                                <x-ui.icon name="facebook" class="h-4 w-4" />
                            </a>
                            <a href="https://wa.me/{{ preg_replace('/\D+/', '', config('whatsapp.booking_number')) }}" target="_blank" rel="noopener" aria-label="WhatsApp" class="grid h-9 w-9 place-items-center rounded-full border border-white/20 bg-white/10 text-white transition-colors hover:bg-white hover:text-[#254EDB]">
                                <x-ui.icon name="whatsapp" class="h-4 w-4" />
                            </a>
                        </div>
                    </div>

                    <div>
                        <h3 class="text-xs font-semibold uppercase tracking-[0.18em] text-white/70">Navigasi</h3>
                        <ul class="mt-5 space-y-3 text-sm">
                            <li><a href="#beranda" class="text-white/80 transition-colors hover:text-white">Beranda</a></li>
                            <li><a href="#kamar" class="text-white/80 transition-colors hover:text-white">Kamar</a></li>
                            <li><a href="#keunggulan" class="text-white/80 transition-colors hover:text-white">Keunggulan</a></li>
                            <li><a href="#faq" class="text-white/80 transition-colors hover:text-white">FAQ</a></li>
                        </ul>
                    </div>

                    <div>
                        <h3 class="text-xs font-semibold uppercase tracking-[0.18em] text-white/70">Layanan</h3>
                        <ul class="mt-5 space-y-3 text-sm">
                            <li><a href="#kamar" class="text-white/80 transition-colors hover:text-white">Katalog Kamar</a></li>
                            <li><a href="{{ route('bookings.status') }}" class="text-white/80 transition-colors hover:text-white">Cek Status Booking</a></li>
                            <li><a href="https://wa.me/{{ preg_replace('/\D+/', '', config('whatsapp.booking_number')) }}" target="_blank" rel="noopener" class="text-white/80 transition-colors hover:text-white">Booking via WhatsApp</a></li>
                            <li><a href="{{ route('login') }}" class="text-white/80 transition-colors hover:text-white">Portal Penghuni</a></li>
                            <li><a href="{{ route('login') }}" class="text-white/80 transition-colors hover:text-white">Pembayaran Online</a></li>
                        </ul>
                    </div>

                    <div>
                        <h3 class="text-xs font-semibold uppercase tracking-[0.18em] text-white/70">Kontak</h3>
                        <ul class="mt-5 space-y-4 text-sm">
                            <li class="flex items-start gap-3">
                                <x-ui.icon name="map-pin" class="mt-0.5 h-4 w-4 shrink-0 text-white/70" />
                                <span class="text-white/80">{{ $properties->first()->address ?? 'Jl. Melati No. 12, Bandung, Jawa Barat' }}</span>
                            </li>
                            <li class="flex items-center gap-3">
                                <x-ui.icon name="phone" class="h-4 w-4 shrink-0 text-white/70" />
                                <a href="https://wa.me/{{ preg_replace('/\D+/', '', config('whatsapp.booking_number')) }}" target="_blank" rel="noopener" class="text-white/80 transition-colors hover:text-white">+{{ config('whatsapp.booking_number') }}</a>
                            </li>
                            <li class="flex items-center gap-3">
                                <x-ui.icon name="mail" class="h-4 w-4 shrink-0 text-white/70" />
                                <a href="mailto:halo@hunianmodern.id" class="text-white/80 transition-colors hover:text-white">halo@hunianmodern.id</a>
                            </li>
                            <li class="flex items-center gap-3">
                                <x-ui.icon name="clock" class="h-4 w-4 shrink-0 text-white/70" />
                                <span class="text-white/80">Senin &ndash; Minggu, 24 Jam</span>
                            </li>
                        </ul>   
                    </div>
                </div>

                <div class="mt-12 flex flex-col gap-3 border-t border-white/15 pt-6 text-xs text-white/70 sm:flex-row sm:items-center sm:justify-between">
                    <p>&copy; {{ now()->year }} {{ $brandName }}. Seluruh hak cipta dilindungi.</p>
                    <div class="flex items-center gap-5">
                        <a href="#" class="transition-colors hover:text-white">Kebijakan Privasi</a>
                        <a href="#" class="transition-colors hover:text-white">Syarat &amp; Ketentuan</a>
                    </div>
                </div>
            </div>
        </div>
    </footer>
    {{-- Modal Pengajuan Booking Online --}}
    @if (session('booking_success'))
        <div class="fixed bottom-5 right-5 z-50 max-w-md rounded-2xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-sm font-medium text-emerald-900 shadow-lg" role="status">
            <p>{{ session('booking_success') }}</p>
            <a href="{{ route('bookings.status') }}" class="mt-2 inline-flex items-center gap-1.5 text-xs font-semibold text-emerald-800 underline underline-offset-2 hover:text-emerald-950">
                Cek status booking
                <x-ui.icon name="arrow-right" class="h-3.5 w-3.5" />
            </a>
        </div>
    @endif

    <div
        x-show="bookingOpen"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-sm"
        @keydown.escape.window="bookingOpen = false"
    >
        <div @click.outside="bookingOpen = false" class="w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-6 shadow-2xl sm:p-8">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-[#254EDB]">Booking Online</p>
                    <h3 class="mt-1 text-xl font-bold text-slate-900">Ajukan Sewa Kamar</h3>
                    <p class="mt-1 text-xs text-slate-500" x-text="bookingRoomLabel"></p>
                </div>
                <button type="button" @click="bookingOpen = false" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700" aria-label="Tutup">
                    <x-ui.icon name="close" class="h-5 w-5" />
                </button>
            </div>

            <form method="POST" action="{{ route('bookings.store') }}" class="mt-5 space-y-4">
                @csrf
                <input type="hidden" name="room_id" :value="bookingRoomId">
                @error('room_id')
                    <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                @enderror

                <div>
                    <label for="booking_name" class="block text-xs font-semibold text-slate-700">Nama Lengkap</label>
                    <input id="booking_name" type="text" name="name" value="{{ old('name') }}" required class="mt-1 block w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                    @error('name')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="booking_email" class="block text-xs font-semibold text-slate-700">Email</label>
                        <input id="booking_email" type="email" name="email" value="{{ old('email') }}" required class="mt-1 block w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                        @error('email')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="booking_phone" class="block text-xs font-semibold text-slate-700">No. WhatsApp / HP</label>
                        <input id="booking_phone" type="text" name="phone" value="{{ old('phone') }}" required placeholder="08xxxxxxxxxx" class="mt-1 block w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                        @error('phone')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="booking_move_in" class="block text-xs font-semibold text-slate-700">Rencana Tanggal Masuk</label>
                        <input id="booking_move_in" type="date" name="move_in_date" value="{{ old('move_in_date', now()->toDateString()) }}" min="{{ now()->toDateString() }}" required class="mt-1 block w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                        @error('move_in_date')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="booking_duration" class="block text-xs font-semibold text-slate-700">Durasi Sewa (Bulan)</label>
                        <input id="booking_duration" type="number" name="duration_months" value="{{ old('duration_months', 1) }}" min="1" max="24" required class="mt-1 block w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                        @error('duration_months')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div>
                    <label for="booking_notes" class="block text-xs font-semibold text-slate-700">Catatan (Opsional)</label>
                    <textarea id="booking_notes" name="notes" rows="2" class="mt-1 block w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm" placeholder="Contoh: Ingin survei lokasi besok sore">{{ old('notes') }}</textarea>
                </div>

                <div class="flex items-center justify-end gap-3 pt-2">
                    <button type="button" @click="bookingOpen = false" class="rounded-xl border border-slate-200 px-4 py-2.5 text-xs font-semibold text-slate-600 hover:bg-slate-50">Batal</button>
                    <button type="submit" class="rounded-xl bg-[#254EDB] px-5 py-2.5 text-xs font-semibold text-white shadow-sm hover:bg-[#1E40AF]">Kirim Pengajuan</button>
                </div>
            </form>
        </div>
    </div>
</div>
</body>
</html>
