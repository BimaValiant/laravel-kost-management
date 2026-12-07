<?php

use App\Models\Room;
use App\Models\SiteSetting;
use Illuminate\Support\Carbon;

if (! function_exists('site_setting')) {
    /**
     * Read a public site setting, falling back to config defaults.
     */
    function site_setting(string $key, mixed $default = null): mixed
    {
        return SiteSetting::get($key, $default);
    }
}

if (! function_exists('site_whatsapp_number')) {
    function site_whatsapp_number(): string
    {
        $number = preg_replace('/\D+/', '', (string) site_setting('contact.whatsapp', config('whatsapp.booking_number')));

        return $number !== '' ? $number : '62';
    }
}

if (! function_exists('site_whatsapp_url')) {
    function site_whatsapp_url(?string $message = null): string
    {
        $url = 'https://wa.me/'.site_whatsapp_number();

        if ($message !== null && $message !== '') {
            $url .= '?text='.rawurlencode($message);
        }

        return $url;
    }
}

if (! function_exists('rupiah')) {
    function rupiah(mixed $amount): string
    {
        return 'Rp '.number_format((float) $amount, 0, ',', '.');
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
        $message = sprintf(
            'Halo, saya tertarik booking kamar %s (%s) di %s seharga %s/bulan. Mohon info ketersediaannya.',
            $room->room_number,
            $room->type,
            $room->property->name,
            rupiah($room->price_monthly),
        );

        return site_whatsapp_url($message);
    }
}
