@php
    $links = [
        ['label' => 'Beranda', 'route' => 'tenant.dashboard', 'pattern' => 'tenant.dashboard'],
        ['label' => 'Tagihan', 'route' => 'tenant.invoices.index', 'pattern' => 'tenant.invoices.*|tenant.payments.*'],
        ['label' => 'Sewa', 'route' => 'tenant.contracts.index', 'pattern' => 'tenant.contracts.*|tenant.requests.*'],
        ['label' => 'Lapor', 'route' => 'tenant.complaints.index', 'pattern' => 'tenant.complaints.*'],
    ];
@endphp

<nav class="no-scrollbar -mx-4 mb-6 flex gap-1 overflow-x-auto border-b border-slate-200 px-4 sm:mx-0 sm:px-0" aria-label="Navigasi penghuni">
    @foreach ($links as $link)
        <a href="{{ route($link['route']) }}"
           class="whitespace-nowrap rounded-xl px-4 py-2.5 text-xs font-semibold transition-colors {{ request()->routeIs($link['pattern']) ? 'bg-[#254EDB] text-white shadow-sm shadow-[#254EDB]/25' : 'text-slate-600 hover:bg-slate-50 hover:text-[#254EDB]' }}">
            {{ $link['label'] }}
        </a>
    @endforeach
</nav>
