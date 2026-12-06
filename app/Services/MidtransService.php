<?php

namespace App\Services;

use App\Models\Invoice;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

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
        // Untuk invoice yang sudah dibayar sebagian, Snap hanya menagih sisa
        // tagihan agar nominal webhook tetap konsisten.
        $grossAmount = (int) round($invoice->isPartial() ? $invoice->remainingAmount() : (float) $invoice->total_amount);

        if ($grossAmount <= 0) {
            throw new RuntimeException('Tagihan ini tidak memiliki sisa pembayaran.');
        }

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
                    'name' => ($invoice->isPartial() ? 'Sisa sewa ' : 'Sewa ')
                        .$room->room_number.' - '.$invoice->billing_month->translatedFormat('F Y'),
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
     * Fetch the latest transaction status from Midtrans.
     *
     * Used to reconcile invoices when the webhook never arrived (server down,
     * network issue, or a notification that was silently dropped).
     *
     * @return array<string, mixed>|null
     */
    public function getTransactionStatus(string $orderId): ?array
    {
        $serverKey = (string) config('midtrans.server_key', '');

        if ($serverKey === '' || trim($orderId) === '') {
            return null;
        }

        $url = rtrim((string) config('midtrans.api_url'), '/').'/v2/'.rawurlencode($orderId).'/status';

        try {
            $response = Http::timeout(20)
                ->withHeaders([
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                    'Authorization' => 'Basic '.base64_encode($serverKey.':'),
                ])
                ->get($url);
        } catch (Throwable $exception) {
            Log::warning('Midtrans status request failed.', [
                'order_id' => $orderId,
                'message' => $exception->getMessage(),
            ]);

            return null;
        }

        if ($response->failed()) {
            Log::warning('Midtrans status request returned an error.', [
                'order_id' => $orderId,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            return null;
        }

        $payload = $response->json();

        if (! is_array($payload) || ! isset($payload['transaction_status'])) {
            Log::warning('Midtrans status response is missing transaction_status.', [
                'order_id' => $orderId,
                'body' => $response->body(),
            ]);

            return null;
        }

        return $payload;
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
