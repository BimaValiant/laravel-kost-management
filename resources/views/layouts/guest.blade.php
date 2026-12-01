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
<body class="min-h-screen bg-[#F8FAFC] font-sans text-[#0F172A] antialiased">
    <div class="flex min-h-screen flex-col justify-between px-4 py-8 sm:px-6 lg:px-8">
        <div class="mx-auto flex w-full max-w-md items-center justify-between">
            <x-ui.brand />
            <a href="{{ route('home') }}" class="inline-flex items-center gap-1.5 text-xs font-medium text-slate-500 transition-colors hover:text-[#254EDB]">
                <x-ui.icon name="arrow-left" class="h-3.5 w-3.5" />
                Kembali ke katalog
            </a>
        </div>

        <main class="mx-auto my-8 w-full max-w-md">
            <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
                {{ $slot }}
            </div>
        </main>

        <footer class="mx-auto w-full max-w-md text-center text-xs text-slate-400">
            &copy; {{ now()->year }} {{ config('app.name', 'Kos/Kontrakan') }}
        </footer>
    </div>
</body>
</html>
