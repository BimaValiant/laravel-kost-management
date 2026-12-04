<?php

use App\Models\Booking;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->timestamp('expires_at')->nullable()->after('reviewed_at');
            $table->index(['status', 'expires_at']);
        });

        $pendingTtlHours = (int) config('booking.pending_ttl_hours', 48);
        $graceDays = (int) config('booking.move_in_grace_days', 3);

        // Give existing open bookings a deadline so none stay locked forever.
        DB::table('bookings')
            ->whereIn('status', [Booking::STATUS_PENDING, Booking::STATUS_APPROVED])
            ->whereNull('expires_at')
            ->orderBy('id')
            ->chunkById(200, function ($bookings) use ($pendingTtlHours, $graceDays) {
                foreach ($bookings as $booking) {
                    $expiresAt = $booking->status === Booking::STATUS_APPROVED
                        ? Carbon::parse($booking->move_in_date)->endOfDay()->addDays($graceDays)
                        : Carbon::parse($booking->created_at)->addHours($pendingTtlHours);

                    DB::table('bookings')
                        ->where('id', $booking->id)
                        ->update(['expires_at' => $expiresAt]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['status', 'expires_at']);
            $table->dropColumn('expires_at');
        });
    }
};
