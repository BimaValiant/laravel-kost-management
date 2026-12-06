<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Invoice;
use App\Services\AuditLogger;
use App\Services\NotificationService;
use App\Services\WhatsAppService;
use Illuminate\Console\Command;

class MarkOverdueInvoicesCommand extends Command
{
    protected $signature = 'invoices:mark-overdue
                            {--date= : Date to evaluate (Y-m-d), defaults to today}';

    protected $description = 'Mark unpaid invoices past their due date as overdue';

    public function handle(NotificationService $notifications, WhatsAppService $whatsapp): int
    {
        $date = $this->option('date')
            ? now()->parse($this->option('date'))->startOfDay()
            : now()->startOfDay();

        $invoices = Invoice::query()
            ->whereIn('status', [Invoice::STATUS_UNPAID, Invoice::STATUS_PARTIAL])
            ->whereDate('due_date', '<', $date->toDateString())
            ->with('contract.user')
            ->get();

        $lateFeeConfig = (float) config('billing.late_fee_amount', 0);
        $lateFeeType = (string) config('billing.late_fee_type', 'fixed');

        foreach ($invoices as $invoice) {
            $oldAdditionalFee = (float) $invoice->additional_fee;
            $oldTotal = (float) $invoice->total_amount;
            $updates = ['status' => Invoice::STATUS_OVERDUE];

            if ($lateFeeConfig > 0) {
                $penalty = $lateFeeType === 'percent'
                    ? round((float) $invoice->base_amount * ($lateFeeConfig / 100))
                    : $lateFeeConfig;

                if ($penalty > 0) {
                    $newAdditionalFee = $oldAdditionalFee + $penalty;
                    $newTotal = (float) $invoice->base_amount + $newAdditionalFee;
                    $existingNote = trim((string) $invoice->additional_note);
                    $note = $existingNote !== ''
                        ? $existingNote.'; Denda keterlambatan otomatis'
                        : 'Denda keterlambatan otomatis';

                    $updates['additional_fee'] = $newAdditionalFee;
                    $updates['total_amount'] = $newTotal;
                    $updates['additional_note'] = $note;
                }
            }

            $invoice->update($updates);

            if (isset($updates['additional_fee'])) {
                AuditLogger::record(
                    AuditLog::EVENT_INVOICE_UPDATED,
                    $invoice,
                    "Denda keterlambatan otomatis diterapkan pada tagihan {$invoice->invoice_number}.",
                    [
                        'additional_fee' => (string) $oldAdditionalFee,
                        'total_amount' => (string) $oldTotal,
                    ],
                    [
                        'additional_fee' => (string) $invoice->additional_fee,
                        'total_amount' => (string) $invoice->total_amount,
                    ],
                );
            }

            $notifications->invoiceOverdue($invoice);
            $whatsapp->notifyInvoiceOverdue($invoice);
        }

        $this->info(sprintf('Invoice overdue: %d tagihan diperbarui.', $invoices->count()));

        return self::SUCCESS;
    }
}
