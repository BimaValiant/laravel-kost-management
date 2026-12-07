<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Services\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

class BackupDatabaseCommand extends Command
{
    protected $signature = 'system:backup';

    protected $description = 'Create and prune local database backups';

    public function handle(): int
    {
        $disk = Storage::disk('local');
        $directory = 'backups';

        if (! $disk->exists($directory)) {
            $disk->makeDirectory($directory);
        }

        $connection = DB::connection();
        $driver = $connection->getDriverName();
        $timestamp = now()->format('Ymd-His');
        $path = $disk->path($directory);

        try {
            $filename = match ($driver) {
                'sqlite' => $this->backupSqlite($connection->getDatabaseName(), $path, $timestamp),
                'mysql', 'mariadb' => $this->backupMysql($connection, $path, $timestamp),
                'pgsql' => $this->backupPostgres($connection, $path, $timestamp),
                default => throw new \RuntimeException("Driver database {$driver} belum didukung untuk backup otomatis."),
            };
        } catch (\Throwable $exception) {
            report($exception);

            AuditLogger::record(
                AuditLog::EVENT_BACKUP_FAILED,
                null,
                'Backup database gagal: '.$exception->getMessage(),
                [],
                ['driver' => $driver],
            );

            $this->error('Backup gagal: '.$exception->getMessage());

            return self::FAILURE;
        }

        $deleted = $this->prune($disk, $directory);
        $size = $disk->size($directory.'/'.$filename);

        AuditLogger::record(
            AuditLog::EVENT_BACKUP_CREATED,
            null,
            "Backup database {$filename} dibuat (".number_format($size / 1024, 1).' KB).',
            [],
            [
                'file' => $filename,
                'driver' => $driver,
                'bytes' => $size,
                'pruned' => $deleted,
            ],
        );

        $this->info("Backup {$filename} dibuat (".number_format($size / 1024, 1).' KB).');

        if ($deleted > 0) {
            $this->line("{$deleted} backup lama dihapus.");
        }

        return self::SUCCESS;
    }

    private function backupSqlite(string $database, string $directory, string $timestamp): string
    {
        if (! is_file($database)) {
            throw new \RuntimeException("File database SQLite tidak ditemukan: {$database}");
        }

        $filename = "backup-{$timestamp}.sqlite";
        $target = $directory.DIRECTORY_SEPARATOR.$filename;

        if (! @copy($database, $target)) {
            throw new \RuntimeException('Gagal menyalin file database SQLite.');
        }

        return $filename;
    }

    private function backupMysql(\Illuminate\Database\Connection $connection, string $directory, string $timestamp): string
    {
        $filename = "backup-{$timestamp}.sql";
        $process = new Process([
            'mysqldump',
            '--single-transaction',
            '--quick',
            '--host='.($connection->getConfig('host') ?: '127.0.0.1'),
            '--port='.($connection->getConfig('port') ?: '3306'),
            '--user='.($connection->getConfig('username') ?: 'root'),
            $connection->getConfig('database'),
        ], null, ['MYSQL_PWD' => (string) ($connection->getConfig('password') ?? '')]);

        $process->setTimeout(300)->run();

        if (! $process->isSuccessful()) {
            throw new \RuntimeException(trim($process->getErrorOutput()) ?: 'mysqldump gagal dijalankan.');
        }

        file_put_contents($directory.DIRECTORY_SEPARATOR.$filename, $process->getOutput());

        return $filename;
    }

    private function backupPostgres(\Illuminate\Database\Connection $connection, string $directory, string $timestamp): string
    {
        $filename = "backup-{$timestamp}.sql";

        $process = new Process([
            'pg_dump',
            '--host='.($connection->getConfig('host') ?: '127.0.0.1'),
            '--port='.($connection->getConfig('port') ?: '5432'),
            '--username='.($connection->getConfig('username') ?: 'postgres'),
            '--no-owner',
            '--no-privileges',
            $connection->getConfig('database'),
        ], null, ['PGPASSWORD' => (string) ($connection->getConfig('password') ?? '')]);

        $process->setTimeout(300)->run();

        if (! $process->isSuccessful()) {
            throw new \RuntimeException(trim($process->getErrorOutput()) ?: 'pg_dump gagal dijalankan.');
        }

        file_put_contents($directory.DIRECTORY_SEPARATOR.$filename, $process->getOutput());

        return $filename;
    }

    private function prune(\Illuminate\Filesystem\FilesystemAdapter $disk, string $directory): int
    {
        $keepDays = max(1, (int) config('security.backup_keep_days', 14));
        $threshold = now()->subDays($keepDays)->getTimestamp();
        $deleted = 0;

        foreach ($disk->files($directory) as $file) {
            if ($disk->lastModified($file) < $threshold) {
                $disk->delete($file);
                $deleted++;
            }
        }

        return $deleted;
    }
}
