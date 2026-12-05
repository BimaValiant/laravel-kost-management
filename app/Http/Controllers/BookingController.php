<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Room;
use App\Services\AuditLogger;
use App\Services\BookingService;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BookingController extends Controller
{
    public function store(Request $request, NotificationService $notifications, BookingService $bookings): RedirectResponse
    {
        $data = $request->validate([
            'room_id' => ['required', 'exists:rooms,id'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150'],
            'phone' => ['required', 'string', 'max:30'],
            'move_in_date' => ['required', 'date', 'after_or_equal:today'],
            'duration_months' => ['required', 'integer', 'min:1', 'max:24'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $booking = DB::transaction(function () use ($data, $bookings) {
            $room = Room::whereKey($data['room_id'])->lockForUpdate()->firstOrFail();

            if ($room->status !== Room::STATUS_AVAILABLE) {
                throw ValidationException::withMessages([
                    'room_id' => 'Maaf, kamar ini baru saja dibooking atau tidak lagi tersedia.',
                ]);
            }

            $booking = Booking::create([
                'room_id' => $room->id,
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'],
                'move_in_date' => $data['move_in_date'],
                'duration_months' => $data['duration_months'],
                'notes' => $data['notes'] ?? null,
                'status' => Booking::STATUS_PENDING,
                'expires_at' => $bookings->pendingDeadline(),
            ]);

            $room->update(['status' => Room::STATUS_BOOKED]);

            return $booking;
        });

        $notifications->bookingCreated($booking);

        AuditLogger::record(
            AuditLog::EVENT_BOOKING_CREATED,
            $booking,
            sprintf(
                'Booking #%d atas nama %s untuk kamar %s dibuat.',
                $booking->id,
                $booking->name,
                $booking->room->room_number,
            ),
            [],
            [
                'room_id' => $booking->room_id,
                'name' => $booking->name,
                'email' => $booking->email,
                'phone' => $booking->phone,
                'move_in_date' => $booking->move_in_date?->toDateString(),
                'duration_months' => $booking->duration_months,
                'notes' => $booking->notes,
                'status' => $booking->status,
                'expires_at' => $booking->expires_at?->toDateTimeString(),
            ],
        );

        return redirect()->route('home')->with(
            'booking_success',
            "Pengajuan booking untuk Kamar {$booking->room->room_number} berhasil dikirim. Admin akan menghubungi Anda sebelum {$booking->expires_at->translatedFormat('d M Y H:i')}.",
        );
    }
}
