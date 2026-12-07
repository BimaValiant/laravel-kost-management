<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/**
 * A tiny job the monitor dispatches to prove that a queue worker is alive.
 */
class QueueHeartbeatJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 10;

    public function handle(): void
    {
        Cache::put('system.queue.heartbeat', now()->toIso8601String(), now()->addDays(7));
    }
}
