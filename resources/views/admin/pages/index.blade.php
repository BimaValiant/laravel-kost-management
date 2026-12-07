<x-app-layout>
    <x-slot name="header">
        <h1 class="display text-4xl leading-none sm:text-5xl">Halaman</h1>
    </x-slot>

    <div class="space-y-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <p class="max-w-lg text-sm leading-relaxed text-muted">Kelola halaman legal dan informasi publik seperti kebijakan privasi, syarat &amp; ketentuan, dan tentang kami.</p>
            <x-ui.button :href="route('admin.pages.create')"><x-ui.icon name="plus" /> Tambah halaman</x-ui.button>
        </div>

        @include('admin.partials.messages')

        <x-ui.panel flush>
            @if ($pages->isEmpty())
                <x-ui.empty message="Belum ada halaman. Tambahkan halaman legal atau informasi untuk ditampilkan di situs publik." />
            @else
                <div class="overflow-x-auto">
                    <table class="table-ui">
                        <thead>
                            <tr>
                                <th class="th-ui w-12">No</th>
                                <th class="th-ui">Judul</th>
                                <th class="th-ui">Slug</th>
                                <th class="th-ui text-center">Urutan</th>
                                <th class="th-ui text-center">Footer</th>
                                <th class="th-ui text-center">Status</th>
                                <th class="th-ui text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($pages as $page)
                                <tr class="row-hover">
                                    <td class="td-ui text-[11px] font-medium tabular-nums text-slate-400">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</td>
                                    <td class="td-ui">
                                        <p class="text-[13px] font-semibold">{{ $page->title }}</p>
                                        <p class="mt-1 max-w-md text-[11px] leading-relaxed text-muted">{{ \Illuminate\Support\Str::limit(strip_tags($page->content), 90) }}</p>
                                    </td>
                                    <td class="td-ui text-xs text-muted">/{{ $page->slug }}</td>
                                    <td class="td-ui text-center text-xs tabular-nums">{{ $page->sort_order }}</td>
                                    <td class="td-ui text-center text-xs">{{ $page->show_in_footer ? 'Ya' : 'Tidak' }}</td>
                                    <td class="td-ui text-center">
                                        <x-ui.badge :tone="$page->is_published ? 'live' : 'quiet'">{{ $page->is_published ? 'Terbit' : 'Draft' }}</x-ui.badge>
                                    </td>
                                    <td class="td-ui">
                                        <div class="flex items-center justify-end gap-4 text-[11px] font-semibold">
                                            @if ($page->is_published)
                                                <a href="{{ route('pages.show', $page) }}" target="_blank" class="link">Lihat</a>
                                            @endif
                                            <a href="{{ route('admin.pages.edit', $page) }}" class="link">Edit</a>
                                            <form method="POST" action="{{ route('admin.pages.destroy', $page) }}" onsubmit="return confirm('Hapus halaman ini?')">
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

            @if ($pages instanceof \Illuminate\Contracts\Pagination\Paginator)
                <div class="border-t border-line px-5 py-4">{{ $pages->links() }}</div>
            @endif
        </x-ui.panel>
    </div>
</x-app-layout>
