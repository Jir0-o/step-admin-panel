<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Discount API compatibility mode
    |--------------------------------------------------------------------------
    |
    | New POS clients authenticate with Laravel Sanctum Bearer tokens.
    |
    | Legacy compatibility is intentionally isolated in one middleware so it
    | can be retired later without touching DiscountRequestController.
    |
    | TO REMOVE ALL OLD POS COMPATIBILITY LATER:
    |     change legacy.enabled to false
    |
    | When legacy.enabled is false, POST /api/discount-requests and
    | GET /api/discount-requests/status/{tempCartId} require a valid Sanctum
    | Bearer token just like the current POS clients.
    |
    */
    'legacy' => [
        // Temporary compatibility switch for already-deployed old stores.
        'enabled' => true,

        // The original uploaded old POS called request/status without auth.
        // Keep this true only while those old stores are still in service.
        'allow_unauthenticated' => true,

        // Optional shared token for older variants that already send a token.
        // Accepted through X-Discount-Token, X-Mother-Token, X-API-Token,
        // Authorization: Bearer/Token/Legacy <token>, or api_token/token body.
        'token' => env('DISCOUNT_LEGACY_TOKEN', ''),
    ],
];
