<?php

use App\Models\Room;
use Illuminate\Support\Carbon;

if (! function_exists('rupiah')) {
    function rupiah(mixed $amount): string
    {
        return 'Rp '.number_format((float) $amount, 0, ',', '.');
    }
}

if (! function_exists('month_options')) {
    /**
     * Monthly options for filters, from 12 months before up to the current month.
     *
     * @return array<string, string>
     */
    function month_options(int $past = 11, int $future = 0): array
    {
        $options = [];
        $start = now()->startOfMonth()->subMonths($past);

        for ($i = 0; $i <= $past + $future; $i++) {
            $month = $start->copy()->addMonths($i);
            $options[$month->format('Y-m')] = $month->translatedFormat('F Y');
        }

        return $options;
    }
}

if (! function_exists('parse_month')) {
    function parse_month(?string $month): Carbon
    {
        if ($month && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            return Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        }

        return now()->startOfMonth();
    }
}

if (! function_exists('wa_booking_url')) {
    function wa_booking_url(Room $room): string
    {
        $number = preg_replace('/\D+/', '', (string) config('whatsapp.booking_number')) ?: '62';
        $message = sprintf(
            'Halo, saya tertarik booking kamar %s (%s) di %s seharga %s/bulan. Mohon info ketersediaannya.',
            $room->room_number,
            $room->type,
            $room->property->name,
            rupiah($room->price_monthly),
        );

        return 'https://wa.me/'.$number.'?text='.rawurlencode($message);
    }
}
