<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#254EDB">
    <title>{{ config('app.name', 'Kos/Kontrakan') }}</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-soft font-sans text-ink antialiased">
@php
    $isAdmin = Auth::check() && Auth::user()->canAccessAdmin();
    $isTenant = Auth::check() && Auth::user()->isTenant();
    $user = Auth::user();
    $initials = $user ? collect(preg_split('/\s+/', trim($user->name)))->map(fn ($word) => mb_substr($word, 0, 1))->take(2)->implode('') : '';

    $adminNav = [
        ['label' => 'Dashboard', 'route' => 'admin.dashboard', 'pattern' => 'admin.dashboard', 'icon' => 'grid'],
        ['label' => 'Properti', 'route' => 'admin.properties.index', 'pattern' => 'admin.properties.*', 'icon' => 'building'],
        ['label' => 'Kamar', 'route' => 'admin.rooms.index', 'pattern' => 'admin.rooms.*|admin.properties.rooms.*', 'icon' => 'door'],
        ['label' => 'Penghuni', 'route' => 'admin.tenants.index', 'pattern' => 'admin.tenants.*', 'icon' => 'users'],
        ['label' => 'Kontrak', 'route' => 'admin.contracts.index', 'pattern' => 'admin.contracts.*', 'icon' => 'file'],
        ['label' => 'Tagihan', 'route' => 'admin.invoices.index', 'pattern' => 'admin.invoices.*', 'icon' => 'receipt'],
        ['label' => 'Pengeluaran', 'route' => 'admin.expenses.index', 'pattern' => 'admin.expenses.*', 'icon' => 'wallet'],
        ['label' => 'Komplain', 'route' => 'admin.complaints.index', 'pattern' => 'admin.complaints.*', 'icon' => 'message'],
        ['label' => 'Permintaan', 'route' => 'admin.requests.index', 'pattern' => 'admin.requests.*', 'icon' => 'file'],
        ['label' => 'Laporan', 'route' => 'admin.reports.index', 'pattern' => 'admin.reports.*', 'icon' => 'chart'],
    ];

    if ($isAdmin) {
        if ($user->isAdmin()) {
            $adminNav[] = ['label' => 'Audit', 'route' => 'admin.audit-logs.index', 'pattern' => 'admin.audit-logs.*', 'icon' => 'file'];
            $adminNav[] = ['label' => 'Pengguna', 'route' => 'admin.users.index', 'pattern' => 'admin.users.*', 'icon' => 'users'];
            $adminNav[] = ['label' => 'Sistem', 'route' => 'admin.system.index', 'pattern' => 'admin.system.*', 'icon' => 'chart'];
        }

        $adminNav[] = ['label' => 'Keamanan', 'route' => 'admin.two-factor.setup', 'pattern' => 'admin.two-factor.*', 'icon' => 'file'];
    }

    $tenantNav = [
        ['label' => 'Beranda', 'route' => 'tenant.dashboard', 'pattern' => 'tenant.dashboard', 'icon' => 'home'],
        ['label' => 'Tagihan', 'route' => 'tenant.invoices.index', 'pattern' => 'tenant.invoices.*|tenant.payments.*', 'icon' => 'receipt'],
        ['label' => 'Sewa', 'route' => 'tenant.contracts.index', 'pattern' => 'tenant.contracts.*|tenant.requests.*', 'icon' => 'file'],
        ['label' => 'Lapor', 'route' => 'tenant.complaints.index', 'pattern' => 'tenant.complaints.*', 'icon' => 'message'],
    ];

    $section = 'Dashboard';
    foreach ($adminNav as $item) {
        if (request()->routeIs($item['pattern'])) {
            $section = $item['label'];
            break;
        }
    }
@endphp

