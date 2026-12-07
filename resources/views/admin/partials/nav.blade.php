@php
    $links = [
        ['label' => 'Dashboard', 'route' => 'admin.dashboard', 'pattern' => 'admin.dashboard'],
        ['label' => 'Properti', 'route' => 'admin.properties.index', 'pattern' => 'admin.properties*'],
        ['label' => 'Penghuni', 'route' => 'admin.tenants.index', 'pattern' => 'admin.tenants.*'],
        ['label' => 'Komplain', 'route' => 'admin.complaints.index', 'pattern' => 'admin.complaints.*'],
        ['label' => 'Permintaan', 'route' => 'admin.requests.index', 'pattern' => 'admin.requests.*'],
        ['label' => 'Kontrak', 'route' => 'admin.contracts.index', 'pattern' => 'admin.contracts.*'],
        ['label' => 'Booking', 'route' => 'admin.bookings.index', 'pattern' => 'admin.bookings.*'],
        ['label' => 'Tagihan', 'route' => 'admin.invoices.index', 'pattern' => 'admin.invoices.*'],
        ['label' => 'Pengeluaran', 'route' => 'admin.expenses.index', 'pattern' => 'admin.expenses.*'],
        ['label' => 'Laporan', 'route' => 'admin.reports.index', 'pattern' => 'admin.reports.*'],
    ];

    if (auth()->user()?->isAdmin()) {
        $links[] = ['label' => 'Testimoni', 'route' => 'admin.testimonials.index', 'pattern' => 'admin.testimonials.*'];
        $links[] = ['label' => 'Halaman', 'route' => 'admin.pages.index', 'pattern' => 'admin.pages.*'];
        $links[] = ['label' => 'Pengaturan', 'route' => 'admin.settings.edit', 'pattern' => 'admin.settings.*'];
        $links[] = ['label' => 'Audit', 'route' => 'admin.audit-logs.index', 'pattern' => 'admin.audit-logs.*'];
        $links[] = ['label' => 'Pengguna', 'route' => 'admin.users.index', 'pattern' => 'admin.users.*'];
        $links[] = ['label' => 'Sistem', 'route' => 'admin.system.index', 'pattern' => 'admin.system.*'];
    }

    $links[] = ['label' => 'Keamanan', 'route' => 'admin.two-factor.setup', 'pattern' => 'admin.two-factor.*'];
@endphp

<nav class="no-scrollbar -mx-4 mb-7 flex gap-1 overflow-x-auto border-b border-slate-200 px-4 sm:mx-0 sm:px-0" aria-label="Navigasi admin">
    @foreach ($links as $link)
        <a href="{{ route($link['route']) }}"
           class="whitespace-nowrap rounded-xl px-4 py-2.5 text-xs font-semibold transition-colors {{ request()->routeIs($link['pattern']) ? 'bg-[#254EDB] text-white shadow-sm shadow-[#254EDB]/25' : 'text-slate-600 hover:bg-slate-50 hover:text-[#254EDB]' }}">
            {{ $link['label'] }}
        </a>
    @endforeach
</nav>
