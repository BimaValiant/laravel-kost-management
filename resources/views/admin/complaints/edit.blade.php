<x-app-layout>
    <x-slot name="header">
        <h1 class="display text-4xl leading-none sm:text-5xl">Proses komplain</h1>
    </x-slot>

    <div class="max-w-3xl space-y-6">
        @include('admin.partials.messages')

        <x-ui.panel eyebrow="01 / Laporan penghuni" :title="$complaint->title">
            <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">
                {{ $complaint->user->name }} &middot; Kamar {{ $complaint->room->room_number }} &middot; {{ $complaint->created_at->format('d M Y H:i') }}
            </p>
            <p class="mt-6 whitespace-pre-line text-sm leading-relaxed">{{ $complaint->description }}</p>

            @if ($complaint->photo_path)
                <a href="{{ route('files.show', ['type' => 'complaints', 'filename' => basename($complaint->photo_path)]) }}" target="_blank" class="mt-6 inline-flex items-center gap-2 border-b border-line pb-1 text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500 transition-colors hover:border-ink hover:text-ink">
                    <x-ui.icon name="camera" class="h-3.5 w-3.5" /> Lihat foto kerusakan
                </a>
            @endif
        </x-ui.panel>

        <x-ui.panel title="Diskusi" eyebrow="02 / Percakapan">
            @include('complaints._thread', [
                'complaint' => $complaint,
                'action' => route('admin.complaints.comments.store', $complaint),
                'emptyText' => 'Belum ada diskusi. Tulis tanggapan atau pertanyaan untuk penghuni.',
            ])
        </x-ui.panel>

        <x-ui.panel title="Tanggapan" eyebrow="03 / Tindak lanjut">
            <form method="POST" action="{{ route('admin.complaints.update', $complaint) }}" class="space-y-6">
                @csrf
                @method('PUT')

                <x-ui.field label="Status laporan" for="status">
                    <select id="status" name="status" required class="field">
                        @foreach ($statuses as $status)
                            <option value="{{ $status }}" @selected(old('status', $complaint->status) === $status)>{{ Str::headline($status) }}</option>
                        @endforeach
                    </select>
                </x-ui.field>

                <x-ui.field label="Tanggapan untuk penghuni" for="admin_reply">
                    <textarea id="admin_reply" name="admin_reply" rows="5" class="field" placeholder="Tuliskan tindakan yang telah atau akan dilakukan">{{ old('admin_reply', $complaint->admin_reply) }}</textarea>
                </x-ui.field>

                <div class="flex flex-wrap items-center gap-4 border-t border-line pt-6">
                    <x-ui.button type="submit">Simpan perubahan <x-ui.icon name="arrow-right" /></x-ui.button>
                    <a href="{{ route('admin.complaints.index') }}" class="link text-xs">Batal</a>
                </div>
            </form>
        </x-ui.panel>
    </div>
</x-app-layout>
