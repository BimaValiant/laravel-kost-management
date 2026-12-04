<?php

namespace App\Services;

use App\Models\Contract;
use App\Models\Invoice;
use App\Models\User;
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

    public function notifyPaymentReversed(Invoice $invoice, string $transactionStatus, float $refundAmount): bool
    {
        $tenant = $invoice->contract->user;
        $isChargeback = str_contains($transactionStatus, 'chargeback');

        return $this->notify(
            $invoice,
            sprintf(
                'Halo %s, %s sebesar %s untuk tagihan %s telah diproses. Tagihan tersebut tidak lagi berstatus lunas. Hubungi admin jika ada pertanyaan.',
                $tenant->name,
                $isChargeback ? 'chargeback' : 'refund',
                rupiah($refundAmount),
                $invoice->invoice_number,
            ),
        );
    }

    public function notifyContractExpiring(Contract $contract, int $days): bool
    {
        $contract->loadMissing('user', 'room');
        $tenant = $contract->user;

        if (! $tenant) {
            return false;
        }

        $target = $this->targetForUser($tenant, $contract->emergency_contact);

        if ($target === null) {
            Log::info('WhatsApp notification skipped (no phone number).', [
                'contract_id' => $contract->id,
            ]);

            return false;
        }

        return $this->send(
            $target,
            sprintf(
                'Halo %s, kontrak kamar %s akan berakhir pada %s (%d hari lagi). Hubungi admin jika ingin memperpanjang masa sewa.',
                $tenant->name,
                $contract->room->room_number,
                $contract->end_date->translatedFormat('d M Y'),
                $days,
            ),
        );
    }

    public function notifyInvoiceOverdue(Invoice $invoice): bool
    {
        $invoice->loadMissing('contract.user');
        $tenant = $invoice->contract->user;

        return $this->notify(
            $invoice,
            sprintf(
                'Halo %s, tagihan %s sebesar %s telah melewati jatuh tempo %s. Mohon segera lakukan pembayaran melalui portal penghuni.',
                $tenant->name,
                $invoice->invoice_number,
                rupiah($invoice->total_amount),
                $invoice->due_date->format('d M Y'),
            ),
        );
    }

    public function notifyContractExpired(Contract $contract): bool
    {
        $contract->loadMissing('user', 'room');
        $tenant = $contract->user;

        if (! $tenant) {
            return false;
        }

        $target = $this->targetForUser($tenant, $contract->emergency_contact);

        if ($target === null) {
            Log::info('WhatsApp notification skipped (no phone number).', [
                'contract_id' => $contract->id,
            ]);

            return false;
        }

        return $this->send(
            $target,
            sprintf(
                'Halo %s, masa sewa kontrak kamar %s telah berakhir pada %s. Terima kasih telah tinggal bersama kami.',
                $tenant->name,
                $contract->room->room_number,
                $contract->end_date->translatedFormat('d M Y'),
            ),
        );
    }

    private function notify(Invoice $invoice, string $message): bool
    {
        $target = $this->targetForUser($invoice->contract->user, $invoice->contract->emergency_contact);

        if ($target === null) {
            Log::info('WhatsApp notification skipped (no phone number).', [
                'invoice_id' => $invoice->id,
            ]);

            return false;
        }

        return $this->send($target, $message);
    }

    private function targetForUser(?User $user, ?string $emergencyContact = null): ?string
    {
        if ($user?->phone) {
            return $user->phone;
        }

        $contact = (string) $emergencyContact;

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
