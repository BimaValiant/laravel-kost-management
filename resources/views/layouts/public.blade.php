<!DOCTYPE html>
<html lang="id" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#254EDB">
    <meta name="description" content="@yield('meta_description', site_setting('seo.meta_description'))">
    <title>@yield('title', site_setting('brand.name', config('app.name', 'Kos/Kontrakan')))</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>[x-cloak]{display:none !important;}</style>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-white font-sans text-[#0F172A] antialiased">
<div x-data="{ mobileOpen: false }" class="flex min-h-screen flex-col">
    @include('public.partials.header')

    <main class="flex-1">
        @yield('content')
    </main>

    @include('public.partials.footer')
</div>

@if (session('booking_success'))
    <div class="fixed bottom-5 right-5 z-50 max-w-md rounded-2xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-sm font-medium text-emerald-900 shadow-lg" role="status">
        <p>{{ session('booking_success') }}</p>
        <a href="{{ route('bookings.status') }}" class="mt-2 inline-flex items-center gap-1.5 text-xs font-semibold text-emerald-800 underline underline-offset-2 hover:text-emerald-950">
            Cek status booking
            <x-ui.icon name="arrow-right" class="h-3.5 w-3.5" />
        </a>
    </div>
@endif
</body>
</html>
