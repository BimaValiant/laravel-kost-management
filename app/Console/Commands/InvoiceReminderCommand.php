<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Services\NotificationService;
use App\Services\WhatsAppService;
use Illuminate\Console\Command;

class InvoiceReminderCommand extends Command
{
    protected $signature = 'invoices:remind
                            {--days=3 : Number of days before due date}
                            {--month= : Optional billing month (Y-m)}';

    protected $description = 'Queue WhatsApp reminders for unpaid invoices due in N days (default: H-3)';

    public function handle(WhatsAppService $whatsapp, NotificationService $notifications): int
    {
        $days = max(0, (int) $this->option('days'));
        $targetDate = now()->startOfDay()->addDays($days);

        $query = Invoice::query()
            ->whereIn('status', [Invoice::STATUS_UNPAID, Invoice::STATUS_OVERDUE, Invoice::STATUS_PARTIAL])
            ->whereDate('due_date', $targetDate->toDateString())
            ->with('contract.user');

        if ($month = $this->option('month')) {
            $query->whereDate('billing_month', parse_month($month)->toDateString());
        }

        $invoices = $query->orderBy('due_date')->get();
        $sent = 0;

        foreach ($invoices as $invoice) {
            if ($whatsapp->notifyReminder($invoice)) {
                $sent++;
            }

            $notifications->invoiceReminder($invoice);
        }

        $this->info(sprintf(
            'Pengingat H-%d: %d tagihan ditemukan, %d pesan WhatsApp masuk antrean.',
            $days,
            $invoices->count(),
            $sent,
        ));

        return self::SUCCESS;
    }
}
