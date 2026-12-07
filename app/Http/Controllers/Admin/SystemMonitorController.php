<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\QueueHeartbeatJob;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Cron\CronExpression;

class SystemMonitorController extends Controller
{
    public function index(Request $request): View
    {
        $disk = Storage::disk('local');
        $backups = collect($disk->exists('backups') ? $disk->files('backups') : [])
            ->map(fn (string $path) => [
                'name' => basename($path),
                'size' => $disk->size($path),
                'modified_at' => Carbon::createFromTimestamp($disk->lastModified($path)),
            ])
            ->sortByDesc('modified_at')
            ->values();

        $pendingJobs = Schema::hasTable('jobs') ? DB::table('jobs')->count() : 0;
        $oldestJob = Schema::hasTable('jobs')
            ? DB::table('jobs')->min('available_at')
            : null;

        $failedJobs = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;
        $failedJobRows = Schema::hasTable('failed_jobs')
            ? DB::table('failed_jobs')->latest('failed_at')->limit(10)->get()
            : collect();

        $schedule = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->map(function ($event) {
                $command = $event->command ?: $event->description ?: 'Closure';

                try {
                    $nextRun = Carbon::instance(
                        (new CronExpression($event->expression))->getNextRunDate(now())
                    );
                } catch (\Throwable) {
                    $nextRun = null;
                }

                return [
                    'command' => collect(explode(' ', $command))
                        ->reject(fn ($part) => str_contains($part, 'artisan'))
                        ->implode(' '),
                    'expression' => $event->expression,
                    'next_run_at' => $nextRun,
                    'description' => $event->description,
                ];
            })
            ->sortBy('next_run_at')
            ->values();

        return view('admin.system.index', [
            'schedulerHeartbeat' => $this->date(Cache::get('system.scheduler.heartbeat')),
            'queueHeartbeat' => $this->date(Cache::get('system.queue.heartbeat')),
            'pendingJobs' => $pendingJobs,
            'oldestJobAt' => $oldestJob ? Carbon::createFromTimestamp((int) $oldestJob) : null,
            'failedJobs' => $failedJobs,
            'failedJobRows' => $failedJobRows,
            'backups' => $backups,
            'schedule' => $schedule,
            'backupKeepDays' => (int) config('security.backup_keep_days', 14),
            'queueConnection' => config('queue.default'),
            'databaseDriver' => DB::connection()->getDriverName(),
            'recentSecurityLogs' => AuditLog::query()
                ->where('event', 'like', 'system.%')
                ->orWhere('event', 'like', 'security.%')
                ->latest()
                ->limit(10)
                ->get(),
            'admins' => User::query()
                ->whereIn('role', User::ADMIN_ROLES)
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'role', 'two_factor_confirmed_at']),
        ]);
    }

    public function backup(Request $request): RedirectResponse
    {
        $exitCode = Artisan::call('system:backup');
        $output = trim(Artisan::output());

        if ($exitCode !== 0) {
            return back()->with('error', $output ?: 'Backup database gagal. Periksa log aplikasi.');
        }

        return back()->with('success', $output ?: 'Backup database berhasil dibuat.');
    }

    public function queueHeartbeat(Request $request): RedirectResponse
    {
        QueueHeartbeatJob::dispatch();

        return back()->with('success', 'Ping antrean dikirim. Status akan berubah setelah worker memproses job.');
    }

    public function retryFailed(Request $request): RedirectResponse
    {
        if (! Schema::hasTable('failed_jobs')) {
            return back()->with('error', 'Tabel failed_jobs tidak tersedia.');
        }

        Artisan::call('queue:retry', ['id' => ['all']]);
        $output = trim(Artisan::output());

        return back()->with('success', $output ?: 'Semua job gagal dijadwalkan ulang.');
    }

    private function date(mixed $value): ?Carbon
    {
        if (! $value) {
            return null;
        }

        try {
            return Carbon::parse((string) $value);
        } catch (\Throwable) {
            return null;
        }
    }
}
