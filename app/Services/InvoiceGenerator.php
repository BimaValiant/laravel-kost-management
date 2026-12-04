<?php

namespace App\Services;

use App\Models\Contract;
use App\Models\Invoice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class InvoiceGenerator
{
    public function __construct(
        private WhatsAppService $whatsapp,
        private NotificationService $notifications,
    ) {}

    /**
     * Generate monthly invoices for every active contract.
     * Existing invoices for the same contract and billing month are skipped.
     *
     * @return array{created: int, skipped: int, month: Carbon}
     */
    public function generate(string $month): array
    {
        $billingMonth = parse_month($month);
        $billingMonthEnd = $billingMonth->copy()->endOfMonth();
        $created = 0;
        $skipped = 0;
        $newInvoices = [];

        DB::transaction(function () use ($billingMonth, $billingMonthEnd, &$created, &$skipped, &$newInvoices) {
            Contract::where('status', Contract::STATUS_ACTIVE)
                // Only bill contracts whose rental period overlaps the billing month.
                // Without this, future contracts (not yet started) and contracts that
                // already ended would still receive an invoice.
                ->whereDate('start_date', '<=', $billingMonthEnd->toDateString())
                ->whereDate('end_date', '>=', $billingMonth->toDateString())
                ->with('room')
                ->orderBy('id')
                ->chunkById(100, function ($contracts) use ($billingMonth, &$created, &$skipped, &$newInvoices) {
                    foreach ($contracts as $contract) {
                        $exists = Invoice::where('contract_id', $contract->id)
                            ->whereDate('billing_month', $billingMonth->toDateString())
                            ->exists();

                        if ($exists) {
                            $skipped++;

                            continue;
                        }

                        $invoice = Invoice::create([
                            'contract_id' => $contract->id,
                            'invoice_number' => $this->uniqueInvoiceNumber(),
                            'billing_month' => $billingMonth->toDateString(),
                            'base_amount' => $contract->rent_amount,
                            'additional_fee' => 0,
                            'total_amount' => $contract->rent_amount,
                            'due_date' => $billingMonth->copy()
                                ->day(min($contract->due_day, $billingMonth->daysInMonth))
                                ->toDateString(),
                            'status' => Invoice::STATUS_UNPAID,
                        ]);

                        $newInvoices[] = $invoice->load('contract.user');
                        $created++;
                    }
                });
        });

        // Notify after the transaction is committed, so no message is sent for rolled-back invoices.
        foreach ($newInvoices as $invoice) {
            $this->whatsapp->notifyNewInvoice($invoice);
            $this->notifications->invoiceCreated($invoice);
        }

        return [
            'created' => $created,
            'skipped' => $skipped,
            'month' => $billingMonth,
        ];
    }

    private function uniqueInvoiceNumber(): string
    {
        do {
            $number = Invoice::generateInvoiceNumber();
        } while (Invoice::where('invoice_number', $number)->exists());

        return $number;
    }
}
