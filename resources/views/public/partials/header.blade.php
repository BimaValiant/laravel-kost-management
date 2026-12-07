@php
    $brandName = site_setting('brand.name', config('app.name', 'Kos/Kontrakan'));
    $brandTagline = site_setting('brand.tagline');
    $dashboardUrl = auth()->check()
        ? (auth()->user()->isAdmin() ? route('admin.dashboard') : route('tenant.dashboard'))
        : null;
    $homeLink = fn (string $anchor) => request()->routeIs('home') ? '#'.$anchor : route('home').'#'.$anchor;
@endphp

<header class="sticky top-0 z-50 border-b border-slate-100 bg-white/90 backdrop-blur-md">
    <div class="mx-auto flex h-20 max-w-7xl items-center justify-between gap-4 px-5 sm:px-8 lg:grid lg:grid-cols-3">
        <nav class="hidden items-center gap-7 lg:flex" aria-label="Navigasi utama">
            <a href="{{ route('home') }}" class="text-sm font-semibold text-[#0F172A] transition-colors hover:text-[#254EDB]">Beranda</a>
            <a href="{{ $homeLink('kamar') }}" class="text-sm font-medium text-slate-500 transition-colors hover:text-[#254EDB]">Kamar</a>
            <a href="{{ route('bookings.status') }}" class="text-sm font-medium text-slate-500 transition-colors hover:text-[#254EDB]">Cek Booking</a>
            <a href="{{ $homeLink('keunggulan') }}" class="text-sm font-medium text-slate-500 transition-colors hover:text-[#254EDB]">Keunggulan</a>
            <a href="{{ $homeLink('faq') }}" class="text-sm font-medium text-slate-500 transition-colors hover:text-[#254EDB]">FAQ</a>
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
                    @if ($brandTagline)
                        <span class="mt-1 text-[10px] font-semibold uppercase tracking-[0.18em] text-slate-400">{{ $brandTagline }}</span>
                    @endif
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
            <a href="{{ route('home') }}" @click="mobileOpen = false" class="rounded-lg px-3 py-2.5 text-sm font-semibold text-[#0F172A] hover:bg-slate-50">Beranda</a>
            <a href="{{ $homeLink('kamar') }}" @click="mobileOpen = false" class="rounded-lg px-3 py-2.5 text-sm font-medium text-slate-600 hover:bg-slate-50">Kamar</a>
            <a href="{{ route('bookings.status') }}" @click="mobileOpen = false" class="rounded-lg px-3 py-2.5 text-sm font-medium text-slate-600 hover:bg-slate-50">Cek Booking</a>
            <a href="{{ $homeLink('keunggulan') }}" @click="mobileOpen = false" class="rounded-lg px-3 py-2.5 text-sm font-medium text-slate-600 hover:bg-slate-50">Keunggulan</a>
            <a href="{{ $homeLink('faq') }}" @click="mobileOpen = false" class="rounded-lg px-3 py-2.5 text-sm font-medium text-slate-600 hover:bg-slate-50">FAQ</a>

            @if ($footerPages->isNotEmpty())
                @foreach ($footerPages as $footerPage)
                    <a href="{{ route('pages.show', $footerPage) }}" @click="mobileOpen = false" class="rounded-lg px-3 py-2.5 text-sm font-medium text-slate-600 hover:bg-slate-50">{{ $footerPage->title }}</a>
                @endforeach
            @endif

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
