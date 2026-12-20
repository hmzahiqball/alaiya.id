<?php

$isProduction = filter_var(env('MIDTRANS_IS_PRODUCTION', false), FILTER_VALIDATE_BOOLEAN);

return [
    'merchant_id' => env('MIDTRANS_MERCHANT_ID', ''),
    'client_key' => env('MIDTRANS_CLIENT_KEY', ''),
    'server_key' => env('MIDTRANS_SERVER_KEY', ''),
    'signature_key' => env('MIDTRANS_SIGNATURE_KEY', ''),
    'is_production' => $isProduction,
    'is_sanitized' => true,
    'is_3ds' => true,
    'snap_url' => $isProduction
        ? 'https://app.midtrans.com/snap/v1/transactions'
        : 'https://app.sandbox.midtrans.com/snap/v1/transactions',
    'snap_js_url' => $isProduction
        ? 'https://app.midtrans.com/snap/snap.js'
        : 'https://app.sandbox.midtrans.com/snap/snap.js',
    'core_api_url' => $isProduction
        ? 'https://api.midtrans.com/v2'
        : 'https://api.sandbox.midtrans.com/v2',
    'simulator_url' => 'https://simulator.sandbox.midtrans.com/',
    'ca_bundle' => env('MIDTRANS_CA_BUNDLE'),
];
