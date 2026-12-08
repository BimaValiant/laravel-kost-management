<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Contract;
use App\Models\Room;
use App\Models\TenantRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RoomMoveService
{
    /**
     * Ringkasan penyesuaian tagihan dari perpindahan terakhir.
     *
     * @var array{adjusted: int, voided: int}
     */
    public array $lastInvoiceSummary = ['adjusted' => 0, 'voided' => 0];

    public function __construct(
        private ContractInvoiceService $invoices,
        private NotificationService $notifications,
    ) {}

    /**
     * Kalimat ringkas penyesuaian tagihan untuk pesan sukses.
     */
    public function invoiceSummaryNote(): string
    {
        $parts = [];

        if ($this->lastInvoiceSummary['adjusted'] > 0) {
            $parts[] = $this->lastInvoiceSummary['adjusted'].' tagihan bulan berjalan disesuaikan';
        }

        if ($this->lastInvoiceSummary['voided'] > 0) {
            $parts[] = $this->lastInvoiceSummary['voided'].' tagihan berikutnya di-void';
        }

        return $parts === [] ? '' : ' Tagihan lama: '.implode(', ', $parts).'.';
    }

    /**
     * Pindahkan penghuni dari kontrak aktif ke kamar lain.
     *
     * Kontrak lama ditutup pada tanggal perpindahan lalu kontrak baru dibuat
     * untuk kamar tujuan. Keduanya dijalankan dalam satu transaksi agar status
     * kamar, kontrak, dan audit tetap konsisten.
     */
    public function execute(
        Contract $source,
        Room $target,
        ?Carbon $moveDate = null,
        ?string $endDate = null,
        ?float $monthlyRent = null,
        ?int $dueDay = null,
        ?string $emergencyContact = null,
        ?string $ktpPhotoPath = null,
        ?TenantRequest $tenantRequest = null,
    ): Contract {
        $moveDate = ($moveDate ?? now())->copy()->startOfDay();
        $moveDateString = $moveDate->toDateString();

        $newContract = DB::transaction(function () use (
            $source,
            $target,
            $moveDate,
            $moveDateString,
            $endDate,
            $monthlyRent,
            $dueDay,
            $emergencyContact,
            $ktpPhotoPath,
            $tenantRequest,
        ) {
            $source = Contract::query()
                ->whereKey($source->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $target = Room::query()
                ->whereKey($target->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $source->isActive()) {
                throw ValidationException::withMessages([
                    'room_id' => 'Hanya kontrak aktif yang dapat dipindahkan ke kamar lain.',
                ]);
            }

            if ((int) $source->room_id === (int) $target->getKey()) {
                throw ValidationException::withMessages([
                    'room_id' => 'Kamar tujuan harus berbeda dari kamar kontrak saat ini.',
                ]);
            }

            if ($target->status !== Room::STATUS_AVAILABLE) {
                throw ValidationException::withMessages([
                    'room_id' => 'Kamar tujuan tidak tersedia. Pilih kamar lain atau ubah status kamar terlebih dahulu.',
                ]);
            }

            $targetHasActiveContract = Contract::query()
                ->where('room_id', $target->getKey())
                ->where('status', Contract::STATUS_ACTIVE)
                ->whereKeyNot($source->getKey())
                ->exists();

            if ($targetHasActiveContract) {
                throw ValidationException::withMessages([
                    'room_id' => 'Kamar tujuan masih memiliki kontrak aktif.',
                ]);
            }

            $newEndDate = $endDate
                ? Carbon::parse($endDate)->startOfDay()
                : $source->end_date->copy()->startOfDay();

            if (! $newEndDate->gt($moveDate)) {
                throw ValidationException::withMessages([
                    'end_date' => 'Tanggal selesai sewa harus setelah tanggal perpindahan ('.$moveDate->translatedFormat('d M Y').').',
                ]);
            }

            // Sesuaikan tagihan kontrak lama lebih dahulu. Jika ada tagihan
            // yang sudah dibayar, method ini melempar ValidationException dan
            // seluruh transaksi dibatalkan.
            $this->lastInvoiceSummary = $this->invoices->prepareForMove($source, $moveDate);

            $source->loadMissing('user', 'room.property');
            $target->loadMissing('property');

            $oldRoom = $source->room;
            $oldStatus = $source->status;
            $oldEndDate = $source->end_date->toDateString();

            $source->update([
                'status' => Contract::STATUS_ENDED,
                'end_date' => $moveDateString,
            ]);

            $newContract = Contract::create([
                'user_id' => $source->user_id,
                'room_id' => $target->getKey(),
                'booking_id' => null,
                'rent_amount' => $monthlyRent ?? $target->price_monthly,
                'monthly_rent' => $monthlyRent ?? $target->price_monthly,
                'start_date' => $moveDateString,
                'end_date' => $newEndDate->toDateString(),
                'due_day' => $dueDay ?? $source->due_day,
                'ktp_photo_path' => $ktpPhotoPath ?: $this->copyKtp($source),
                'emergency_contact' => $emergencyContact ?? $source->emergency_contact,
                'status' => Contract::STATUS_ACTIVE,
            ]);

            $target->update(['status' => Room::STATUS_OCCUPIED]);

            if ($oldRoom) {
                $oldRoom->refresh();

                $stillOccupied = Contract::query()
                    ->where('room_id', $oldRoom->getKey())
                    ->where('status', Contract::STATUS_ACTIVE)
                    ->exists();

                if (! $stillOccupied) {
                    $oldRoom->update(['status' => Room::STATUS_AVAILABLE]);
                }
            }

            AuditLogger::record(
                AuditLog::EVENT_CONTRACT_MOVED,
                $newContract,
                sprintf(
                    'Kontrak #%d (%s) dipindahkan dari kamar %s (%s) ke kamar %s (%s). Kontrak baru #%d aktif.',
                    $source->id,
                    $source->user?->name ?? 'Penghuni',
                    $oldRoom?->room_number ?? '-',
                    $oldRoom?->property?->name ?? '-',
                    $target->room_number,
                    $target->property?->name ?? '-',
                    $newContract->id,
                ),
                [
                    'contract_id' => $source->id,
                    'room_id' => $oldRoom?->getKey(),
                    'room_number' => $oldRoom?->room_number,
                    'status' => $oldStatus,
                    'end_date' => $oldEndDate,
                ],
                [
                    'contract_id' => $newContract->id,
                    'room_id' => $target->getKey(),
                    'room_number' => $target->room_number,
                    'status' => $newContract->status,
                    'start_date' => $newContract->start_date->toDateString(),
                    'end_date' => $newContract->end_date->toDateString(),
                    'monthly_rent' => $newContract->monthly_rent,
                    'tenant_request_id' => $tenantRequest?->getKey(),
                ],
            );

            return $newContract;
        });

        $this->notifyInvoiceChanges($newContract, $moveDate);

        return $newContract;
    }

    /**
     * Kirim satu notifikasi ringkas berisi semua tagihan yang berubah.
     */
    private function notifyInvoiceChanges(Contract $contract, Carbon $moveDate): void
    {
        $changes = $this->invoices->lastChanges;

        if ($changes === []) {
            return;
        }

        try {
            $this->notifications->contractInvoicesChanged(
                $contract,
                'pindah kamar per '.$moveDate->translatedFormat('d M Y'),
                $changes,
            );
        } catch (\Throwable $exception) {
            // Kegagalan notifikasi tidak boleh membatalkan perpindahan yang
            // sudah tersimpan.
            report($exception);
        }
    }

    /**
     * Salin KTP ke file baru agar kontrak lama dan baru tidak berbagi path.
     */
    private function copyKtp(Contract $source): ?string
    {
        if (! $source->ktp_photo_path) {
            return null;
        }

        $disk = Storage::disk('local');

        if (! $disk->exists($source->ktp_photo_path)) {
            return $source->ktp_photo_path;
        }

        $extension = pathinfo($source->ktp_photo_path, PATHINFO_EXTENSION);
        $path = 'ktp/'.Str::uuid().($extension !== '' ? '.'.$extension : '');

        $disk->copy($source->ktp_photo_path, $path);

        return $path;
    }
}
