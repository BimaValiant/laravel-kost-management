<?php

$isProduction = (bool) filter_var(env('MIDTRANS_IS_PRODUCTION', false), FILTER_VALIDATE_BOOLEAN);
$baseUrl = $isProduction ? 'https://app.midtrans.com' : 'https://app.sandbox.midtrans.com';
$apiUrl = $isProduction ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com';

return [
    'server_key' => env('MIDTRANS_SERVER_KEY', ''),
    'client_key' => env('MIDTRANS_CLIENT_KEY', ''),
    'is_production' => $isProduction,

    'snap_url' => env('MIDTRANS_SNAP_URL', $baseUrl.'/snap/v1/transactions'),
    'snap_js_url' => env('MIDTRANS_SNAP_JS_URL', $baseUrl.'/snap/snap.js'),
    'api_url' => env('MIDTRANS_API_URL', $apiUrl),
];