@if ($isAdmin)
    <div x-data="{ sidebar: false, collapsed: false }" class="min-h-screen bg-soft">
        <div x-show="sidebar" x-transition.opacity @click="sidebar = false"
             class="fixed inset-0 z-40 bg-slate-900/30 backdrop-blur-[1px] lg:hidden" aria-hidden="true"></div>

        <aside :class="[sidebar ? 'translate-x-0' : '-translate-x-full', collapsed ? 'lg:w-[76px]' : 'lg:w-[256px]']"
               class="fixed inset-y-0 left-0 z-50 flex w-[256px] flex-col border-r border-slate-200 bg-white transition-[width,transform] duration-200 ease-out lg:translate-x-0">
            <div class="flex h-16 shrink-0 items-center justify-between border-b border-slate-200 px-5">
                <div x-show="!collapsed" class="min-w-0"><x-ui.brand /></div>
                <div x-show="collapsed" class="mx-auto"><x-ui.brand compact /></div>
                <button type="button" @click="sidebar = false" class="grid h-8 w-8 place-items-center rounded-lg border border-slate-200 text-slate-500 hover:bg-slate-50 hover:text-slate-900 lg:hidden" aria-label="Tutup menu">
                    <x-ui.icon name="close" />
                </button>
            </div>

            <nav class="no-scrollbar flex-1 overflow-y-auto px-3.5 py-5" aria-label="Navigasi utama">
                <p x-show="!collapsed" class="mb-2.5 px-3 text-[11px] font-semibold uppercase tracking-wider text-slate-400">Menu Utama</p>
                <ul class="space-y-1">
                    @foreach ($adminNav as $item)
                        @php $active = request()->routeIs($item['pattern']); @endphp
                        <li>
                            <a href="{{ route($item['route']) }}"
                               :class="collapsed ? 'justify-center px-0' : ''"
                               class="group flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm transition-colors {{ $active ? 'bg-[#254EDB] font-semibold text-white shadow-sm shadow-[#254EDB]/25' : 'font-medium text-slate-600 hover:bg-slate-50 hover:text-slate-900' }}">
                                <x-ui.icon :name="$item['icon']" class="h-[18px] w-[18px] shrink-0 {{ $active ? 'text-white' : 'text-slate-400 group-hover:text-slate-600' }}" />
                                <span x-show="!collapsed" class="flex-1 truncate">{{ $item['label'] }}</span>
                                @if ($active)
                                    <span x-show="!collapsed" class="h-1.5 w-1.5 shrink-0 rounded-full bg-white"></span>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            </nav>

            <div class="shrink-0 border-t border-slate-200 p-3.5">
                <div :class="collapsed ? 'justify-center' : ''" class="flex items-center gap-3 rounded-lg p-1.5">
                    <span class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-blue-50 text-xs font-bold text-accent ring-1 ring-blue-200">{{ $initials }}</span>
                    <div x-show="!collapsed" class="min-w-0 flex-1">
                        <p class="truncate text-sm font-semibold text-slate-900">{{ $user->name }}</p>
                        <p class="truncate text-xs text-slate-500">{{ $user->email }}</p>
                    </div>
                    <form method="POST" action="{{ route('logout') }}" x-show="!collapsed">
                        @csrf
                        <button type="submit" class="grid h-8 w-8 place-items-center rounded-lg text-slate-400 transition-colors hover:bg-slate-100 hover:text-slate-700" aria-label="Keluar">
                            <x-ui.icon name="logout" />
                        </button>
                    </form>
                </div>
                <a href="{{ route('profile.edit') }}" x-show="!collapsed" class="mt-2 block rounded-lg px-2.5 py-2 text-xs font-medium text-slate-500 transition-colors hover:bg-slate-50 hover:text-slate-900">
                    Pengaturan akun
                </a>
            </div>

            <button type="button" @click="collapsed = !collapsed"
                    class="absolute -right-3 top-[84px] hidden h-6 w-6 place-items-center rounded-full border border-slate-200 bg-white text-slate-400 shadow-xs transition-colors hover:border-slate-300 hover:text-slate-700 lg:grid"
                    :aria-label="collapsed ? 'Buka sidebar' : 'Ciutkan sidebar'">
                <span :class="collapsed ? '' : 'rotate-180'" class="inline-flex transition-transform">
                    <x-ui.icon name="arrow-right" class="h-3.5 w-3.5" />
                </span>
            </button>
        </aside>

        <div :class="collapsed ? 'lg:pl-[76px]' : 'lg:pl-[256px]'" class="min-h-screen transition-[padding] duration-200 ease-out">
            <header class="sticky top-0 z-30 flex h-16 items-center justify-between border-b border-slate-200 bg-white/95 px-4 backdrop-blur-sm lg:hidden">
                <button type="button" @click="sidebar = true" class="grid h-9 w-9 place-items-center rounded-lg border border-slate-200 text-slate-700 hover:bg-slate-50" aria-label="Buka menu">
                    <x-ui.icon name="menu" />
                </button>
                <x-ui.brand />
                <div class="flex items-center gap-2">
                    <x-notification-bell />
                    <a href="{{ route('profile.edit') }}" class="grid h-9 w-9 place-items-center rounded-full bg-blue-50 text-xs font-bold text-accent ring-1 ring-blue-200">{{ $initials }}</a>
                </div>
            </header>

            <header class="sticky top-0 z-30 hidden h-16 items-center justify-between border-b border-slate-200 bg-white/95 px-8 backdrop-blur-sm lg:flex">
                <div class="flex items-center gap-2 text-sm text-slate-500">
                    <span>Admin</span>
                    <span class="text-slate-300">/</span>
                    <span class="font-semibold text-slate-900">{{ $section }}</span>
                </div>
                <div class="flex items-center gap-4">
                    <span class="text-xs font-medium text-slate-500">{{ now()->translatedFormat('l, d F Y') }}</span>
                    <x-notification-bell />
                    <a href="{{ route('profile.edit') }}" class="grid h-8 w-8 place-items-center rounded-full bg-blue-50 text-xs font-bold text-accent ring-1 ring-blue-200 transition-colors hover:bg-blue-100">{{ $initials }}</a>
                </div>
            </header>

            <div class="mx-auto w-full max-w-[1240px] px-4 py-7 sm:px-6 lg:px-8 lg:py-9">
                @isset($header)
                    <div class="mb-7 flex flex-col gap-1 border-b border-slate-200 pb-5">
                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-400">{{ $section }}</p>
                        {{ $header }}
                    </div>
                @endisset
                <main>{{ $slot }}</main>
            </div>
        </div>
    </div>
