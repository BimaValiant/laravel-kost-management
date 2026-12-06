<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\MidtransPaymentProcessor;
use App\Services\MidtransService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class MidtransWebhookController extends Controller
{
    public function __construct(
        private MidtransService $midtrans,
        private MidtransPaymentProcessor $processor,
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

        if (! $this->processor->grossAmountMatches($invoice, $payload)) {
            Log::warning('Midtrans webhook rejected: gross amount mismatch.', [
                'order_id' => $orderId,
                'invoice_id' => $invoice->id,
                'payload_amount' => $payload['gross_amount'] ?? null,
                'invoice_amount' => $invoice->total_amount,
            ]);

            return response()->json(['message' => 'Gross amount does not match the invoice.'], 400);
        }

        Log::info('Midtrans webhook received.', [
            'order_id' => $orderId,
            'invoice_id' => $invoice->id,
            'transaction_status' => $payload['transaction_status'] ?? null,
            'fraud_status' => $payload['fraud_status'] ?? 'accept',
            'current_invoice_status' => $invoice->status,
        ]);

        $result = $this->processor->process($invoice, $payload);

        return response()->json([
            'message' => 'OK',
            'invoice_status' => $result['invoice_status'],
        ]);
    }
}
