<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#FFFFFF">
    <title>{{ config('app.name', 'Kos/Kontrakan') }}</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-soft font-sans text-slate-900 antialiased">
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex h-16 max-w-shell items-center justify-between px-4 sm:px-6 lg:px-8">
            <x-ui.brand />
            <div class="flex items-center gap-2.5">
                @if (Route::has('login'))
                    @auth
                        <x-ui.button size="sm" :href="url('/dashboard')">Dashboard</x-ui.button>
                    @else
                        <a href="{{ route('login') }}" class="rounded-lg px-3.5 py-2 text-sm font-medium text-slate-600 transition-colors hover:bg-slate-50 hover:text-slate-900">Masuk</a>
                        @if (Route::has('register'))
                            <x-ui.button size="sm" :href="route('register')">Daftar</x-ui.button>
                        @endif
                    @endauth
                @endif
            </div>
        </div>
    </header>

    <main class="mx-auto max-w-3xl px-4 py-16 text-center sm:px-6 lg:py-24">
        <div class="rounded-xl border border-slate-200 bg-white p-8 shadow-xs sm:p-12">
            <span class="inline-flex items-center gap-2 rounded-full border border-green-200 bg-green-50 px-3 py-1 text-xs font-semibold text-accent">
                <span class="h-2 w-2 rounded-full bg-accent"></span>
                Manajemen Hunian Modern
            </span>
            <h1 class="mt-6 text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl">
                Selamat datang di {{ config('app.name', 'Kos/Kontrakan') }}
            </h1>
            <p class="mx-auto mt-4 max-w-lg text-base leading-relaxed text-slate-600">
                Lihat daftar kamar kosong yang tersedia atau masuk ke portal penghuni dan dashboard admin.
            </p>
            <div class="mt-8 flex flex-wrap items-center justify-center gap-3">
                <x-ui.button size="lg" :href="route('home')">
                    Lihat Katalog Kamar
                    <x-ui.icon name="arrow-right" class="h-4 w-4" />
                </x-ui.button>
                @if (Route::has('login'))
                    @guest
                        <x-ui.button variant="quiet" size="lg" :href="route('login')">Masuk Akun</x-ui.button>
                    @endguest
                @endif
            </div>
        </div>
    </main>
</body>
</html>
