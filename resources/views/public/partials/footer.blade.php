@php
    $brandName = site_setting('brand.name', config('app.name', 'Kos/Kontrakan'));
    $brandDescription = site_setting('brand.description');
    $contactPhone = (string) site_setting('contact.phone');
    $contactPhoneDisplay = str_starts_with($contactPhone, '62') ? '+'.$contactPhone : $contactPhone;
    $contactEmail = site_setting('contact.email');
    $contactAddress = site_setting('contact.address');
    $contactHours = site_setting('contact.hours');
    $mapsUrl = site_setting('contact.maps_url');
    $catalogLink = request()->routeIs('home') ? '#kamar' : route('home').'#kamar';

    $socialLinks = collect([
        ['key' => 'social.instagram', 'label' => 'Instagram', 'icon' => 'instagram'],
        ['key' => 'social.facebook', 'label' => 'Facebook', 'icon' => 'facebook'],
        ['key' => 'social.tiktok', 'label' => 'TikTok', 'icon' => 'tiktok'],
        ['key' => 'social.youtube', 'label' => 'YouTube', 'icon' => 'youtube'],
    ])->map(fn ($item) => $item + ['url' => (string) site_setting($item['key'])])
        ->filter(fn ($item) => $item['url'] !== '')
        ->values();
@endphp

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
            <div class="mt-8 flex flex-wrap items-center justify-center gap-3">
                <a href="{{ $catalogLink }}" class="inline-flex items-center gap-2 rounded-lg bg-white px-6 py-3.5 text-sm font-semibold text-[#254EDB] shadow-lg shadow-slate-900/10 transition-colors hover:bg-slate-100">
                    Lihat Kamar Tersedia
                    <x-ui.icon name="arrow-right" class="h-4 w-4" />
                </a>
                <a href="{{ site_whatsapp_url('Halo, saya ingin bertanya tentang kamar yang tersedia.') }}" target="_blank" rel="noopener" class="inline-flex items-center gap-2 rounded-lg border border-white/30 bg-white/10 px-6 py-3.5 text-sm font-semibold text-white transition-colors hover:bg-white/20">
                    <x-ui.icon name="whatsapp" class="h-4 w-4" />
                    Chat WhatsApp
                </a>
            </div>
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
                            @if (site_setting('brand.tagline'))
                                <span class="mt-1 text-[10px] font-semibold uppercase tracking-[0.18em] text-white/70">{{ site_setting('brand.tagline') }}</span>
                            @endif
                        </span>
                    </a>
                    @if ($brandDescription)
                        <p class="mt-5 max-w-xs text-sm leading-relaxed text-white/70">{{ $brandDescription }}</p>
                    @endif

                    @if ($socialLinks->isNotEmpty())
                        <div class="mt-6 flex items-center gap-2.5">
                            @foreach ($socialLinks as $social)
                                <a href="{{ $social['url'] }}" target="_blank" rel="noopener" aria-label="{{ $social['label'] }}" class="grid h-9 w-9 place-items-center rounded-full border border-white/20 bg-white/10 text-white transition-colors hover:bg-white hover:text-[#254EDB]">
                                    <x-ui.icon :name="$social['icon']" class="h-4 w-4" />
                                </a>
                            @endforeach
                        </div>
                    @endif
                </div>

                <div>
                    <h3 class="text-xs font-semibold uppercase tracking-[0.18em] text-white/70">Navigasi</h3>
                    <ul class="mt-5 space-y-3 text-sm">
                        <li><a href="{{ route('home') }}" class="text-white/80 transition-colors hover:text-white">Beranda</a></li>
                        <li><a href="{{ $catalogLink }}" class="text-white/80 transition-colors hover:text-white">Kamar</a></li>
                        <li><a href="{{ request()->routeIs('home') ? '#keunggulan' : route('home').'#keunggulan' }}" class="text-white/80 transition-colors hover:text-white">Keunggulan</a></li>
                        <li><a href="{{ request()->routeIs('home') ? '#testimoni' : route('home').'#testimoni' }}" class="text-white/80 transition-colors hover:text-white">Testimoni</a></li>
                        <li><a href="{{ request()->routeIs('home') ? '#faq' : route('home').'#faq' }}" class="text-white/80 transition-colors hover:text-white">FAQ</a></li>
                    </ul>
                </div>

                <div>
                    <h3 class="text-xs font-semibold uppercase tracking-[0.18em] text-white/70">Layanan</h3>
                    <ul class="mt-5 space-y-3 text-sm">
                        <li><a href="{{ $catalogLink }}" class="text-white/80 transition-colors hover:text-white">Katalog Kamar</a></li>
                        <li><a href="{{ route('bookings.status') }}" class="text-white/80 transition-colors hover:text-white">Cek Status Booking</a></li>
                        <li><a href="{{ site_whatsapp_url('Halo, saya ingin booking kamar.') }}" target="_blank" rel="noopener" class="text-white/80 transition-colors hover:text-white">Booking via WhatsApp</a></li>
                        <li><a href="{{ route('login') }}" class="text-white/80 transition-colors hover:text-white">Portal Penghuni</a></li>
                        <li><a href="{{ route('login') }}" class="text-white/80 transition-colors hover:text-white">Pembayaran Online</a></li>
                    </ul>
                </div>

                <div>
                    <h3 class="text-xs font-semibold uppercase tracking-[0.18em] text-white/70">Kontak</h3>
                    <ul class="mt-5 space-y-4 text-sm">
                        @if ($contactAddress)
                            <li class="flex items-start gap-3">
                                <x-ui.icon name="map-pin" class="mt-0.5 h-4 w-4 shrink-0 text-white/70" />
                                @if ($mapsUrl)
                                    <a href="{{ $mapsUrl }}" target="_blank" rel="noopener" class="text-white/80 transition-colors hover:text-white">{{ $contactAddress }}</a>
                                @else
                                    <span class="text-white/80">{{ $contactAddress }}</span>
                                @endif
                            </li>
                        @endif
                        @if ($contactPhone)
                            <li class="flex items-center gap-3">
                                <x-ui.icon name="phone" class="h-4 w-4 shrink-0 text-white/70" />
                                <a href="{{ site_whatsapp_url() }}" target="_blank" rel="noopener" class="text-white/80 transition-colors hover:text-white">{{ $contactPhoneDisplay }}</a>
                            </li>
                        @endif
                        @if ($contactEmail)
                            <li class="flex items-center gap-3">
                                <x-ui.icon name="mail" class="h-4 w-4 shrink-0 text-white/70" />
                                <a href="mailto:{{ $contactEmail }}" class="text-white/80 transition-colors hover:text-white">{{ $contactEmail }}</a>
                            </li>
                        @endif
                        @if ($contactHours)
                            <li class="flex items-center gap-3">
                                <x-ui.icon name="clock" class="h-4 w-4 shrink-0 text-white/70" />
                                <span class="text-white/80">{{ $contactHours }}</span>
                            </li>
                        @endif
                    </ul>
                </div>
            </div>

            <div class="mt-12 flex flex-col gap-3 border-t border-white/15 pt-6 text-xs text-white/70 sm:flex-row sm:items-center sm:justify-between">
                <p>&copy; {{ now()->year }} {{ $brandName }}. Seluruh hak cipta dilindungi.</p>
                @if ($footerPages->isNotEmpty())
                    <div class="flex flex-wrap items-center gap-5">
                        @foreach ($footerPages as $footerPage)
                            <a href="{{ route('pages.show', $footerPage) }}" class="transition-colors hover:text-white">{{ $footerPage->title }}</a>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>
</footer>
