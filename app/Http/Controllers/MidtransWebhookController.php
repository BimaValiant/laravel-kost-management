<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Invoice;
use App\Services\AuditLogger;
use App\Services\MidtransService;
use App\Services\NotificationService;
use App\Services\WhatsAppService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class MidtransWebhookController extends Controller
{
    public function __construct(
        private MidtransService $midtrans,
        private WhatsAppService $whatsapp,
        private NotificationService $notifications,
    ) {}

    public function handle(Request $request): JsonResponse
    {
        $payload = $request->all();

        if (! $this->midtrans->verifySignature($payload)) {
            Log::warning('Midtrans webhook rejected: invalid signature.', [
                'order_id' => $payload['order_id'] ?? null,
            ]);

            return response()->json(['message' => 'Invalid Midtrans signature.'], 401);
        }

        $orderId = (string) $payload['order_id'];
        $invoice = Invoice::where('midtrans_order_id', $orderId)->first();

        if (! $invoice) {
            Log::warning('Midtrans webhook rejected: invoice not found.', ['order_id' => $orderId]);

            return response()->json(['message' => 'Invoice not found.'], 404);
        }

        if ((int) round((float) $payload['gross_amount']) !== (int) round((float) $invoice->total_amount)) {
            Log::warning('Midtrans webhook rejected: gross amount mismatch.', [
                'order_id' => $orderId,
                'invoice_id' => $invoice->id,
                'payload_amount' => $payload['gross_amount'],
                'invoice_amount' => $invoice->total_amount,
            ]);

            return response()->json(['message' => 'Gross amount does not match the invoice.'], 400);
        }

        $status = (string) ($payload['transaction_status'] ?? '');
        $fraudStatus = (string) ($payload['fraud_status'] ?? 'accept');

        Log::info('Midtrans webhook received.', [
            'order_id' => $orderId,
            'invoice_id' => $invoice->id,
            'transaction_status' => $status,
            'fraud_status' => $fraudStatus,
            'current_invoice_status' => $invoice->status,
        ]);

        if ($this->isPaidStatus($status, $fraudStatus)) {
            return $this->handlePaid($invoice, $orderId, $status);
        }

        if ($this->isPendingStatus($status, $fraudStatus)) {
            return $this->handlePending($invoice, $orderId, $status);
        }

        if ($this->isReversedStatus($status)) {
            return $this->handleReversed($invoice, $orderId, $status, $payload);
        }

        if ($this->isFailedStatus($status)) {
            return $this->handleFailed($invoice, $orderId, $status);
        }

        Log::info('Midtrans webhook ignored: unhandled status.', [
            'order_id' => $orderId,
            'invoice_id' => $invoice->id,
            'transaction_status' => $status,
            'fraud_status' => $fraudStatus,
        ]);

        return response()->json(['message' => 'OK', 'invoice_status' => $invoice->status]);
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

    private function handlePaid(Invoice $invoice, string $orderId, string $status): JsonResponse
    {
        if ($invoice->isPaid()) {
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

            return response()->json(['message' => 'OK', 'invoice_status' => Invoice::STATUS_PAID]);
        }

        $previousStatus = $invoice->status;

        $invoice->update([
            'status' => Invoice::STATUS_PAID,
            'paid_at' => now(),
        ]);

        AuditLogger::record(
            AuditLog::EVENT_INVOICE_PAID_MIDTRANS,
            $invoice,
            "Pembayaran Midtrans untuk tagihan {$invoice->invoice_number} diterima (order {$orderId}).",
            ['status' => $previousStatus, 'paid_at' => null],
            [
                'status' => $invoice->status,
                'paid_at' => $invoice->paid_at?->toDateTimeString(),
                'order_id' => $orderId,
                'transaction_status' => $status,
            ],
        );

        $this->whatsapp->notifyPaid($invoice->load('contract.user'));
        $this->notifications->invoicePaid($invoice, notifyAdmins: true);

        Log::info('Midtrans webhook processed: invoice marked paid.', [
            'order_id' => $orderId,
            'invoice_id' => $invoice->id,
            'transaction_status' => $status,
        ]);

        return response()->json(['message' => 'OK', 'invoice_status' => Invoice::STATUS_PAID]);
    }

    private function handlePending(Invoice $invoice, string $orderId, string $status): JsonResponse
    {
        AuditLogger::record(
            AuditLog::EVENT_INVOICE_PAYMENT_PENDING,
            $invoice,
            "Midtrans mengirim status pending untuk tagihan {$invoice->invoice_number} (order {$orderId}).",
            ['status' => $invoice->status],
            ['status' => $invoice->status, 'order_id' => $orderId, 'transaction_status' => $status],
        );

        Log::info('Midtrans webhook processed: pending status, no invoice change.', [
            'order_id' => $orderId,
            'invoice_id' => $invoice->id,
            'transaction_status' => $status,
            'invoice_status' => $invoice->status,
        ]);

        return response()->json(['message' => 'OK', 'invoice_status' => $invoice->fresh()->status]);
    }

    /**
     * Midtrans refund/chargeback berarti dana pembayaran dikembalikan ke penghuni.
     * Tagihan tidak boleh tetap berstatus lunas; kembalikan ke status tagihan awal
     * agar laporan pemasukan dan portal penghuni ikut terkoreksi.
     *
     * @param  array<string, mixed>  $payload
     */
    private function handleReversed(Invoice $invoice, string $orderId, string $status, array $payload): JsonResponse
    {
        $refundAmount = (float) ($payload['refund_amount'] ?? $payload['gross_amount'] ?? $invoice->total_amount);

        if (! $invoice->isPaid()) {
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

            return response()->json(['message' => 'OK', 'invoice_status' => $invoice->status]);
        }

        $previousStatus = $invoice->status;
        $previousPaidAt = $invoice->paid_at;
        $previousOrderId = $invoice->midtrans_order_id;
        $nextStatus = $invoice->due_date->isBefore(now()->startOfDay())
            ? Invoice::STATUS_OVERDUE
            : Invoice::STATUS_UNPAID;

        $invoice->update([
            'status' => $nextStatus,
            'midtrans_snap_token' => null,
            'midtrans_order_id' => null,
            'paid_at' => null,
        ]);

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
                'paid_at' => $previousPaidAt?->toDateTimeString(),
                'midtrans_order_id' => $previousOrderId,
            ],
            [
                'status' => $nextStatus,
                'paid_at' => null,
                'midtrans_order_id' => null,
                'order_id' => $orderId,
                'transaction_status' => $status,
                'refund_amount' => $refundAmount,
            ],
        );

        $invoice->load('contract.user');
        $this->whatsapp->notifyPaymentReversed($invoice, $status, $refundAmount);
        $this->notifications->invoicePaymentReversed($invoice, $status, $refundAmount);

        Log::info('Midtrans webhook processed: payment refunded/charged back, invoice reset.', [
            'order_id' => $orderId,
            'invoice_id' => $invoice->id,
            'transaction_status' => $status,
            'refund_amount' => $refundAmount,
            'invoice_status' => $nextStatus,
        ]);

        return response()->json(['message' => 'OK', 'invoice_status' => $nextStatus]);
    }

    private function handleFailed(Invoice $invoice, string $orderId, string $status): JsonResponse
    {
        if ($invoice->isPaid()) {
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

            return response()->json(['message' => 'OK', 'invoice_status' => Invoice::STATUS_PAID]);
        }

        $previousStatus = $invoice->status;
        $previousOrderId = $invoice->midtrans_order_id;
        $nextStatus = $invoice->due_date->isBefore(now()->startOfDay())
            ? Invoice::STATUS_OVERDUE
            : Invoice::STATUS_UNPAID;

        $invoice->update([
            'status' => $nextStatus,
            'midtrans_snap_token' => null,
            'midtrans_order_id' => null,
            'paid_at' => null,
        ]);

        AuditLogger::record(
            AuditLog::EVENT_INVOICE_PAYMENT_FAILED,
            $invoice,
            "Midtrans menandai pembayaran {$status} untuk tagihan {$invoice->invoice_number}; status tagihan menjadi {$nextStatus}.",
            ['status' => $previousStatus, 'midtrans_order_id' => $previousOrderId],
            ['status' => $nextStatus, 'midtrans_order_id' => null, 'order_id' => $orderId, 'transaction_status' => $status],
        );

        Log::info('Midtrans webhook processed: payment failed/expired, invoice reset for retry.', [
            'order_id' => $orderId,
            'invoice_id' => $invoice->id,
            'transaction_status' => $status,
            'invoice_status' => $nextStatus,
        ]);

        return response()->json(['message' => 'OK', 'invoice_status' => $nextStatus]);
    }
}
