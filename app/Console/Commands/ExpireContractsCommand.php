<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Contract;
use App\Models\Room;
use App\Services\AuditLogger;
use App\Services\ContractInvoiceService;
use App\Services\NotificationService;
use App\Services\WhatsAppService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ExpireContractsCommand extends Command
{
    private const REMINDER_DAYS = [30, 7, 1];

    protected $signature = 'contracts:expire
                            {--date= : Tanggal evaluasi (Y-m-d), default hari ini}';

    protected $description = 'Akhiri kontrak aktif yang melewati end_date dan kirim pengingat H-30/H-7/H-1';

    public function handle(NotificationService $notifications, WhatsAppService $whatsapp, ContractInvoiceService $invoices): int
    {
        $today = $this->option('date')
            ? now()->parse($this->option('date'))->startOfDay()
            : now()->startOfDay();

        $expiredCount = $this->expirePastContracts($today, $notifications, $whatsapp, $invoices);
        $remindedCount = $this->sendExpiringReminders($today, $notifications, $whatsapp);

        $this->info(sprintf(
            'Kontrak selesai: %d diakhiri, %d pengingat H-30/H-7/H-1 dikirim.',
            $expiredCount,
            $remindedCount,
        ));

        return self::SUCCESS;
    }

    private function expirePastContracts(Carbon $today, NotificationService $notifications, WhatsAppService $whatsapp, ContractInvoiceService $invoices): int
    {
        $contracts = Contract::query()
            ->where('status', Contract::STATUS_ACTIVE)
            ->whereDate('end_date', '<', $today->toDateString())
            ->with(['user', 'room'])
            ->get();

        foreach ($contracts as $contract) {
            $roomStatus = null;
            $invoiceSummary = ['adjusted' => 0, 'voided' => 0, 'skipped' => 0];

            DB::transaction(function () use ($contract, &$roomStatus, &$invoiceSummary, $invoices) {
                $invoiceSummary = $invoices->prepareForEnd($contract, $contract->end_date);

                $contract->update(['status' => Contract::STATUS_ENDED]);

                $room = $contract->room;

                if (! Contract::where('room_id', $room->id)
                    ->where('status', Contract::STATUS_ACTIVE)
                    ->exists()) {
                    $room->update(['status' => Room::STATUS_AVAILABLE]);
                }

                $roomStatus = $room->fresh()->status;
            });

            $contract->refresh()->loadMissing('user', 'room');
            $invoiceChanges = $invoices->lastChanges;

            try {
                $notifications->contractInvoicesChanged(
                    $contract,
                    'kontrak berakhir per '.$contract->end_date->translatedFormat('d M Y'),
                    $invoiceChanges,
                );
            } catch (\Throwable $exception) {
                report($exception);
            }

            AuditLogger::record(
                AuditLog::EVENT_CONTRACT_ENDED,
                $contract,
                sprintf(
                    'Kontrak #%d (%s) berakhir otomatis setelah melewati %s. Kamar %s berstatus %s.',
                    $contract->id,
                    $contract->user?->name ?? 'Penghuni',
                    $contract->end_date->translatedFormat('d M Y'),
                    $contract->room->room_number,
                    $roomStatus,
                ),
                ['status' => Contract::STATUS_ACTIVE],
                [
                    'status' => Contract::STATUS_ENDED,
                    'room_status' => $roomStatus,
                    'invoices' => $invoiceSummary,
                ],
            );

            $notifications->contractExpired($contract);
            $whatsapp->notifyContractExpired($contract);
        }

        return $contracts->count();
    }

    private function sendExpiringReminders(Carbon $today, NotificationService $notifications, WhatsAppService $whatsapp): int
    {
        $sent = 0;

        foreach (self::REMINDER_DAYS as $days) {
            $targetDate = $today->copy()->addDays($days)->toDateString();

            $contracts = Contract::query()
                ->where('status', Contract::STATUS_ACTIVE)
                ->whereDate('end_date', $targetDate)
                ->with(['user', 'room'])
                ->get();

            foreach ($contracts as $contract) {
                if ($notifications->contractExpiring($contract, $days)) {
                    $whatsapp->notifyContractExpiring($contract, $days);
                }

                $sent++;
            }
        }

        return $sent;
    }
}
