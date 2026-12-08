<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Contract;
use App\Models\Invoice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class ContractInvoiceService
{
    /**
     * Rincian tagihan yang diubah pada pemanggilan terakhir.
     *
     * @var array<int, array{invoice_number: string, billing_month: string, action: 'adjusted'|'voided', old_total: float, new_total: float, reason: string}>
     */
    public array $lastChanges = [];

    /**
     * Sesuaikan tagihan kontrak lama sebelum penghuni dipindahkan ke kamar lain.
     *
     * - Tagihan bulan pindah dipangkas sampai H-1 dan nilainya dihitung ulang
     *   berdasarkan hari huni di kamar lama.
     * - Tagihan bulan-bulan berikutnya yang belum dibayar di-void karena akan
     *   diterbitkan ulang oleh kontrak baru.
     * - Jika ada tagihan pada bulan pindah atau setelahnya yang sudah menerima
     *   pembayaran, perpindahan ditolak agar uang penghuni tidak hilang.
     *
     * @return array{adjusted: int, voided: int}
     */
    public function prepareForMove(Contract $source, Carbon $moveDate): array
    {
        $this->lastChanges = [];
        $moveDate = $moveDate->copy()->startOfDay();
        $invoices = $this->invoicesFrom($source, $moveDate);

        $this->ensureNoPaidInvoices($invoices, $moveDate);

        $summary = ['adjusted' => 0, 'voided' => 0];

        foreach ($invoices as $invoice) {
            if ($invoice->isClosed()) {
                continue;
            }

            if ($invoice->billing_month->isSameMonth($moveDate)) {
                $result = $this->shrinkTo(
                    $invoice,
                    $moveDate->copy()->subDay(),
                    'pindah kamar per '.$moveDate->translatedFormat('d M Y'),
                );

                if ($result === 'adjusted') {
                    $summary['adjusted']++;
                } elseif ($result === 'voided') {
                    $summary['voided']++;
                }

                continue;
            }

            $this->voidInvoice(
                $invoice,
                $moveDate,
                sprintf('Pindah kamar per %s: tagihan kontrak lama dibatalkan dan akan diterbitkan ulang pada kontrak baru.', $moveDate->translatedFormat('d M Y')),
            );
            $summary['voided']++;
        }

        return $summary;
    }

    /**
     * Sesuaikan tagihan ketika kontrak diakhiri/checkout.
     *
     * Tagihan yang sudah dibayar tidak diubah agar tidak menghapus riwayat
     * pembayaran; admin perlu memproses refund secara manual bila perlu.
     *
     * @return array{adjusted: int, voided: int, skipped: int}
     */
    public function prepareForEnd(Contract $contract, Carbon $endDate): array
    {
        $this->lastChanges = [];
        $endDate = $endDate->copy()->startOfDay();
        $invoices = $this->invoicesFrom($contract, $endDate);

        $summary = ['adjusted' => 0, 'voided' => 0, 'skipped' => 0];

        foreach ($invoices as $invoice) {
            if ($invoice->isClosed()) {
                continue;
            }

            if ($this->hasPayment($invoice)) {
                $summary['skipped']++;

                continue;
            }

            if ($invoice->billing_month->isSameMonth($endDate)) {
                $result = $this->shrinkTo(
                    $invoice,
                    $endDate,
                    'kontrak diakhiri per '.$endDate->translatedFormat('d M Y'),
                );

                if ($result === 'adjusted') {
                    $summary['adjusted']++;
                } elseif ($result === 'voided') {
                    $summary['voided']++;
                }

                continue;
            }

            $this->voidInvoice(
                $invoice,
                $endDate,
                sprintf('Kontrak diakhiri per %s: tagihan setelah masa sewa dibatalkan.', $endDate->translatedFormat('d M Y')),
            );
            $summary['voided']++;
        }

        return $summary;
    }

    /**
     * @return Collection<int, Invoice>
     */
    private function invoicesFrom(Contract $contract, Carbon $from): Collection
    {
        return Invoice::query()
            ->where('contract_id', $contract->getKey())
            ->whereDate('billing_month', '>=', $from->copy()->startOfMonth()->toDateString())
            ->orderBy('billing_month')
            ->lockForUpdate()
            ->get();
    }

    /**
     * @param  Collection<int, Invoice>  $invoices
     */
    private function ensureNoPaidInvoices(Collection $invoices, Carbon $moveDate): void
    {
        foreach ($invoices as $invoice) {
            if ($invoice->isClosed()) {
                continue;
            }

            if ($this->hasPayment($invoice)) {
                throw ValidationException::withMessages([
                    'invoices' => sprintf(
                        'Tagihan %s (%s) sudah memiliki pembayaran. Refund/void tagihan tersebut sebelum memindahkan penghuni.',
                        $invoice->invoice_number,
                        $invoice->billing_month->translatedFormat('F Y'),
                    ),
                ]);
            }
        }
    }

    private function hasPayment(Invoice $invoice): bool
    {
        return $invoice->isPaid()
            || $invoice->isPartial()
            || (float) $invoice->amount_paid > 0;
    }

    /**
     * Pangkas periode tagihan sampai tanggal tertentu (inklusif).
     *
     * @return 'adjusted'|'voided'|'unchanged'
     */
    private function shrinkTo(Invoice $invoice, Carbon $lastDay, string $reason): string
    {
        $periodStart = $invoice->period_start->copy()->startOfDay();
        $periodEnd = $invoice->period_end->copy()->startOfDay();
        $lastDay = $lastDay->copy()->startOfDay();

        if ($lastDay->gte($periodEnd)) {
            return 'unchanged';
        }

        $oldDays = (int) $periodStart->diffInDays($periodEnd) + 1;
        $newDays = $lastDay->lt($periodStart) ? 0 : (int) $periodStart->diffInDays($lastDay) + 1;

        if ($newDays < 1) {
            $this->voidInvoice(
                $invoice,
                $lastDay,
                'Tidak ada hari huni tersisa pada periode tagihan ini: '.$reason.'.',
            );

            return 'voided';
        }

        // Pertahankan tarif per hari yang dipakai saat tagihan diterbitkan,
        // lalu hitung ulang hanya untuk hari-hari yang benar-benar dihuni.
        $perDay = $oldDays > 0 ? (float) $invoice->base_amount / $oldDays : 0.0;
        $newBase = round($perDay * $newDays, 2);
        $newTotal = round($newBase + (float) $invoice->additional_fee, 2);

        if ($newTotal <= 0) {
            $this->voidInvoice($invoice, $lastDay, $reason);

            return 'voided';
        }

        $oldValues = [
            'period_end' => $invoice->period_end?->toDateString(),
            'is_prorated' => $invoice->is_prorated,
            'proration_days' => $invoice->proration_days,
            'base_amount' => (float) $invoice->base_amount,
            'total_amount' => (float) $invoice->total_amount,
            'status' => $invoice->status,
        ];

        $invoice->forceFill([
            'period_end' => $lastDay->toDateString(),
            'is_prorated' => true,
            'proration_days' => $newDays,
            'base_amount' => $newBase,
            'total_amount' => $newTotal,
            'status' => $invoice->unpaidStatus(),
            'amount_paid' => 0,
            'paid_at' => null,
            'midtrans_snap_token' => null,
            'midtrans_order_id' => null,
            'payment_type' => null,
            'transaction_id' => null,
            'settlement_time' => null,
        ])->save();

        AuditLogger::record(
            AuditLog::EVENT_INVOICE_UPDATED,
            $invoice,
            sprintf(
                'Tagihan %s disesuaikan otomatis karena %s. Periode menjadi %s s.d. %s (%d hari).',
                $invoice->invoice_number,
                $reason,
                $periodStart->translatedFormat('d M Y'),
                $lastDay->translatedFormat('d M Y'),
                $newDays,
            ),
            $oldValues,
            [
                'period_end' => $invoice->period_end?->toDateString(),
                'is_prorated' => $invoice->is_prorated,
                'proration_days' => $invoice->proration_days,
                'base_amount' => (float) $invoice->base_amount,
                'total_amount' => (float) $invoice->total_amount,
                'status' => $invoice->status,
            ],
        );

        $this->lastChanges[] = [
            'invoice_number' => $invoice->invoice_number,
            'billing_month' => $invoice->billing_month->translatedFormat('F Y'),
            'action' => 'adjusted',
            'old_total' => (float) $oldValues['total_amount'],
            'new_total' => (float) $invoice->total_amount,
            'reason' => $reason,
        ];

        return 'adjusted';
    }

    /**
     * Void tagihan lama yang tidak lagi berlaku.
     */
    private function voidInvoice(Invoice $invoice, Carbon $date, string $reason): void
    {
        $oldStatus = $invoice->status;
        $oldTotal = (float) $invoice->total_amount;

        $invoice->forceFill([
            'status' => Invoice::STATUS_VOID,
            'midtrans_snap_token' => null,
            'midtrans_order_id' => null,
            'payment_type' => null,
            'transaction_id' => null,
            'settlement_time' => null,
            'voided_at' => now(),
            'cancellation_reason' => $reason,
        ])->save();

        AuditLogger::record(
            AuditLog::EVENT_INVOICE_VOIDED,
            $invoice,
            sprintf('Tagihan %s di-void otomatis karena %s.', $invoice->invoice_number, $reason),
            ['status' => $oldStatus],
            ['status' => Invoice::STATUS_VOID, 'reason' => $reason],
        );

        $this->lastChanges[] = [
            'invoice_number' => $invoice->invoice_number,
            'billing_month' => $invoice->billing_month->translatedFormat('F Y'),
            'action' => 'voided',
            'old_total' => $oldTotal,
            'new_total' => 0.0,
            'reason' => $reason,
        ];
    }
}
