<?php

/*
|--------------------------------------------------------------------------
| Payment gateways (placeholders only)
|--------------------------------------------------------------------------
| No live keys live in code or in .env.example. Every gateway defaults to
| sandbox mode and stays disabled until its credentials are set in .env.
| PayStation = international cards (already purchased, needs international
| activation confirmed). SSLCommerz / aamarPay = local bKash, Nagad, cards.
*/

return [

    'default' => env('PAYMENT_GATEWAY', 'sslcommerz'),

    // Sandbox fee percentages used by the GatewayStub only. No live charge.
    'fee_percent' => [
        'sslcommerz' => 2.5,
        'aamarpay' => 2.5,
        'paystation' => 2.25,
    ],

    'gateways' => [

        'paystation' => [
            'enabled' => (bool) env('PAYSTATION_ENABLED', false),
            'sandbox' => (bool) env('PAYSTATION_SANDBOX', true),
            'merchant_id' => env('PAYSTATION_MERCHANT_ID'),
            'password' => env('PAYSTATION_PASSWORD'),
            'base_url' => env('PAYSTATION_BASE_URL'),
        ],

        'sslcommerz' => [
            'enabled' => (bool) env('SSLCOMMERZ_ENABLED', false),
            'sandbox' => (bool) env('SSLCOMMERZ_SANDBOX', true),
            'store_id' => env('SSLCOMMERZ_STORE_ID'),
            'store_password' => env('SSLCOMMERZ_STORE_PASSWORD'),
        ],

        'aamarpay' => [
            'enabled' => (bool) env('AAMARPAY_ENABLED', false),
            'sandbox' => (bool) env('AAMARPAY_SANDBOX', true),
            'store_id' => env('AAMARPAY_STORE_ID'),
            'signature_key' => env('AAMARPAY_SIGNATURE_KEY'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Subscriptions rail (Merchant of Record)
    |--------------------------------------------------------------------------
    | Paddle / Polar are the subscriptions-only rail: they sell the plan in
    | their own name, handle tax, and pay out by bank wire. They are NEVER
    | used for escrow deal money — deals stay on PayStation / SSLCommerz /
    | aamarPay above. Placeholders only: no credentials are set and no live
    | calls are wired. Until a real gateway is implemented, subscriptions
    | are billed through the "stub" provider (no network, no charge).
    */
    'subscriptions' => [
        'provider' => env('SUBSCRIPTION_PAYMENT_PROVIDER', 'stub'),

        'paddle' => [
            'enabled' => (bool) env('PADDLE_ENABLED', false),
            'api_key' => env('PADDLE_API_KEY'),
        ],

        'polar' => [
            'enabled' => (bool) env('POLAR_ENABLED', false),
            'access_token' => env('POLAR_ACCESS_TOKEN'),
        ],
    ],

    /*
    | Payout rails (Lane K, record + route only — no live money).
    | These are the ways a creator can be paid out; the rail and the
    | reference are stored on the deal, the money moves outside TrendStar
    | except on Escrow. Commission / referral math is identical on every rail.
    */
    'payout_rails' => [
        'wise' => ['label' => 'Wise', 'channel' => 'wise'],
        'payoneer' => ['label' => 'Payoneer Receiving Account', 'channel' => 'payoneer'],
        'crypto_p2p' => ['label' => 'Crypto P2P', 'channel' => 'crypto_p2p'],
    ],

    /*
    | How the company itself receives money from brands.
    | PayStation = PRIMARY international rail (already purchased; needs
    | international activation confirmed + one live international card
    | test — owner-gated). SSLCommerz = backup. Payoneer Business =
    | invoice rail for large B2B deals. SWIFT = wire for large deals.
    | Paddle / Polar = subscriptions ONLY (a merchant of record cannot
    | sell services, so never escrow deal money). Stripe does NOT work
    | for a Bangladesh-registered business. PayPal receiving is NOT
    | launched in Bangladesh yet.
    */
    'company_receiving' => [
        'primary' => 'paystation',
        'backup' => 'sslcommerz',
        'payoneer_business_invoice' => true,
        'swift_wire' => true,
        'paddle_polar_subscriptions_only' => true,
        'stripe_available' => false,
        'paypal_receiving_available' => false,
    ],
];
