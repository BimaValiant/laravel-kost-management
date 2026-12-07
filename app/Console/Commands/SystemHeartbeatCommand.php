<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class SystemHeartbeatCommand extends Command
{
    protected $signature = 'system:heartbeat';

    protected $description = 'Record a scheduler heartbeat used by the system monitor';

    public function handle(): int
    {
        Cache::put('system.scheduler.heartbeat', now()->toIso8601String(), now()->addDays(7));

        $this->info('Scheduler heartbeat recorded at '.now()->toDateTimeString().'.');

        return self::SUCCESS;
    }
}
