<x-app-layout>
    <x-slot name="header">
        <p class="text-xs font-semibold uppercase tracking-wider text-slate-400">Pengaturan akun</p>
        <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Profil</h1>
    </x-slot>

    <div class="mb-5">
        @include('admin.partials.messages')
    </div>

    <div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,2fr)] lg:gap-8">
        <aside class="lg:sticky lg:top-24 lg:self-start">
            <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <span class="grid h-12 w-12 place-items-center rounded-xl bg-blue-50 text-sm font-bold text-[#254EDB]">
                    {{ collect(preg_split('/\s+/', trim(Auth::user()->name)))->map(fn ($w) => mb_substr($w, 0, 1))->take(2)->implode('') }}
                </span>
                <p class="mt-5 text-xl font-bold leading-tight tracking-tight text-slate-900">{{ Auth::user()->name }}</p>
                <p class="mt-1 break-all text-xs text-slate-500">{{ Auth::user()->email }}</p>
                <p class="mt-1 text-xs text-slate-500">{{ Auth::user()->phone ?: 'Nomor HP belum diisi' }}</p>
                <div class="mt-6 border-t border-slate-200 pt-5">
                    <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-400">Peran</p>
                    <p class="mt-1.5 text-xs font-medium text-slate-700">{{ Auth::user()->isAdmin() ? 'Administrator' : 'Penghuni' }}</p>
                </div>
                <div class="mt-4">
                    <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-400">Bergabung</p>
                    <p class="mt-1.5 text-xs font-medium tabular-nums text-slate-700">{{ Auth::user()->created_at->translatedFormat('d F Y') }}</p>
                </div>
            </div>
            <p class="mt-4 text-xs leading-relaxed text-slate-500">
                Perubahan pada akun berlaku langsung.
            </p>
        </aside>

        <div class="space-y-5">
            <x-ui.panel title="Informasi profil" eyebrow="01 / Identitas">
                @include('profile.partials.update-profile-information-form')
            </x-ui.panel>

            <x-ui.panel title="Kata sandi" eyebrow="02 / Keamanan">
                @include('profile.partials.update-password-form')
            </x-ui.panel>

            <x-ui.panel title="Hapus akun" eyebrow="03 / Tindakan berbahaya">
                @include('profile.partials.delete-user-form')
            </x-ui.panel>
        </div>
    </div>
</x-app-layout>
