<?php

namespace App\Services;

use App\Models\Invoice;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class WhatsAppService
{
    /**
     * Send a message through Fonnte (or any compatible WA gateway).
     * Missing credentials are treated as a no-op so local development works.
     */
    public function send(string $target, string $message): bool
    {
        $token = (string) config('whatsapp.token', '');

        if (! config('whatsapp.enabled') || $token === '') {
            Log::info('WhatsApp notification skipped (Fonnte not configured).', [
                'target' => $target,
            ]);

            return false;
        }

        try {
            $response = Http::timeout(15)
                ->withHeaders([
                    'Authorization' => $token,
                    'Accept' => 'application/json',
                ])
                ->post(config('whatsapp.endpoint'), [
                    'target' => $this->normalizeTarget($target),
                    'message' => $message,
                ]);

            if ($response->failed()) {
                Log::warning('Fonnte rejected a WhatsApp notification.', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);

                return false;
            }

            return true;
        } catch (Throwable $exception) {
            Log::warning('Failed to send WhatsApp notification.', [
                'message' => $exception->getMessage(),
            ]);

            return false;
        }
    }

    public function notifyNewInvoice(Invoice $invoice): bool
    {
        $tenant = $invoice->contract->user;

        return $this->notify(
            $invoice,
            sprintf(
                'Halo %s, tagihan baru %s untuk %s sebesar %s telah terbit. Jatuh tempo %s. Silakan masuk ke portal penghuni untuk membayar.',
                $tenant->name,
                $invoice->invoice_number,
                $invoice->billing_month->translatedFormat('F Y'),
                rupiah($invoice->total_amount),
                $invoice->due_date->format('d M Y'),
            ),
        );
    }

    public function notifyReminder(Invoice $invoice): bool
    {
        $tenant = $invoice->contract->user;

        return $this->notify(
            $invoice,
            sprintf(
                'Halo %s, pengingat tagihan %s sebesar %s akan jatuh tempo pada %s. Segera bayar melalui portal penghuni agar tidak dikenakan denda.',
                $tenant->name,
                $invoice->invoice_number,
                rupiah($invoice->total_amount),
                $invoice->due_date->format('d M Y'),
            ),
        );
    }

    public function notifyPaid(Invoice $invoice): bool
    {
        $tenant = $invoice->contract->user;

        return $this->notify(
            $invoice,
            sprintf(
                'Halo %s, pembayaran tagihan %s sebesar %s sudah kami terima. Status tagihan: LUNAS. Terima kasih.',
                $tenant->name,
                $invoice->invoice_number,
                rupiah($invoice->total_amount),
            ),
        );
    }

    private function notify(Invoice $invoice, string $message): bool
    {
        $target = $this->targetFor($invoice);

        if ($target === null) {
            Log::info('WhatsApp notification skipped (no phone number).', [
                'invoice_id' => $invoice->id,
            ]);

            return false;
        }

        return $this->send($target, $message);
    }

    private function targetFor(Invoice $invoice): ?string
    {
        $user = $invoice->contract->user;

        if ($user->phone) {
            return $user->phone;
        }

        $contact = (string) $invoice->contract->emergency_contact;

        if (preg_match('/(\+?62|0)[0-9]{8,13}/', $contact, $matches)) {
            return $matches[0];
        }

        return null;
    }

    private function normalizeTarget(string $target): string
    {
        $number = preg_replace('/\D+/', '', $target) ?? '';

        if (str_starts_with($number, '0')) {
            return '62'.substr($number, 1);
        }

        return $number;
    }
}
