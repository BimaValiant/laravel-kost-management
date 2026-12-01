<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\MidtransService;
use App\Services\WhatsAppService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MidtransWebhookController extends Controller
{
    public function __construct(
        private MidtransService $midtrans,
        private WhatsAppService $whatsapp,
    ) {}

    public function handle(Request $request): JsonResponse
    {
        $payload = $request->all();

        if (! $this->midtrans->verifySignature($payload)) {
            return response()->json(['message' => 'Invalid Midtrans signature.'], 401);
        }

        $orderId = (string) $payload['order_id'];
        $invoice = Invoice::where('midtrans_order_id', $orderId)->first();

        if (! $invoice) {
            return response()->json(['message' => 'Invoice not found.'], 404);
        }

        if ((int) round((float) $payload['gross_amount']) !== (int) round((float) $invoice->total_amount)) {
            return response()->json(['message' => 'Gross amount does not match the invoice.'], 400);
        }

        $status = (string) ($payload['transaction_status'] ?? '');
        $fraudStatus = (string) ($payload['fraud_status'] ?? 'accept');

        if (in_array($status, ['settlement', 'capture'], true) && $fraudStatus === 'accept') {
            if (! $invoice->isPaid()) {
                $invoice->update([
                    'status' => Invoice::STATUS_PAID,
                    'paid_at' => now(),
                ]);

                $this->whatsapp->notifyPaid($invoice->load('contract.user'));
            }

            return response()->json(['message' => 'OK', 'invoice_status' => Invoice::STATUS_PAID]);
        }

        return response()->json(['message' => 'OK', 'invoice_status' => $invoice->status]);
    }
}
