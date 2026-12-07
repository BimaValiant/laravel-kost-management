<?php

namespace App\Services;

use App\Models\Contract;
use App\Models\Invoice;
use Illuminate\Database\UniqueConstraintViolationException;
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
    public function generate(string $month, ?array $propertyIds = null): array
    {
        $billingMonth = parse_month($month);
        $billingMonthStart = $billingMonth->copy()->startOfMonth();
        $billingMonthEnd = $billingMonth->copy()->endOfMonth();
        $created = 0;
        $skipped = 0;
        $newInvoices = [];

        DB::transaction(function () use ($billingMonthStart, $billingMonthEnd, $propertyIds, &$created, &$skipped, &$newInvoices) {
            Contract::where('status', Contract::STATUS_ACTIVE)
                ->when($propertyIds !== null, fn ($query) => $query->whereHas('room', fn ($roomQuery) => $roomQuery->whereIn('property_id', $propertyIds)))
                // Only bill contracts whose rental period overlaps the billing month.
                // Without this, future contracts (not yet started) and contracts that
                // already ended would still receive an invoice.
                ->whereDate('start_date', '<=', $billingMonthEnd->toDateString())
                ->whereDate('end_date', '>=', $billingMonthStart->toDateString())
                ->with('room')
                ->orderBy('id')
                ->chunkById(100, function ($contracts) use ($billingMonthStart, $billingMonthEnd, &$created, &$skipped, &$newInvoices) {
                    foreach ($contracts as $contract) {
                        $period = $this->resolvePeriod($contract, $billingMonthStart, $billingMonthEnd);

                        // Kontrak dengan periode tidak valid (mis. tanggal selesai
                        // lebih awal dari tanggal mulai) tidak boleh menghasilkan tagihan.
                        if ($period === null) {
                            $skipped++;

                            continue;
                        }

                        $exists = Invoice::where('contract_id', $contract->id)
                            ->whereDate('billing_month', $billingMonthStart->toDateString())
                            ->exists();

                        if ($exists) {
                            $skipped++;

                            continue;
                        }

                        try {
                            $invoice = Invoice::create([
                                'contract_id' => $contract->id,
                                'invoice_number' => $this->uniqueInvoiceNumber(),
                                'billing_month' => $billingMonthStart->toDateString(),
                                'period_start' => $period['start']->toDateString(),
                                'period_end' => $period['end']->toDateString(),
                                'is_prorated' => $period['is_prorated'],
                                'proration_days' => $period['proration_days'],
                                'base_amount' => $period['base_amount'],
                                'additional_fee' => 0,
                                'total_amount' => $period['base_amount'],
                                'amount_paid' => 0,
                                'due_date' => $period['due_date']->toDateString(),
                                'status' => Invoice::STATUS_UNPAID,
                            ]);
                        } catch (UniqueConstraintViolationException $exception) {
                            // Another process (web request or scheduler) inserted the
                            // same contract/month between the check above and this
                            // insert. The unique index is the final guard; treat it
                            // as "already generated" instead of failing the run.
                            $duplicate = Invoice::where('contract_id', $contract->id)
                                ->whereDate('billing_month', $billingMonthStart->toDateString())
                                ->lockForUpdate()
                                ->first();

                            if ($duplicate === null) {
                                // A different unique constraint was violated
                                // (e.g. an invoice number collision); surface it.
                                throw $exception;
                            }

                            $skipped++;

                            continue;
                        }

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

    /**
     * Hitung periode yang ditagihkan, termasuk prorata untuk bulan pertama.
     *
     * @return array{start: Carbon, end: Carbon, due_date: Carbon, is_prorated: bool, proration_days: int|null, base_amount: float}|null
     */
    private function resolvePeriod(Contract $contract, Carbon $billingMonthStart, Carbon $billingMonthEnd): ?array
    {
        $contractStart = $contract->start_date?->copy()->startOfDay();
        $contractEnd = $contract->end_date?->copy()->startOfDay();

        if (! $contractStart || ! $contractEnd || $contractEnd->lt($contractStart)) {
            return null;
        }

        $periodStart = $contractStart->gt($billingMonthStart) ? $contractStart->copy() : $billingMonthStart->copy();
        $periodEnd = $contractEnd->lt($billingMonthEnd) ? $contractEnd->copy() : $billingMonthEnd->copy();

        if ($periodStart->gt($periodEnd)) {
            return null;
        }

        // Prorata hanya untuk bulan pertama kontrak ketika penghuni masuk
        // setelah tanggal 1. Bulan berikutnya ditagih penuh.
        $isProrated = $contractStart->isSameMonth($billingMonthStart) && $contractStart->day > 1;
        $daysInMonth = $billingMonthStart->daysInMonth;
        $prorationDays = $isProrated
            ? (int) $periodStart->diffInDays($periodEnd) + 1
            : null;
        $baseAmount = $isProrated
            ? round($contract->rent() * $prorationDays / $daysInMonth, 2)
            : $contract->rent();

        $dueDate = $billingMonthStart->copy()->day(min($contract->due_day, $daysInMonth));

        // Jatuh tempo tidak boleh mendahului periode sewa dimulai.
        if ($dueDate->lt($periodStart)) {
            $dueDate = $periodStart->copy();
        }

        return [
            'start' => $periodStart,
            'end' => $periodEnd,
            'due_date' => $dueDate,
            'is_prorated' => $isProrated,
            'proration_days' => $prorationDays,
            'base_amount' => $baseAmount,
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
