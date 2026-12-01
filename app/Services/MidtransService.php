<?php

namespace App\Services;

use App\Models\Invoice;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

class MidtransService
{
    /**
     * Create a Snap transaction and persist the token + order id on the invoice.
     *
     * @return array{token: string, order_id: string, client_key: string, snap_js_url: string}
     */
    public function createSnapTransaction(Invoice $invoice): array
    {
        $serverKey = (string) config('midtrans.server_key', '');

        if ($serverKey === '') {
            throw new RuntimeException('MIDTRANS_SERVER_KEY belum dikonfigurasi.');
        }

        $orderId = $invoice->midtrans_order_id ?: $this->generateOrderId($invoice);
        $grossAmount = (int) round((float) $invoice->total_amount);
        $contract = $invoice->contract;
        $tenant = $contract->user;
        $room = $contract->room;

        $response = Http::timeout(20)
            ->withHeaders([
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
                'Authorization' => 'Basic '.base64_encode($serverKey.':'),
            ])
            ->post(config('midtrans.snap_url'), [
                'transaction_details' => [
                    'order_id' => $orderId,
                    'gross_amount' => $grossAmount,
                ],
                'customer_details' => [
                    'first_name' => $tenant->name,
                    'email' => $tenant->email,
                    'phone' => $tenant->phone ?: $contract->emergency_contact,
                ],
                'item_details' => [[
                    'id' => 'INV-'.$invoice->id,
                    'name' => 'Sewa '.$room->room_number.' - '.$invoice->billing_month->translatedFormat('F Y'),
                    'price' => $grossAmount,
                    'quantity' => 1,
                ]],
                'callbacks' => [
                    'finish' => route('tenant.invoices.index'),
                ],
            ]);

        if ($response->failed()) {
            Log::warning('Midtrans Snap request failed.', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            throw new RuntimeException('Gagal membuat transaksi Midtrans. Silakan coba lagi.');
        }

        $token = $response->json('token');

        if (! is_string($token) || $token === '') {
            throw new RuntimeException('Midtrans tidak mengembalikan snap token.');
        }

        $invoice->update([
            'midtrans_snap_token' => $token,
            'midtrans_order_id' => $orderId,
        ]);

        return [
            'token' => $token,
            'order_id' => $orderId,
            'client_key' => (string) config('midtrans.client_key', ''),
            'snap_js_url' => (string) config('midtrans.snap_js_url'),
        ];
    }

    /**
     * Verify Midtrans webhook signature: sha512(order_id + status_code + gross_amount + server_key).
     */
    public function verifySignature(array $payload): bool
    {
        $serverKey = (string) config('midtrans.server_key', '');

        if ($serverKey === '') {
            return false;
        }

        foreach (['order_id', 'status_code', 'gross_amount', 'signature_key'] as $field) {
            if (! isset($payload[$field]) || ! is_scalar($payload[$field])) {
                return false;
            }
        }

        $expected = hash(
            'sha512',
            $payload['order_id'].$payload['status_code'].$payload['gross_amount'].$serverKey,
        );

        return hash_equals($expected, (string) $payload['signature_key']);
    }

    private function generateOrderId(Invoice $invoice): string
    {
        return 'KOST-'.$invoice->id.'-'.now()->format('ymdHis').'-'.strtoupper(Str::random(4));
    }
}
