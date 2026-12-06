<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Applies a Midtrans transaction status to an invoice.
 *
 * Both the webhook controller and the reconciliation command use this service
 * so a status fetched from the Midtrans API is handled exactly like a webhook.
 */
class MidtransPaymentProcessor
{
    public function __construct(
        private WhatsAppService $whatsapp,
        private NotificationService $notifications,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array{outcome: string, invoice_status: string}
     */
    public function process(Invoice $invoice, array $payload, bool $logNoop = true): array
    {
        $status = (string) ($payload['transaction_status'] ?? '');
        $fraudStatus = (string) ($payload['fraud_status'] ?? 'accept');
        $orderId = (string) ($payload['order_id'] ?? $invoice->midtrans_order_id ?? '');

        // Invoice yang sudah dibatalkan/di-void tidak boleh berubah statusnya
        // karena pembayaran yang datang belakangan.
        if ($invoice->isClosed()) {
            Log::warning('Midtrans status ignored: invoice is cancelled/void.', [
                'order_id' => $orderId,
                'invoice_id' => $invoice->id,
                'transaction_status' => $status,
            ]);

            return ['outcome' => 'ignored', 'invoice_status' => $invoice->status];
        }

        if ($this->isPaidStatus($status, $fraudStatus)) {
            return $this->handlePaid($invoice, $orderId, $status, $payload, $logNoop);
        }

        if ($this->isPendingStatus($status, $fraudStatus)) {
            return $this->handlePending($invoice, $orderId, $status, $logNoop);
        }

        if ($this->isReversedStatus($status)) {
            return $this->handleReversed($invoice, $orderId, $status, $payload, $logNoop);
        }

        if ($this->isFailedStatus($status)) {
            return $this->handleFailed($invoice, $orderId, $status, $logNoop);
        }

        Log::info('Midtrans status ignored: unhandled status.', [
            'order_id' => $orderId,
            'invoice_id' => $invoice->id,
            'transaction_status' => $status,
            'fraud_status' => $fraudStatus,
        ]);

        return ['outcome' => 'ignored', 'invoice_status' => $invoice->fresh()->status];
    }

    /**
     * Preview what process() would do without writing anything.
     *
     * @param  array<string, mixed>  $payload
     * @return array{outcome: string, invoice_status: string}
     */
    public function preview(Invoice $invoice, array $payload): array
    {
        $status = (string) ($payload['transaction_status'] ?? '');
        $fraudStatus = (string) ($payload['fraud_status'] ?? 'accept');

        if ($invoice->isClosed()) {
            return ['outcome' => 'ignored', 'invoice_status' => $invoice->status];
        }

        if ($this->isPaidStatus($status, $fraudStatus)) {
            return [
                'outcome' => $invoice->isPaid() ? 'already_paid' : 'paid',
                'invoice_status' => Invoice::STATUS_PAID,
            ];
        }

        if ($this->isPendingStatus($status, $fraudStatus)) {
            return ['outcome' => 'pending', 'invoice_status' => $invoice->status];
        }

        if ($this->isReversedStatus($status)) {
            return $invoice->isPaid() || $invoice->isPartial()
                ? ['outcome' => 'reversed', 'invoice_status' => $invoice->unpaidStatus()]
                : ['outcome' => 'ignored', 'invoice_status' => $invoice->status];
        }

        if ($this->isFailedStatus($status)) {
            return $invoice->isPaid()
                ? ['outcome' => 'ignored', 'invoice_status' => Invoice::STATUS_PAID]
                : ['outcome' => 'failed', 'invoice_status' => $invoice->unpaidStatus()];
        }

        return ['outcome' => 'ignored', 'invoice_status' => $invoice->status];
    }

    /**
     * Make sure the amount reported by Midtrans matches the amount that was
     * requested from Snap (the remaining balance for partially paid invoices).
     *
     * @param  array<string, mixed>  $payload
     */
    public function grossAmountMatches(Invoice $invoice, array $payload): bool
    {
        if (! isset($payload['gross_amount']) || ! is_scalar($payload['gross_amount'])) {
            return false;
        }

        $expected = $invoice->isPartial()
            ? $invoice->remainingAmount()
            : (float) $invoice->total_amount;

        return (int) round((float) $payload['gross_amount']) === (int) round($expected);
    }

    private function isPaidStatus(string $status, string $fraudStatus): bool
    {
        return in_array($status, ['settlement', 'capture'], true) && $fraudStatus === 'accept';
    }

    private function isPendingStatus(string $status, string $fraudStatus): bool
    {
        return $status === 'pending' || ($status === 'capture' && $fraudStatus === 'challenge');
    }

    private function isFailedStatus(string $status): bool
    {
        return in_array($status, ['deny', 'cancel', 'expire', 'failure'], true);
    }

    private function isReversedStatus(string $status): bool
    {
        return in_array($status, ['refund', 'partial_refund', 'chargeback', 'partial_chargeback'], true);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{outcome: string, invoice_status: string}
     */
    private function handlePaid(Invoice $invoice, string $orderId, string $status, array $payload, bool $logNoop): array
    {
        if ($invoice->isPaid()) {
            if (! $logNoop) {
                Log::info('Midtrans status unchanged: invoice already paid.', [
                    'order_id' => $orderId,
                    'invoice_id' => $invoice->id,
                ]);

                return ['outcome' => 'already_paid', 'invoice_status' => Invoice::STATUS_PAID];
            }

            AuditLogger::record(
                AuditLog::EVENT_INVOICE_PAYMENT_DUPLICATE,
                $invoice,
                "Webhook Midtrans {$status} diterima ulang untuk tagihan {$invoice->invoice_number}; tagihan sudah lunas.",
                ['status' => Invoice::STATUS_PAID],
                ['status' => Invoice::STATUS_PAID, 'order_id' => $orderId, 'transaction_status' => $status],
            );

            Log::info('Midtrans webhook idempotent: invoice already paid.', [
                'order_id' => $orderId,
                'invoice_id' => $invoice->id,
            ]);

            return ['outcome' => 'duplicate', 'invoice_status' => Invoice::STATUS_PAID];
        }

        $previousStatus = $invoice->status;
        $previousAmountPaid = (float) $invoice->amount_paid;
        $grossAmount = (float) ($payload['gross_amount'] ?? $invoice->remainingAmount());
        $transactionId = isset($payload['transaction_id']) ? (string) $payload['transaction_id'] : null;
        $paymentType = isset($payload['payment_type']) ? (string) $payload['payment_type'] : null;
        $settlementTime = $this->parseTime($payload['settlement_time'] ?? null) ?? now();

        // Ledger pembayaran: satu baris per transaksi sukses. updateOrCreate
        // membuat webhook/command rekonsiliasi yang berulang tetap idempoten.
        Payment::updateOrCreate(
            [
                'invoice_id' => $invoice->id,
                'status' => Payment::STATUS_SETTLEMENT,
                'order_id' => $orderId,
            ],
            [
                'amount' => $grossAmount,
                'payment_type' => $paymentType,
                'transaction_id' => $transactionId,
                'settlement_time' => $settlementTime,
                'paid_at' => now(),
                'raw_payload' => $payload,
            ],
        );

        $invoice->update([
            'payment_type' => $paymentType,
            'transaction_id' => $transactionId,
            'settlement_time' => $settlementTime,
        ]);

        $invoice->refreshPaymentStatus();
        $invoice->refresh();

        AuditLogger::record(
            AuditLog::EVENT_INVOICE_PAID_MIDTRANS,
            $invoice,
            "Pembayaran Midtrans untuk tagihan {$invoice->invoice_number} diterima (order {$orderId}).",
            ['status' => $previousStatus, 'amount_paid' => $previousAmountPaid, 'paid_at' => null],
            [
                'status' => $invoice->status,
                'amount_paid' => (float) $invoice->amount_paid,
                'paid_at' => $invoice->paid_at?->toDateTimeString(),
                'order_id' => $orderId,
                'transaction_status' => $status,
                'payment_type' => $paymentType,
                'transaction_id' => $transactionId,
                'settlement_time' => $settlementTime->toDateTimeString(),
            ],
        );

        $this->whatsapp->notifyPaid($invoice->load('contract.user'));
        $this->notifications->invoicePaid($invoice, notifyAdmins: true);

        Log::info('Midtrans status processed: invoice marked paid.', [
            'order_id' => $orderId,
            'invoice_id' => $invoice->id,
            'transaction_status' => $status,
        ]);

        return ['outcome' => 'paid', 'invoice_status' => $invoice->status];
    }

    /**
     * @return array{outcome: string, invoice_status: string}
     */
    private function handlePending(Invoice $invoice, string $orderId, string $status, bool $logNoop): array
    {
        if ($logNoop) {
            AuditLogger::record(
                AuditLog::EVENT_INVOICE_PAYMENT_PENDING,
                $invoice,
                "Midtrans mengirim status pending untuk tagihan {$invoice->invoice_number} (order {$orderId}).",
                ['status' => $invoice->status],
                ['status' => $invoice->status, 'order_id' => $orderId, 'transaction_status' => $status],
            );
        }

        Log::info('Midtrans status processed: pending status, no invoice change.', [
            'order_id' => $orderId,
            'invoice_id' => $invoice->id,
            'transaction_status' => $status,
            'invoice_status' => $invoice->status,
        ]);

        return ['outcome' => 'pending', 'invoice_status' => $invoice->fresh()->status];
    }

    /**
     * Midtrans refund/chargeback berarti dana pembayaran dikembalikan ke penghuni.
     * Tagihan tidak boleh tetap berstatus lunas; kembalikan ke status tagihan awal
     * agar laporan pemasukan dan portal penghuni ikut terkoreksi.
     *
     * @param  array<string, mixed>  $payload
     * @return array{outcome: string, invoice_status: string}
     */
    private function handleReversed(
        Invoice $invoice,
        string $orderId,
        string $status,
        array $payload,
        bool $logNoop,
    ): array {
        $refundAmount = (float) ($payload['refund_amount'] ?? $payload['gross_amount'] ?? $invoice->total_amount);

        if (! $invoice->isPaid() && ! $invoice->isPartial()) {
            if ($logNoop) {
                AuditLogger::record(
                    AuditLog::EVENT_INVOICE_PAYMENT_IGNORED,
                    $invoice,
                    "Webhook Midtrans {$status} diabaikan untuk tagihan {$invoice->invoice_number} yang tidak berstatus lunas.",
                    ['status' => $invoice->status],
                    ['status' => $invoice->status, 'order_id' => $orderId, 'transaction_status' => $status, 'refund_amount' => $refundAmount],
                );

                Log::warning('Midtrans webhook ignored refund/chargeback for unpaid invoice.', [
                    'order_id' => $orderId,
                    'invoice_id' => $invoice->id,
                    'transaction_status' => $status,
                ]);
            }

            return ['outcome' => 'ignored', 'invoice_status' => $invoice->status];
        }

        $previousStatus = $invoice->status;
        $previousPaidAt = $invoice->paid_at;
        $previousAmountPaid = (float) $invoice->amount_paid;
        $previousOrderId = $invoice->midtrans_order_id;
        $transactionId = isset($payload['transaction_id']) ? (string) $payload['transaction_id'] : null;
        $refundTransactionId = $transactionId ?? $invoice->transaction_id;

        // Catat refund di ledger agar nominal dan waktunya dapat diaudit.
        // firstOrCreate membuat webhook refund yang dikirim ulang tidak
        // menggandakan nominal refund.
        Payment::firstOrCreate(
            [
                'invoice_id' => $invoice->id,
                'status' => Payment::STATUS_REFUND,
                'order_id' => $orderId,
                'transaction_id' => $refundTransactionId,
                'amount' => $refundAmount,
            ],
            [
                'payment_type' => isset($payload['payment_type']) ? (string) $payload['payment_type'] : $invoice->payment_type,
                'settlement_time' => $this->parseTime($payload['settlement_time'] ?? null),
                'paid_at' => now(),
                'note' => $status,
                'raw_payload' => $payload,
            ],
        );

        $invoice->update([
            'midtrans_snap_token' => null,
            'midtrans_order_id' => null,
            'payment_type' => null,
            'transaction_id' => null,
            'settlement_time' => null,
            'paid_at' => null,
        ]);

        // Hitung ulang dari ledger: refund penuh mengembalikan tagihan ke
        // belum lunas, sedangkan refund sebagian menyisakan status dibayar
        // sebagian bila masih ada dana yang tidak dikembalikan.
        $invoice->refreshPaymentStatus();
        $invoice->refresh();
        $nextStatus = $invoice->status;

        $isChargeback = str_contains($status, 'chargeback');
        $event = $isChargeback
            ? AuditLog::EVENT_INVOICE_CHARGEBACK
            : AuditLog::EVENT_INVOICE_REFUNDED;
        $label = $isChargeback ? 'chargeback' : 'refund';

        AuditLogger::record(
            $event,
            $invoice,
            "Midtrans memproses {$label} untuk tagihan {$invoice->invoice_number}; status tagihan menjadi {$nextStatus}.",
            [
                'status' => $previousStatus,
                'amount_paid' => $previousAmountPaid,
                'paid_at' => $previousPaidAt?->toDateTimeString(),
                'midtrans_order_id' => $previousOrderId,
            ],
            [
                'status' => $nextStatus,
                'amount_paid' => (float) $invoice->amount_paid,
                'paid_at' => $invoice->paid_at?->toDateTimeString(),
                'midtrans_order_id' => null,
                'order_id' => $orderId,
                'transaction_status' => $status,
                'refund_amount' => $refundAmount,
            ],
        );

        $invoice->load('contract.user');
        $this->whatsapp->notifyPaymentReversed($invoice, $status, $refundAmount);
        $this->notifications->invoicePaymentReversed($invoice, $status, $refundAmount);

        Log::info('Midtrans status processed: payment refunded/charged back, invoice reset.', [
            'order_id' => $orderId,
            'invoice_id' => $invoice->id,
            'transaction_status' => $status,
            'refund_amount' => $refundAmount,
            'invoice_status' => $nextStatus,
        ]);

        return ['outcome' => 'reversed', 'invoice_status' => $nextStatus];
    }

    /**
     * @return array{outcome: string, invoice_status: string}
     */
    private function handleFailed(Invoice $invoice, string $orderId, string $status, bool $logNoop): array
    {
        if ($invoice->isPaid()) {
            if ($logNoop) {
                AuditLogger::record(
                    AuditLog::EVENT_INVOICE_PAYMENT_IGNORED,
                    $invoice,
                    "Webhook Midtrans {$status} diabaikan untuk tagihan {$invoice->invoice_number} yang sudah lunas.",
                    ['status' => Invoice::STATUS_PAID],
                    ['status' => Invoice::STATUS_PAID, 'order_id' => $orderId, 'transaction_status' => $status],
                );

                Log::warning('Midtrans webhook ignored failed status for paid invoice.', [
                    'order_id' => $orderId,
                    'invoice_id' => $invoice->id,
                    'transaction_status' => $status,
                ]);
            }

            return ['outcome' => 'ignored', 'invoice_status' => Invoice::STATUS_PAID];
        }

        $previousStatus = $invoice->status;
        $previousOrderId = $invoice->midtrans_order_id;

        $invoice->update([
            'midtrans_snap_token' => null,
            'midtrans_order_id' => null,
            'payment_type' => null,
            'transaction_id' => null,
            'settlement_time' => null,
            'paid_at' => null,
        ]);

        // Pertahankan pembayaran manual/sebagian yang sudah tercatat.
        $invoice->refreshPaymentStatus();
        $invoice->refresh();
        $nextStatus = $invoice->status;

        AuditLogger::record(
            AuditLog::EVENT_INVOICE_PAYMENT_FAILED,
            $invoice,
            "Midtrans menandai pembayaran {$status} untuk tagihan {$invoice->invoice_number}; status tagihan menjadi {$nextStatus}.",
            ['status' => $previousStatus, 'midtrans_order_id' => $previousOrderId],
            ['status' => $nextStatus, 'midtrans_order_id' => null, 'order_id' => $orderId, 'transaction_status' => $status],
        );

        Log::info('Midtrans status processed: payment failed/expired, invoice reset for retry.', [
            'order_id' => $orderId,
            'invoice_id' => $invoice->id,
            'transaction_status' => $status,
            'invoice_status' => $nextStatus,
        ]);

        return ['outcome' => 'failed', 'invoice_status' => $nextStatus];
    }

    private function parseTime(mixed $value): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
