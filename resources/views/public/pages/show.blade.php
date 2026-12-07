@extends('layouts.public')

@section('title', $page->title)
@section('meta_description', $page->meta_description ?: \Illuminate\Support\Str::limit(strip_tags($page->content), 150))

@section('content')
    <div class="border-b border-slate-100 bg-[#F8FAFC]">
        <div class="mx-auto flex max-w-7xl flex-wrap items-center gap-2 px-5 py-4 text-xs text-slate-500 sm:px-8">
            <a href="{{ route('home') }}" class="transition-colors hover:text-[#254EDB]">Beranda</a>
            <span aria-hidden="true">/</span>
            <span class="font-medium text-[#0F172A]">{{ $page->title }}</span>
        </div>
    </div>

    <section class="bg-white py-14 sm:py-20">
        <div class="mx-auto max-w-3xl px-5 sm:px-8">
            <p class="text-xs font-semibold uppercase tracking-[0.18em] text-[#254EDB]">Informasi</p>
            <h1 class="mt-3 text-3xl font-bold tracking-tight text-[#0F172A] sm:text-4xl">{{ $page->title }}</h1>
            <p class="mt-3 text-xs text-slate-400">Terakhir diperbarui {{ $page->updated_at?->translatedFormat('d F Y') }}</p>

            <div class="mt-10 whitespace-pre-line text-sm leading-relaxed text-slate-600 sm:text-base">{{ $page->content }}</div>

            <div class="mt-12 rounded-2xl border border-slate-200 bg-[#F8FAFC] p-6 sm:p-7">
                <h2 class="text-lg font-bold tracking-tight text-[#0F172A]">Masih ada pertanyaan?</h2>
                <p class="mt-2 text-sm leading-relaxed text-slate-600">Hubungi pengelola melalui WhatsApp atau email resmi yang tertera di footer situs ini.</p>
                <div class="mt-5 flex flex-wrap gap-3">
                    <a href="{{ site_whatsapp_url('Halo, saya ingin bertanya tentang '.$page->title.'.') }}" target="_blank" rel="noopener" class="inline-flex items-center gap-2 rounded-lg bg-[#254EDB] px-5 py-3 text-sm font-semibold text-white shadow-sm shadow-[#254EDB]/25 transition-colors hover:bg-[#1E40AF]">
                        <x-ui.icon name="whatsapp" class="h-4 w-4" />
                        Chat WhatsApp
                    </a>
                    <a href="{{ route('home') }}#kamar" class="inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-5 py-3 text-sm font-semibold text-slate-700 transition-colors hover:bg-slate-50">
                        Lihat kamar tersedia
                        <x-ui.icon name="arrow-right" class="h-4 w-4" />
                    </a>
                </div>
            </div>
        </div>
    </section>
@endsection
