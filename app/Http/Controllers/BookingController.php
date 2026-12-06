<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Contract;
use App\Models\Room;
use App\Services\AuditLogger;
use App\Services\BookingService;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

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
                'reference' => $booking->reference,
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
            "Pengajuan booking untuk Kamar {$booking->room->room_number} berhasil dikirim. Kode booking Anda: {$booking->reference}. Admin akan menghubungi Anda sebelum {$booking->expires_at->translatedFormat('d M Y H:i')}.",
        );
    }

    public function status(Request $request, ?string $reference = null): View
    {
        $reference = strtoupper(trim((string) ($reference ?? $request->query('reference', $request->query('code', '')))));
        $booking = null;
        $lookupError = null;

        if ($reference !== '') {
            $booking = Booking::with(['room.property', 'contract'])
                ->where('reference', $reference)
                ->first();

            if (! $booking) {
                $lookupError = 'Kode booking tidak ditemukan. Periksa kembali kode yang Anda terima.';
            }
        }

        return view('bookings.status', [
            'reference' => $reference,
            'booking' => $booking,
            'lookupError' => $lookupError,
        ]);
    }

    public function cancel(Request $request, BookingService $bookings, NotificationService $notifications): RedirectResponse
    {
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:20'],
            'email' => ['required', 'email', 'max:150'],
        ]);

        $reference = strtoupper(trim($data['reference']));

        $booking = Booking::where('reference', $reference)
            ->where('email', $data['email'])
            ->first();

        if (! $booking) {
            throw ValidationException::withMessages([
                'reference' => 'Kode booking dan email tidak cocok. Periksa kembali data Anda.',
            ]);
        }

        if (! $booking->isOpen()) {
            return redirect()
                ->route('bookings.status', ['reference' => $booking->reference])
                ->with('error', 'Booking ini sudah selesai dan tidak dapat dibatalkan.');
        }

        if ($this->hasActiveContract($booking)) {
            return redirect()
                ->route('bookings.status', ['reference' => $booking->reference])
                ->with('error', 'Kamar ini sudah memiliki kontrak aktif. Hubungi admin untuk perubahan.');
        }

        $oldStatus = $booking->status;

        $closed = $bookings->close(
            $booking,
            Booking::STATUS_CANCELLED,
            [Booking::STATUS_PENDING, Booking::STATUS_APPROVED],
            'Dibatalkan oleh calon penghuni melalui halaman cek status booking.',
        );

        if (! $closed) {
            return redirect()
                ->route('bookings.status', ['reference' => $booking->reference])
                ->with('error', 'Booking ini sudah diproses. Silakan muat ulang halaman.');
        }

        AuditLogger::record(
            AuditLog::EVENT_BOOKING_CANCELLED,
            $closed,
            sprintf(
                'Booking #%d atas nama %s untuk kamar %s dibatalkan calon penghuni.',
                $closed->id,
                $closed->name,
                $closed->room->room_number,
            ),
            ['status' => $oldStatus],
            ['status' => Booking::STATUS_CANCELLED, 'room_status' => $closed->room->status],
        );

        $notifications->bookingCancelled($closed);

        return redirect()
            ->route('bookings.status', ['reference' => $closed->reference])
            ->with('success', 'Booking berhasil dibatalkan. Kamar kembali tersedia untuk calon penghuni lain.');
    }

    private function hasActiveContract(Booking $booking): bool
    {
        return Contract::where('room_id', $booking->room_id)
            ->where('status', Contract::STATUS_ACTIVE)
            ->exists();
    }
}
