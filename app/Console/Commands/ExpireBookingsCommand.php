<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Contract;
use App\Services\AuditLogger;
use App\Services\BookingService;
use App\Services\NotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class ExpireBookingsCommand extends Command
{
    protected $signature = 'bookings:expire
                            {--now= : Waktu evaluasi (Y-m-d H:i), default sekarang}';

    protected $description = 'Batalkan booking yang melewati batas waktu dan bebaskan kamarnya';

    public function handle(BookingService $bookings, NotificationService $notifications): int
    {
        $now = $this->option('now')
            ? Carbon::parse($this->option('now'))
            : now();

        $expired = Booking::query()
            ->whereIn('status', [Booking::STATUS_PENDING, Booking::STATUS_APPROVED])
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $now)
            ->with(['room.property'])
            ->get();

        $cancelledCount = 0;

        foreach ($expired as $booking) {
            // A room already handed over with an active contract must never be released.
            if ($this->hasActiveContract($booking)) {
                $booking->forceFill(['expires_at' => null])->save();

                continue;
            }

            $oldStatus = $booking->status;

            $closed = $bookings->close(
                $booking,
                Booking::STATUS_CANCELLED,
                [Booking::STATUS_PENDING, Booking::STATUS_APPROVED],
                'Dibatalkan otomatis karena melewati batas waktu konfirmasi.',
                null,
                fn (Booking $fresh) => $fresh->expires_at !== null && $fresh->expires_at->lessThanOrEqualTo($now),
            );

            if (! $closed) {
                continue;
            }

            AuditLogger::record(
                AuditLog::EVENT_BOOKING_EXPIRED,
                $closed,
                sprintf(
                    'Booking #%d atas nama %s untuk kamar %s dibatalkan otomatis karena melewati batas waktu konfirmasi. Kamar berstatus %s.',
                    $closed->id,
                    $closed->name,
                    $closed->room->room_number,
                    $closed->room->status,
                ),
                ['status' => $oldStatus],
                ['status' => Booking::STATUS_CANCELLED, 'room_status' => $closed->room->status],
            );

            $notifications->bookingExpired($closed);

            $cancelledCount++;
        }

        $this->info(sprintf('Booking kedaluwarsa: %d dibatalkan otomatis.', $cancelledCount));

        return self::SUCCESS;
    }

    private function hasActiveContract(Booking $booking): bool
    {
        return Contract::where('room_id', $booking->room_id)
            ->where('status', Contract::STATUS_ACTIVE)
            ->exists();
    }
}
