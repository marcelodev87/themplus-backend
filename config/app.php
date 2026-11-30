<?php

return [
    'name' => env('APP_NAME', 'Laravel'),

    'env' => env('APP_ENV', 'production'),

    'debug' => (bool) env('APP_DEBUG', false),

    'url' => env('APP_URL', 'http://localhost'),

    'timezone' => env('APP_TIMEZONE', 'UTC'),

    'locale' => env('APP_LOCALE', 'en'),

    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'en'),

    'faker_locale' => env('APP_FAKER_LOCALE', 'en_US'),

    'cipher' => 'AES-256-CBC',

    'key' => env('APP_KEY'),
    'cnpj_etika' => env('CNPJ_ETIKA'),

    'previous_keys' => [
        ...array_filter(
            explode(',', env('APP_PREVIOUS_KEYS', ''))
        ),
    ],

    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

    'asaas_webhook_token' => env('ASAAS_WEBHOOK_TOKEN'),
    'asaas_api_key' => env('ASAAS_API_KEY'),
    'asaas_url' => env('ASAAS_URL'),
    'asaas_adress_key' => env('ASAAS_ADDRESS_KEY'),

    // Planos liberados para pagamento com cartão (ids separados por vírgula).
    'subscriptions_available' => env('SUBSCRIPTIONS_AVAILABLE', ''),

    // Usados só pelo comando simulate:asaas-pix-webhook (desenvolvimento).
    'simulate_payment_user_id' => env('USER_ID_SIMULATE_PAYMENT_ASAAS'),
    'simulate_payment_subscription_id' => env('SUBSCRIPTION_ID_SIMULATE_PAYMENT_ASAAS'),
    'ngrok_domain' => env('NGROK_DOMAIN'),
];