@elseif ($isTenant)
    <div class="min-h-screen bg-soft pb-safe">
        <header class="sticky top-0 z-30 border-b border-slate-200 bg-white/95 backdrop-blur-sm">
            <div class="mx-auto flex h-16 max-w-6xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
                <div class="shrink-0">
                    <x-ui.brand :href="route('tenant.dashboard')" />
                </div>

                <nav class="hidden items-center gap-1 md:flex" aria-label="Navigasi penghuni">
                    @foreach ($tenantNav as $item)
                        @php $active = request()->routeIs($item['pattern']); @endphp
                        <a href="{{ route($item['route']) }}"
                           class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-sm font-medium transition-colors {{ $active ? 'bg-blue-50 font-semibold text-[#254EDB]' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900' }}">
                            <x-ui.icon :name="$item['icon']" class="h-4 w-4 {{ $active ? 'text-[#254EDB]' : 'text-slate-400' }}" />
                            {{ $item['label'] }}
                        </a>
                    @endforeach
                </nav>

                <div class="flex items-center gap-3">
                    <x-notification-bell />
                    <div class="hidden text-right sm:block">
                        <p class="text-sm font-semibold leading-none text-slate-900">{{ $user->name }}</p>
                        <p class="mt-1 text-xs text-slate-500">Portal Penghuni</p>
                    </div>
                    <a href="{{ route('profile.edit') }}" class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-blue-50 text-xs font-bold text-accent ring-1 ring-blue-200 transition-colors hover:bg-blue-100" aria-label="Profil" title="Pengaturan Profil">
                        {{ $initials }}
                    </a>
                    <form method="POST" action="{{ route('logout') }}" class="hidden sm:block">
                        @csrf
                        <button type="submit" class="grid h-9 w-9 place-items-center rounded-lg border border-slate-200 text-slate-500 transition-colors hover:bg-slate-50 hover:text-slate-900" aria-label="Keluar" title="Keluar">
                            <x-ui.icon name="logout" class="h-4 w-4" />
                        </button>
                    </form>
                </div>
            </div>
        </header>

        <main class="mx-auto w-full max-w-6xl px-4 pb-28 pt-8 sm:px-6 sm:pb-14 lg:px-8">
            @isset($header)
                <div class="mb-7">
                    {{ $header }}
                </div>
            @endisset
            {{ $slot }}
        </main>

        <nav class="fixed inset-x-0 bottom-0 z-40 border-t border-slate-200 bg-white/95 pb-[env(safe-area-inset-bottom)] backdrop-blur-sm md:hidden" aria-label="Navigasi bawah">
            <div class="mx-auto grid max-w-lg grid-cols-4">
                @foreach ($tenantNav as $item)
                    @php $active = request()->routeIs($item['pattern']); @endphp
                    <a href="{{ route($item['route']) }}"
                       class="flex flex-col items-center gap-1 py-2.5 text-[11px] font-semibold transition-colors {{ $active ? 'text-[#254EDB]' : 'text-slate-500' }}">
                        <x-ui.icon :name="$item['icon']" class="h-5 w-5" />
                        {{ $item['label'] }}
                    </a>
                @endforeach
            </div>
        </nav>
    </div>
@else
    <div class="flex min-h-screen flex-col bg-soft">
        <header class="border-b border-slate-200 bg-white">
            <div class="mx-auto flex h-16 w-full max-w-3xl items-center justify-between px-4 sm:px-6">
                <x-ui.brand />
                <a href="{{ route('login') }}" class="btn-quiet">Masuk</a>
            </div>
        </header>
        <main class="mx-auto w-full max-w-3xl flex-1 px-4 py-10 sm:px-6">
            @isset($header)<div class="mb-6">{{ $header }}</div>@endisset
            {{ $slot }}
        </main>
    </div>
@endif
</body>
</html>
