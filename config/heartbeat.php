<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Default timezone / units
    |--------------------------------------------------------------------------
    |
    | Applied to scheduled coaching reports, daily log boundaries, and any
    | display layer that needs to render dates in the user's local context
    | before a per-user override exists.
    |
    */

    'timezone' => env('HEARTBEAT_TIMEZONE', 'UTC'),

    'units' => env('HEARTBEAT_UNITS', 'metric'),

    /*
     * Locales a user may choose, keyed by the app locale code => human label. Single source of truth
     * for the SetLocale middleware allowlist, the profile selector, and locale validation.
     */
    'locales' => [
        'pt_BR' => 'Português (Brasil)',
        'nl_BE' => 'Nederlands (België)',
        'en' => 'English',
    ],

    /*
    |--------------------------------------------------------------------------
    | AI Health Coach (Prism PHP)
    |--------------------------------------------------------------------------
    */

    /*
    |--------------------------------------------------------------------------
    | Psychotherapy session booking
    |--------------------------------------------------------------------------
    |
    | One named practitioner, not a marketplace, which is why there is no
    | practitioner table: the identity lives here the same way the scale and
    | APNs single-instance settings do.
    |
    | Booking opens at 16. 16 and 17 year olds are still minors in Brazil and
    | across most of the EU, so below guardian_consent_below_age a recorded,
    | unrevoked guardian consent is also required. notice_version pins which
    | wording a client agreed to; bump it whenever that wording changes, or
    | old consents will silently claim agreement to text nobody saw.
    |
    */

    'therapy' => [
        'practitioner_name' => env('THERAPY_PRACTITIONER_NAME'),
        'timezone' => env('THERAPY_TIMEZONE', env('HEARTBEAT_TIMEZONE', 'UTC')),
        'session_minutes' => (int) env('THERAPY_SESSION_MINUTES', 50),
        'booking_lead_minutes' => (int) env('THERAPY_BOOKING_LEAD_MINUTES', 120),
        'cancellation_window_minutes' => (int) env('THERAPY_CANCELLATION_WINDOW_MINUTES', 1440),
        'minimum_age' => (int) env('THERAPY_MINIMUM_AGE', 16),
        'guardian_consent_below_age' => (int) env('THERAPY_GUARDIAN_CONSENT_BELOW_AGE', 18),
        'notice_version' => env('THERAPY_NOTICE_VERSION', '2026-08-09'),
    ],

    'coach' => [
        'provider' => env('PRISM_DEFAULT_PROVIDER', 'openai'),
        'model' => env('PRISM_DEFAULT_MODEL', 'gpt-5-mini'),
        'max_tool_steps' => (int) env('COACH_MAX_TOOL_STEPS', 6),
    ],

    /*
    | Prescription OCR/parsing uses its own model: it needs cheap, document-
    | and image-capable vision (the coach model may be text-only).
    */
    'prescriptions' => [
        'provider' => env('PRESCRIPTION_PARSER_PROVIDER', env('PRISM_DEFAULT_PROVIDER', 'openai')),
        'model' => env('PRESCRIPTION_PARSER_MODEL', 'gpt-4o-mini'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Bluetooth — Xiaomi Mi Body Composition Scale 2
    |--------------------------------------------------------------------------
    |
    | Service and characteristic UUIDs follow the Bluetooth SIG Body
    | Composition Service (0x181B / 0x2A9C) which the Mi BCS2 advertises
    | with its Mi-custom 13-byte payload (year LE u16, month, day, hour,
    | min, sec, impedance LE u16, weight LE u16 in 200 g units).
    |
    */

    'scale' => [
        'service_uuid' => env('SCALE_SERVICE_UUID', '0000181b-0000-1000-8000-00805f9b34fb'),
        'weight_characteristic_uuid' => env('SCALE_WEIGHT_CHAR_UUID', '00002a9c-0000-1000-8000-00805f9b34fb'),
        'name_prefixes' => array_values(array_filter(
            array_map('trim', explode(',', (string) env('SCALE_DEVICE_NAME_PREFIXES', 'MIBCS,MIBFS,MI_SCALE2,MI SCALE2')))
        )),
        'bridge_token_name' => env('SCALE_BRIDGE_TOKEN_NAME', 'scale-bridge'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Push notifications (Apple APNs)
    |--------------------------------------------------------------------------
    |
    | Token-based (.p8) APNs auth. `bundle_id` doubles as the apns-topic.
    | Provide the key inline (`APNS_PRIVATE_KEY`, raw or base64 PEM — preferred
    | for a managed prod secret) or by path (`APNS_PRIVATE_KEY_PATH`, resolved
    | against the project root in dev). Sending is a no-op unless enabled and a
    | key resolves, mirroring the AI-keys-optional degradation.
    |
    */

    'push' => [
        'apns' => [
            'enabled' => (bool) env('APNS_ENABLED', false),
            'environment' => env('APNS_ENVIRONMENT', 'sandbox'),
            'key_id' => env('APNS_KEY_ID'),
            'team_id' => env('APNS_TEAM_ID'),
            'bundle_id' => env('APNS_BUNDLE_ID'),
            'private_key' => env('APNS_PRIVATE_KEY'),
            'private_key_path' => env('APNS_PRIVATE_KEY_PATH'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Web search (Tavily)
    |--------------------------------------------------------------------------
    */

    'search' => [
        'tavily' => [
            'endpoint' => env('TAVILY_ENDPOINT', 'https://api.tavily.com'),
            'key' => env('TAVILY_API_KEY'),
            'default_depth' => env('TAVILY_DEFAULT_DEPTH', 'advanced'),
            'default_max_results' => (int) env('TAVILY_DEFAULT_MAX_RESULTS', 5),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Subscriptions (Apple StoreKit2 — AI is a paid feature)
    |--------------------------------------------------------------------------
    |
    | `enforce` is the safety switch: it stays FALSE until App Store Connect
    | products exist and a real sandbox purchase has granted entitlement on a
    | device. While false the gating middleware is inert. `grandfather_before`
    | grants permanent access to users created on/before that timestamp so an
    | enforcement flip can never lock out the existing base. Apple-signed data
    | (App Store Server API / Server Notifications v2) is the SOLE authority;
    | client-posted entitlement is never trusted.
    |
    */

    'subscriptions' => [
        'enforce' => (bool) env('SUBSCRIPTIONS_ENFORCE', false),
        'grandfather_before' => env('SUBSCRIPTIONS_GRANDFATHER_BEFORE'),
        'entitlement' => 'ai',

        // Free-tier monthly limits per quota pool. Meal + workout estimates share `estimations`;
        // the coach has its own `coach_messages` pool.
        'free' => [
            'estimations_limit' => (int) env('AI_FREE_ESTIMATIONS_LIMIT', 10),
            'coach_messages_limit' => (int) env('AI_FREE_COACH_MESSAGES_LIMIT', 15),
            'energy_insight_limit' => (int) env('AI_FREE_ENERGY_INSIGHT_LIMIT', 3),
        ],

        // Paid fair-use cap per pool. Entitled users are NOT unlimited: they get a generous monthly
        // budget that comfortably clears normal and 95th-percentile use (heavy ~150 coach msgs/mo,
        // extreme ~300) and only bites true abuse, bounding the token-cost tail. Same block-only-when-
        // enforced semantics as the free tier, so it is inert during the observe-only rollout.
        'paid' => [
            'estimations_limit' => (int) env('AI_PAID_ESTIMATIONS_LIMIT', 1000),
            'coach_messages_limit' => (int) env('AI_PAID_COACH_MESSAGES_LIMIT', 1000),
            'energy_insight_limit' => (int) env('AI_PAID_ENERGY_INSIGHT_LIMIT', 1000),
        ],

        // Observe-only cost telemetry. Interim per-call cost ESTIMATES (USD) used solely to size the
        // AI-spend tail per user/segment before flipping enforcement — never for gating. The usage
        // event table records one row per call with no token counts, and the coach streams, so real
        // provider spend is not captured here; revise these from the first paid cohort's actuals. A
        // coach turn costs more than a single estimation (tool steps + larger context).
        'telemetry' => [
            'cost_per_call' => [
                'estimations' => (float) env('AI_COST_PER_ESTIMATION_USD', 0.002),
                'coach_messages' => (float) env('AI_COST_PER_COACH_MESSAGE_USD', 0.01),
                'energy_insight' => (float) env('AI_COST_PER_ENERGY_INSIGHT_USD', 0.01),
            ],
        ],
        'products' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env(
                'SUBSCRIPTION_PRODUCT_IDS',
                'aerolambda.tech.heartbeatapp.pro.monthly,aerolambda.tech.heartbeatapp.pro.yearly'
            ))
        ))),

        // Web (Paddle) price ids for the same Pro entitlement. Empty until the prices exist in
        // Paddle; the checkout only renders a Subscribe button for a price that is configured, so a
        // missing id leaves the paywall inert rather than broken.
        'paddle' => [
            'prices' => array_filter([
                'monthly' => env('PADDLE_PRICE_MONTHLY'),
                'yearly' => env('PADDLE_PRICE_YEARLY'),
            ]),
        ],

        // Apple Root CA G3, used to anchor the x5c chain on every signed payload. Provide inline
        // PEM (preferred managed secret) or by path (dev). No root configured => verification fails
        // closed (which is harmless while `enforce` is false).
        'apple_root_ca' => env('APPLE_ROOT_CA'),
        'apple_root_ca_path' => env('APPLE_ROOT_CA_PATH'),

        // Outbound App Store Server API (.p8) credentials. Config only this phase; the status-refresh
        // client is deferred — verify + the webhook already keep entitlement current.
        'server_api' => [
            'key_id' => env('APP_STORE_KEY_ID'),
            'issuer_id' => env('APP_STORE_ISSUER_ID'),
            'private_key' => env('APP_STORE_PRIVATE_KEY'),
            'bundle_id' => env('APNS_BUNDLE_ID', 'aerolambda.tech.heartbeatapp'),
        ],
    ],

];
