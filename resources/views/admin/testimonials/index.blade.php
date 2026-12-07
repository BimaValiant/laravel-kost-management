<x-app-layout>
    <x-slot name="header">
        <h1 class="display text-4xl leading-none sm:text-5xl">Testimoni</h1>
    </x-slot>

    <div class="space-y-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <p class="max-w-lg text-sm leading-relaxed text-muted">Testimoni yang tampil pada halaman publik. Urutkan dengan angka kecil untuk tampil lebih dahulu.</p>
            <x-ui.button :href="route('admin.testimonials.create')"><x-ui.icon name="plus" /> Tambah testimoni</x-ui.button>
        </div>

        @include('admin.partials.messages')

        <x-ui.panel flush>
            @if ($testimonials->isEmpty())
                <x-ui.empty message="Belum ada testimoni. Tambahkan cerita penghuni agar tampil di halaman publik." />
            @else
                <div class="overflow-x-auto">
                    <table class="table-ui">
                        <thead>
                            <tr>
                                <th class="th-ui w-12">No</th>
                                <th class="th-ui">Nama</th>
                                <th class="th-ui">Testimoni</th>
                                <th class="th-ui text-center">Rating</th>
                                <th class="th-ui text-center">Urutan</th>
                                <th class="th-ui text-center">Status</th>
                                <th class="th-ui text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($testimonials as $testimonial)
                                <tr class="row-hover">
                                    <td class="td-ui text-[11px] font-medium tabular-nums text-slate-400">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</td>
                                    <td class="td-ui">
                                        <div class="flex items-center gap-3">
                                            @if ($testimonial->photo_path)
                                                <img src="{{ asset('storage/'.$testimonial->photo_path) }}" alt="" class="h-10 w-10 rounded-full object-cover">
                                            @else
                                                <span class="grid h-10 w-10 place-items-center rounded-full bg-blue-50 text-xs font-semibold text-accent">{{ mb_substr($testimonial->name, 0, 1) }}</span>
                                            @endif
                                            <div>
                                                <p class="text-[13px] font-semibold">{{ $testimonial->name }}</p>
                                                <p class="mt-0.5 text-[11px] text-muted">{{ $testimonial->role ?: '—' }}</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="td-ui max-w-[320px]">
                                        <p class="text-xs leading-relaxed text-muted">{{ \Illuminate\Support\Str::limit($testimonial->quote, 110) }}</p>
                                    </td>
                                    <td class="td-ui text-center text-xs font-semibold tabular-nums">{{ $testimonial->rating }}/5</td>
                                    <td class="td-ui text-center text-xs tabular-nums">{{ $testimonial->sort_order }}</td>
                                    <td class="td-ui text-center">
                                        <x-ui.badge :tone="$testimonial->is_published ? 'live' : 'quiet'">{{ $testimonial->is_published ? 'Tampil' : 'Draft' }}</x-ui.badge>
                                    </td>
                                    <td class="td-ui">
                                        <div class="flex items-center justify-end gap-4 text-[11px] font-semibold">
                                            <a href="{{ route('admin.testimonials.edit', $testimonial) }}" class="link">Edit</a>
                                            <form method="POST" action="{{ route('admin.testimonials.destroy', $testimonial) }}" onsubmit="return confirm('Hapus testimoni ini?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-alert underline decoration-alert/30 underline-offset-4 hover:decoration-alert">Hapus</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if ($testimonials instanceof \Illuminate\Contracts\Pagination\Paginator)
                <div class="border-t border-line px-5 py-4">{{ $testimonials->links() }}</div>
            @endif
        </x-ui.panel>
    </div>
</x-app-layout>
