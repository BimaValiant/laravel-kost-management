@props(['message' => 'Belum ada data untuk ditampilkan.'])

<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center']) }}>
    <div class="grid h-12 w-12 place-items-center rounded-xl bg-blue-50 text-[#254EDB]">
        <x-ui.icon name="door" class="h-5 w-5" />
    </div>
    <p class="mt-3 max-w-md text-sm leading-relaxed text-slate-600">{{ $message }}</p>
</div>
