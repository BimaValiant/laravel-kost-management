<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Contract;
use App\Models\Room;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class BookingService
{
    /**
     * Close an open booking and release its room when nothing else holds it.
     *
     * @param  list<string>  $fromStatuses
     */
    public function close(
        Booking $booking,
        string $status,
        array $fromStatuses,
        ?string $adminNote = null,
        ?int $reviewedBy = null,
        ?callable $guard = null,
    ): ?Booking {
        return DB::transaction(function () use ($booking, $status, $fromStatuses, $adminNote, $reviewedBy, $guard) {
            $locked = Booking::whereKey($booking->getKey())->lockForUpdate()->first();

            if (! $locked || ! in_array($locked->status, $fromStatuses, true)) {
                return null;
            }

            if ($guard && ! $guard($locked)) {
                return null;
            }

            $locked->update([
                'status' => $status,
                'admin_note' => $adminNote,
                'reviewed_by' => $reviewedBy,
                'reviewed_at' => now(),
            ]);

            $this->releaseRoom($locked->room_id);

            return $locked->fresh(['room.property']);
        });
    }

    /**
     * Put a booked room back to available unless something still holds it.
     */
    public function releaseRoom(int $roomId): void
    {
        $room = Room::whereKey($roomId)->lockForUpdate()->first();

        if (! $room || $room->status !== Room::STATUS_BOOKED) {
            return;
        }

        $hasActiveContract = Contract::where('room_id', $roomId)
            ->where('status', Contract::STATUS_ACTIVE)
            ->exists();

        $hasOtherBooking = Booking::where('room_id', $roomId)
            ->whereIn('status', [Booking::STATUS_PENDING, Booking::STATUS_APPROVED])
            ->exists();

        if (! $hasActiveContract && ! $hasOtherBooking) {
            $room->update(['status' => Room::STATUS_AVAILABLE]);
        }
    }

    public function pendingDeadline(): Carbon
    {
        return now()->addHours(max(1, (int) config('booking.pending_ttl_hours', 48)));
    }

    /**
     * Approved bookings hold the room until the planned move-in date plus a grace period.
     */
    public function approvalDeadline(Booking $booking): Carbon
    {
        $graceDays = max(0, (int) config('booking.move_in_grace_days', 3));
        $deadline = $booking->move_in_date->copy()->endOfDay()->addDays($graceDays);

        return $deadline->greaterThan($this->pendingDeadline())
            ? $deadline
            : $this->pendingDeadline();
    }
}
