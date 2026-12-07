<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Contract;
use App\Services\AuditLogger;
use App\Services\BookingService;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BookingController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->string('status')->toString();
        $search = trim((string) $request->string('search'));
        $visiblePropertyIds = $request->user()->accessiblePropertyIds();

        $bookings = Booking::query()
            ->with(['room.property', 'reviewer', 'contract'])
            ->when($visiblePropertyIds !== null, fn ($query) => $query->whereHas('room', fn ($roomQuery) => $roomQuery->whereIn('property_id', $visiblePropertyIds)))
            ->when(in_array($status, Booking::STATUSES, true), fn ($query) => $query->where('status', $status))
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhereHas('room', fn ($q) => $q->where('room_number', 'like', "%{$search}%"));
                });
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.bookings.index', [
            'bookings' => $bookings,
            'status' => $status,
            'search' => $search,
        ]);
    }

    public function approve(Request $request, Booking $booking, BookingService $bookings, NotificationService $notifications): RedirectResponse
    {
        if (! $booking->isPending()) {
            return back()->with('error', 'Pengajuan booking ini sudah diproses.');
        }

        $data = $request->validate([
            'admin_note' => ['nullable', 'string', 'max:500'],
        ]);

        $oldStatus = $booking->status;

        $booking->update([
            'status' => Booking::STATUS_APPROVED,
            'admin_note' => $data['admin_note'] ?? null,
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
            'expires_at' => $bookings->approvalDeadline($booking),
        ]);

        $booking->loadMissing('room');

        AuditLogger::record(
            AuditLog::EVENT_BOOKING_APPROVED,
            $booking,
            sprintf(
                'Booking #%d atas nama %s untuk kamar %s disetujui.',
                $booking->id,
                $booking->name,
                $booking->room->room_number,
            ),
            ['status' => $oldStatus],
            [
                'status' => $booking->status,
                'admin_note' => $booking->admin_note,
                'expires_at' => $booking->expires_at?->toDateTimeString(),
            ],
        );

        $notifications->bookingApproved($booking);

        return back()->with('success', "Booking atas nama {$booking->name} disetujui.");
    }

    public function reject(Request $request, Booking $booking, BookingService $bookings, NotificationService $notifications): RedirectResponse
    {
        $data = $request->validate([
            'admin_note' => ['nullable', 'string', 'max:500'],
        ]);

        $oldStatus = $booking->status;

        $closed = $bookings->close(
            $booking,
            Booking::STATUS_REJECTED,
            [Booking::STATUS_PENDING],
            $data['admin_note'] ?? null,
            auth()->id(),
        );

        if (! $closed) {
            return back()->with('error', 'Pengajuan booking ini sudah diproses.');
        }

        AuditLogger::record(
            AuditLog::EVENT_BOOKING_REJECTED,
            $closed,
            sprintf(
                'Booking #%d atas nama %s untuk kamar %s ditolak admin.',
                $closed->id,
                $closed->name,
                $closed->room->room_number,
            ),
            ['status' => $oldStatus],
            [
                'status' => Booking::STATUS_REJECTED,
                'admin_note' => $closed->admin_note,
                'room_status' => $closed->room->status,
            ],
        );

        $notifications->bookingRejected($closed);

        return back()->with('success', "Booking atas nama {$booking->name} ditolak dan kamar kembali tersedia.");
    }

    public function cancel(Request $request, Booking $booking, BookingService $bookings, NotificationService $notifications): RedirectResponse
    {
        if (! $booking->isOpen()) {
            return back()->with('error', 'Booking ini sudah selesai dan tidak dapat dibatalkan.');
        }

        if ($this->hasActiveContract($booking)) {
            return back()->with('error', 'Kamar ini sudah memiliki kontrak aktif. Akhiri kontrak terlebih dahulu.');
        }

        $data = $request->validate([
            'admin_note' => ['nullable', 'string', 'max:500'],
        ]);

        $oldStatus = $booking->status;

        $closed = $bookings->close(
            $booking,
            Booking::STATUS_CANCELLED,
            [Booking::STATUS_PENDING, Booking::STATUS_APPROVED],
            $data['admin_note'] ?? null,
            auth()->id(),
        );

        if (! $closed) {
            return back()->with('error', 'Booking ini sudah diproses oleh admin lain.');
        }

        AuditLogger::record(
            AuditLog::EVENT_BOOKING_CANCELLED,
            $closed,
            sprintf(
                'Booking #%d atas nama %s untuk kamar %s dibatalkan admin.',
                $closed->id,
                $closed->name,
                $closed->room->room_number,
            ),
            ['status' => $oldStatus],
            ['status' => Booking::STATUS_CANCELLED, 'room_status' => $closed->room->status],
        );

        $notifications->bookingCancelled($closed);

        return back()->with(
            'success',
            "Booking atas nama {$booking->name} dibatalkan dan kamar kembali tersedia.",
        );
    }

    private function hasActiveContract(Booking $booking): bool
    {
        return Contract::where('room_id', $booking->room_id)
            ->where('status', Contract::STATUS_ACTIVE)
            ->exists();
    }
}
