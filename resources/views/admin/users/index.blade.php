<x-app-layout>
    <x-slot name="header">
        <h1 class="display text-4xl leading-none sm:text-5xl">Pengguna & akses</h1>
    </x-slot>

    <div class="space-y-7">
        @include('admin.partials.messages')

        <p class="max-w-3xl text-sm leading-relaxed text-muted">
            Administrator memiliki akses penuh. Owner hanya dapat melihat data properti yang ditugaskan.
            Staff dapat mengelola operasional pada properti yang ditugaskan. Penghuni dikelola dari menu Penghuni.
        </p>

        <x-ui.panel title="Tambah akun pengelola" eyebrow="01 / Baru">
            <form method="POST" action="{{ route('admin.users.store') }}" class="grid gap-5 sm:grid-cols-2">
                @csrf
                <x-ui.field label="Nama" for="name">
                    <input type="text" id="name" name="name" value="{{ old('name') }}" required class="field">
                </x-ui.field>
                <x-ui.field label="Email" for="email">
                    <input type="email" id="email" name="email" value="{{ old('email') }}" required class="field">
                </x-ui.field>
                <x-ui.field label="Telepon" for="phone">
                    <input type="text" id="phone" name="phone" value="{{ old('phone') }}" class="field">
                </x-ui.field>
                <x-ui.field label="Peran" for="role">
                    <select id="role" name="role" required class="field">
                        @foreach ($roles as $value => $label)
                            <option value="{{ $value }}" @selected(old('role', \App\Models\User::ROLE_STAFF) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </x-ui.field>
                <x-ui.field label="Password awal" for="password">
                    <input type="password" id="password" name="password" minlength="8" required class="field">
                </x-ui.field>
                <div class="sm:col-span-2">
                    <p class="mb-2 block text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Akses properti (owner/staff)</p>
                    <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($properties as $property)
                            <label class="flex items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-xs">
                                <input type="checkbox" name="property_ids[]" value="{{ $property->id }}" @checked(in_array($property->id, old('property_ids', []))) class="rounded border-slate-300">
                                <span class="truncate">{{ $property->name }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
                <div class="sm:col-span-2">
                    <x-ui.button type="submit"><x-ui.icon name="plus" /> Buat akun</x-ui.button>
                </div>
            </form>
        </x-ui.panel>

        <x-ui.panel title="Akun pengelola" eyebrow="02 / Daftar" flush>
            <div class="border-b border-line p-4">
                <form method="GET" action="{{ route('admin.users.index') }}" class="flex flex-wrap items-end gap-3">
                    <div class="min-w-[220px] flex-1">
                        <input type="text" name="search" value="{{ $search }}" placeholder="Cari nama atau email" class="field py-2">
                    </div>
                    <x-ui.button type="submit" variant="ghost">Cari</x-ui.button>
                    @if ($search !== '')
                        <a href="{{ route('admin.users.index') }}" class="link text-xs">Reset</a>
                    @endif
                </form>
            </div>

            @if ($users->isEmpty())
                <x-ui.empty message="Belum ada akun pengelola yang cocok." />
            @else
                <div class="divide-y divide-line">
                    @foreach ($users as $user)
                        <details class="group">
                            <summary class="flex cursor-pointer flex-wrap items-center justify-between gap-3 px-6 py-4 hover:bg-slate-50">
                                <div class="min-w-0">
                                    <p class="text-[13px] font-semibold">{{ $user->name }} @if ($user->is(auth()->user())) <span class="text-[11px] font-medium text-muted">(Anda)</span>@endif</p>
                                    <p class="truncate text-[11px] text-muted">{{ $user->email }}</p>
                                </div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <x-ui.badge tone="{{ $user->isAdmin() ? 'accent' : 'quiet' }}">{{ $user->roleLabel() }}</x-ui.badge>
                                    <x-ui.badge tone="{{ $user->two_factor_confirmed_at ? 'live' : 'warn' }}">{{ $user->two_factor_confirmed_at ? '2FA aktif' : '2FA belum' }}</x-ui.badge>
                                    @if ($user->canAccessAdmin() && ! $user->isAdmin())
                                        <span class="text-[11px] text-muted">{{ $user->properties->count() }} properti</span>
                                    @endif
                                </div>
                            </summary>

                            <form method="POST" action="{{ route('admin.users.update', $user) }}" class="grid gap-5 border-t border-line bg-slate-50/60 px-6 py-5 sm:grid-cols-2">
                                @csrf
                                @method('PUT')
                                <x-ui.field label="Nama">
                                    <input type="text" name="name" value="{{ $user->name }}" required class="field">
                                </x-ui.field>
                                <x-ui.field label="Email">
                                    <input type="email" name="email" value="{{ $user->email }}" required class="field">
                                </x-ui.field>
                                <x-ui.field label="Telepon">
                                    <input type="text" name="phone" value="{{ $user->phone }}" class="field">
                                </x-ui.field>
                                <x-ui.field label="Peran">
                                    <select name="role" class="field">
                                        @foreach ($roles as $value => $label)
                                            <option value="{{ $value }}" @selected($user->role === $value)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </x-ui.field>
                                <x-ui.field label="Password baru" hint="Kosongkan bila tidak ingin mengganti password.">
                                    <input type="password" name="password" minlength="8" class="field">
                                </x-ui.field>
                                <div class="sm:col-span-2">
                                    <p class="mb-2 block text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Akses properti (owner/staff)</p>
                                    <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                                        @foreach ($properties as $property)
                                            <label class="flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                                                <input type="checkbox" name="property_ids[]" value="{{ $property->id }}" @checked($user->properties->contains('id', $property->id)) class="rounded border-slate-300">
                                                <span class="truncate">{{ $property->name }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                                <div class="sm:col-span-2">
                                    <x-ui.button type="submit">Simpan perubahan</x-ui.button>
                                </div>
                            </form>
                        </details>
                    @endforeach
                </div>

                <div class="border-t border-line px-5 py-4">{{ $users->links() }}</div>
            @endif
        </x-ui.panel>
    </div>
</x-app-layout>
