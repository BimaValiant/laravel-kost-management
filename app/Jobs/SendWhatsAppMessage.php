<?php

namespace App\Jobs;

use App\Services\WhatsAppService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

class SendWhatsAppMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    /** @var array<int, int> */
    public array $backoff = [10, 30, 60];

    public function __construct(
        public readonly string $target,
        public readonly string $message,
    ) {}

    public function handle(WhatsAppService $whatsapp): void
    {
        // Nothing to do when the gateway is disabled (local/testing). Avoid
        // burning retries for a configuration that will not change per attempt.
        if (! $whatsapp->isConfigured()) {
            return;
        }

        if (! $whatsapp->send($this->target, $this->message)) {
            throw new RuntimeException('Failed to send WhatsApp message through the gateway.');
        }
    }
}
