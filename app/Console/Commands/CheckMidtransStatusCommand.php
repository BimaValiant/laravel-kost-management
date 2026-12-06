<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Services\MidtransPaymentProcessor;
use App\Services\MidtransService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

class CheckMidtransStatusCommand extends Command
{
    protected $signature = 'midtrans:check-status
                            {invoice? : ID atau nomor tagihan tertentu}
                            {--include-paid : Ikut periksa tagihan lunas untuk menangkap refund/chargeback}
                            {--days= : Batasi tagihan yang diperbarui dalam N hari terakhir}
                            {--dry-run : Tampilkan hasil tanpa mengubah tagihan}';

    protected $description = 'Cek ulang status transaksi Midtrans dan sinkronkan tagihan yang webhook-nya terlewat';

    public function handle(MidtransService $midtrans, MidtransPaymentProcessor $processor): int
    {
        if ((string) config('midtrans.server_key', '') === '') {
            $this->error('MIDTRANS_SERVER_KEY belum dikonfigurasi.');

            return self::FAILURE;
        }

        $invoices = $this->resolveInvoices();

        if ($invoices === null) {
            return self::FAILURE;
        }

        if ($invoices->isEmpty()) {
            $this->info('Tidak ada tagihan dengan transaksi Midtrans yang perlu diperiksa.');

            return self::SUCCESS;
        }

        $dryRun = (bool) $this->option('dry-run');
        $checked = 0;
        $updated = 0;
        $failed = 0;
        $rows = [];

        foreach ($invoices as $invoice) {
            $orderId = (string) $invoice->midtrans_order_id;
            $payload = $midtrans->getTransactionStatus($orderId);
            $checked++;

            if ($payload === null) {
                $failed++;
                $rows[] = [
                    $invoice->invoice_number,
                    $orderId,
                    $invoice->status,
                    '-',
                    $invoice->status,
                    'tidak dapat dicek',
                ];

                continue;
            }

            $midtransStatus = (string) ($payload['transaction_status'] ?? '-');
            $beforeStatus = $invoice->status;

            if (! $processor->grossAmountMatches($invoice, $payload)) {
                $failed++;
                $rows[] = [
                    $invoice->invoice_number,
                    $orderId,
                    $beforeStatus,
                    $midtransStatus,
                    $beforeStatus,
                    'nominal tidak cocok',
                ];

                continue;
            }

            if ($dryRun) {
                $result = $processor->preview($invoice, $payload);
            } else {
                $result = $processor->process($invoice, $payload, logNoop: false);
                $invoice->refresh();
            }

            $statusChanged = $result['invoice_status'] !== $beforeStatus;

            if (($result['outcome'] === 'failed')
                || (in_array($result['outcome'], ['paid', 'reversed'], true) && $statusChanged)) {
                $updated++;
            }

            $rows[] = [
                $invoice->invoice_number,
                $orderId,
                $beforeStatus,
                $midtransStatus,
                $result['invoice_status'],
                $this->outcomeLabel($result['outcome']).($dryRun ? ' (dry-run)' : ''),
            ];
        }

        $this->table(
            ['Tagihan', 'Order', 'Status awal', 'Status Midtrans', 'Status akhir', 'Hasil'],
            $rows,
        );

        $this->info(sprintf(
            'Cek status Midtrans: %d tagihan diperiksa, %d diperbarui, %d gagal/nominal tidak cocok.',
            $checked,
            $updated,
            $failed,
        ));

        return self::SUCCESS;
    }

    /**
     * @return Collection<int, Invoice>|null
     */
    private function resolveInvoices(): ?Collection
    {
        $identifier = trim((string) $this->argument('invoice'));

        if ($identifier !== '') {
            $invoice = ctype_digit($identifier)
                ? Invoice::find((int) $identifier)
                : Invoice::where('invoice_number', $identifier)->first();

            if (! $invoice) {
                $this->error("Tagihan {$identifier} tidak ditemukan.");

                return null;
            }

            if (! $invoice->midtrans_order_id) {
                $this->error("Tagihan {$invoice->invoice_number} belum memiliki transaksi Midtrans.");

                return null;
            }

            return collect([$invoice]);
        }

        $query = Invoice::query()
            ->whereNotNull('midtrans_order_id')
            ->with('contract.user');

        if (! $this->option('include-paid')) {
            $query->where('status', '!=', Invoice::STATUS_PAID);
        }

        $days = $this->option('days');

        if ($days !== null && $days !== '') {
            $query->where('updated_at', '>=', now()->subDays(max(1, (int) $days)));
        }

        return $query->orderBy('due_date')->get();
    }

    private function outcomeLabel(string $outcome): string
    {
        return match ($outcome) {
            'paid' => 'diperbarui menjadi lunas',
            'already_paid' => 'sudah lunas',
            'duplicate' => 'notifikasi duplikat',
            'pending' => 'masih pending',
            'reversed' => 'refund/chargeback diproses',
            'failed' => 'gagal/kedaluwarsa',
            default => 'diabaikan',
        };
    }
}
