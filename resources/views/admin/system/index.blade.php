<x-app-layout>
    <x-slot name="header">
        <h1 class="display text-4xl leading-none sm:text-5xl">Monitoring sistem</h1>
    </x-slot>

    <div class="space-y-7">
        @include('admin.partials.messages')

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <x-ui.stat
                label="Scheduler"
                :value="$schedulerHeartbeat?->diffForHumans() ?? 'Belum pernah'"
                :note="$schedulerHeartbeat ? 'Heartbeat '.$schedulerHeartbeat->format('d M Y H:i:s') : 'Jalankan php artisan schedule:work atau cron setiap menit.'"
                :tone="$schedulerHeartbeat && $schedulerHeartbeat->gt(now()->subMinutes(5)) ? 'accent' : 'alert'"
                icon="clock" />
            <x-ui.stat
                label="Queue worker"
                :value="$queueHeartbeat?->diffForHumans() ?? 'Belum pernah'"
                :note="$queueHeartbeat ? 'Heartbeat '.$queueHeartbeat->format('d M Y H:i:s') : 'Kirim ping antrean setelah worker berjalan.'"
                :tone="$queueHeartbeat && $queueHeartbeat->gt(now()->subMinutes(15)) ? 'accent' : 'alert'"
                icon="bolt" />
            <x-ui.stat
                label="Job menunggu"
                :value="number_format($pendingJobs)"
                :note="$oldestJobAt ? 'Tertua sejak '.$oldestJobAt->diffForHumans() : 'Tidak ada job tertunda.'"
                :tone="$pendingJobs > 0 ? 'alert' : 'default'"
                icon="settings" />
            <x-ui.stat
                label="Job gagal"
                :value="number_format($failedJobs)"
                :note="$failedJobs > 0 ? 'Periksa dan jalankan ulang dari panel di bawah.' : 'Tidak ada job gagal.'"
                :tone="$failedJobs > 0 ? 'alert' : 'default'"
                icon="close" />
        </div>

        <div class="grid gap-5 lg:grid-cols-2">
            <x-ui.panel title="Kesehatan layanan" eyebrow="01 / Status">
                <dl class="space-y-4 text-sm">
                    <div class="flex items-center justify-between gap-4">
                        <dt class="text-muted">Koneksi queue</dt>
                        <dd class="font-semibold">{{ $queueConnection }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-4">
                        <dt class="text-muted">Driver database</dt>
                        <dd class="font-semibold">{{ $databaseDriver }}</dd>
                    </div>
                    @php $latestBackup = $backups->first(); @endphp
                    <div class="flex items-center justify-between gap-4">
                        <dt class="text-muted">Backup terakhir</dt>
                        <dd class="font-semibold">{{ $latestBackup ? $latestBackup['modified_at']->diffForHumans() : 'Belum ada' }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-4">
                        <dt class="text-muted">Retensi backup</dt>
                        <dd class="font-semibold">{{ $backupKeepDays }} hari</dd>
                    </div>
                </dl>

                <div class="mt-6 flex flex-wrap gap-2 border-t border-line pt-5">
                    <form method="POST" action="{{ route('admin.system.backup') }}">
                        @csrf
                        <x-ui.button type="submit">
                            <x-ui.icon name="download" /> Backup sekarang
                        </x-ui.button>
                    </form>
                    <form method="POST" action="{{ route('admin.system.queue-heartbeat') }}">
                        @csrf
                        <x-ui.button type="submit" variant="ghost">
                            <x-ui.icon name="bolt" /> Ping queue
                        </x-ui.button>
                    </form>
                    @if ($failedJobs > 0)
                        <form method="POST" action="{{ route('admin.system.retry-failed') }}">
                            @csrf
                            <x-ui.button type="submit" variant="ghost">
                                <x-ui.icon name="arrow-right" /> Jalankan ulang job gagal
                            </x-ui.button>
                        </form>
                    @endif
                </div>
            </x-ui.panel>

            <x-ui.panel title="Jadwal otomatis" eyebrow="02 / Scheduler" flush>
                @if ($schedule->isEmpty())
                    <x-ui.empty message="Belum ada jadwal otomatis." />
                @else
                    <div class="max-h-[340px] overflow-auto">
                        <table class="table-ui">
                            <thead>
                                <tr>
                                    <th class="th-ui">Perintah</th>
                                    <th class="th-ui">Cron</th>
                                    <th class="th-ui text-right">Berikutnya</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($schedule as $item)
                                    <tr class="row-hover">
                                        <td class="td-ui">
                                            <p class="font-mono text-[11px] text-slate-700">{{ $item['command'] }}</p>
                                        </td>
                                        <td class="td-ui"><code class="text-[11px] text-muted">{{ $item['expression'] }}</code></td>
                                        <td class="td-ui whitespace-nowrap text-right text-[11px] tabular-nums text-muted">
                                            {{ $item['next_run_at']?->format('d M H:i') ?? '—' }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-ui.panel>
        </div>

        <div class="grid gap-5 lg:grid-cols-2">
            <x-ui.panel title="Arsip backup" eyebrow="03 / Pemulihan" flush>
                @if ($backups->isEmpty())
                    <x-ui.empty message="Belum ada backup. Buat backup pertama dari panel kesehatan layanan." />
                @else
                    <table class="table-ui">
                        <thead>
                            <tr>
                                <th class="th-ui">File</th>
                                <th class="th-ui text-right">Ukuran</th>
                                <th class="th-ui text-right">Dibuat</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($backups as $backup)
                                <tr class="row-hover">
                                    <td class="td-ui"><p class="text-[12px] font-semibold">{{ $backup['name'] }}</p></td>
                                    <td class="td-ui text-right text-xs tabular-nums text-muted">{{ number_format($backup['size'] / 1024, 1) }} KB</td>
                                    <td class="td-ui whitespace-nowrap text-right text-[11px] tabular-nums text-muted">{{ $backup['modified_at']->format('d M Y H:i') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </x-ui.panel>

            <x-ui.panel title="Keamanan akun" eyebrow="04 / Akses">
                @if ($admins->isEmpty())
                    <p class="text-sm text-muted">Belum ada akun pengelola.</p>
                @else
                    <ul class="divide-y divide-line">
                        @foreach ($admins as $admin)
                            <li class="flex items-start justify-between gap-4 py-3 first:pt-0 last:pb-0">
                                <div class="min-w-0">
                                    <p class="truncate text-[13px] font-semibold">{{ $admin->name }}</p>
                                    <p class="truncate text-[11px] text-muted">{{ $admin->email }} &middot; {{ $admin->roleLabel() }}</p>
                                </div>
                                @if ($admin->two_factor_confirmed_at)
                                    <x-ui.badge tone="live">2FA aktif</x-ui.badge>
                                @else
                                    <x-ui.badge tone="warn">2FA belum aktif</x-ui.badge>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.panel>
        </div>

        <x-ui.panel title="Log sistem terbaru" eyebrow="05 / Audit" flush>
            @if ($recentSecurityLogs->isEmpty())
                <x-ui.empty message="Belum ada aktivitas keamanan atau sistem." />
            @else
                <table class="table-ui">
                    <thead>
                        <tr>
                            <th class="th-ui">Waktu</th>
                            <th class="th-ui">Peristiwa</th>
                            <th class="th-ui">Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($recentSecurityLogs as $log)
                            <tr class="row-hover">
                                <td class="td-ui whitespace-nowrap text-[11px] tabular-nums text-muted">{{ $log->created_at->format('d M H:i') }}</td>
                                <td class="td-ui text-xs font-semibold">{{ $log->label() }}</td>
                                <td class="td-ui text-xs text-muted">{{ $log->description }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </x-ui.panel>
    </div>
</x-app-layout>
