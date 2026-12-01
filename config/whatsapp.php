<?php

return [
    'token' => env('FONNTE_TOKEN', ''),
    'endpoint' => env('FONNTE_ENDPOINT', 'https://api.fonnte.com/send'),
    'enabled' => (bool) filter_var(env('FONNTE_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    'booking_number' => env('WHATSAPP_BOOKING_NUMBER', '6281234567890'),
];
