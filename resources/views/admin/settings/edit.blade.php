<x-app-layout>
    <x-slot name="header">
        <h1 class="display text-4xl leading-none sm:text-5xl">Pengaturan situs</h1>
    </x-slot>

    <div class="max-w-3xl space-y-6">
        @include('admin.partials.messages')

        <p class="text-sm leading-relaxed text-muted">
            Konten ini tampil pada halaman publik: identitas brand, kontak, dan tautan sosial media. Perubahan langsung berlaku setelah disimpan.
        </p>

        <form method="POST" action="{{ route('admin.settings.update') }}" class="space-y-6">
            @csrf
            @method('PUT')

            @php($oldSettings = old('settings', []))

            @foreach ($groups as $groupKey => $group)
                <section class="panel space-y-5 p-5 sm:p-7">
                    <div class="border-b border-line pb-4">
                        <p class="text-[11px] font-semibold uppercase tracking-[0.18em] text-slate-400">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</p>
                        <h2 class="display mt-1 text-2xl">{{ $group['label'] }}</h2>
                        @if (! empty($group['description']))
                            <p class="mt-1 text-xs leading-relaxed text-muted">{{ $group['description'] }}</p>
                        @endif
                    </div>

                    @foreach ($group['fields'] as $key => $field)
                        <x-ui.field :label="$field['label']" :for="$key" :hint="$field['hint'] ?? null">
                            @if (($field['type'] ?? 'text') === 'textarea')
                                <textarea id="{{ $key }}" name="settings[{{ $key }}]" rows="3" class="field">{{ $oldSettings[$key] ?? ($values[$key] ?? '') }}</textarea>
                            @else
                                <input
                                    id="{{ $key }}"
                                    type="{{ $field['type'] ?? 'text' }}"
                                    name="settings[{{ $key }}]"
                                    value="{{ $oldSettings[$key] ?? ($values[$key] ?? '') }}"
                                    class="field"
                                    @if (($field['type'] ?? 'text') === 'url') placeholder="https://..." @endif
                                >
                            @endif
                        </x-ui.field>
                    @endforeach
                </section>
            @endforeach

            <div class="flex flex-wrap items-center gap-4">
                <x-ui.button type="submit">Simpan pengaturan <x-ui.icon name="arrow-right" /></x-ui.button>
                <a href="{{ route('admin.dashboard') }}" class="link text-xs">Kembali ke dashboard</a>
            </div>
        </form>
    </div>
</x-app-layout>
