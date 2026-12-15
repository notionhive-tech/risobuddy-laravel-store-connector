<?php

return [

    /*
    | The secret from the RisoBuddy dashboard (Store → Connect). During a rotation, put the new
    | one in RISOBUDDY_SECRET and the old one in RISOBUDDY_PREVIOUS_SECRET for 24 hours.
    */
    'secret' => env('RISOBUDDY_SECRET'),

    'previous_secret' => env('RISOBUDDY_PREVIOUS_SECRET'),

    /*
    | Your adapter class, implementing RisoBuddy\Connector\Adapter\StoreAdapter. It is resolved
    | from the container, so its constructor can ask for anything the application binds. You
    | can also bind StoreAdapter yourself in a service provider and leave this null.
    */
    'adapter' => env('RISOBUDDY_ADAPTER'),

    /*
    | Where the routes start. '' serves https://shop.example/risobuddy/v1/...; 'api' serves
    | https://shop.example/api/risobuddy/v1/... Enter the same address, without /risobuddy/v1,
    | in the dashboard.
    */
    'path' => env('RISOBUDDY_PATH', ''),

    /*
    | Extra middleware for the routes. None by default: the routes need no session, cookies
    | or CSRF token, and RisoBuddy signs its requests.
    */
    'middleware' => [],

    /*
    | Require signed requests on the product routes too (`publicProducts: false` in health).
    | The order routes always require them.
    */
    'require_signature' => (bool) env('RISOBUDDY_REQUIRE_SIGNATURE', false),

    /*
    | Send exact stock levels (`stockQuantity`, feature `stock_quantity`). Off by default:
    | stock levels are often private. When off, the connector removes them from every answer.
    */
    'stock_quantity' => (bool) env('RISOBUDDY_STOCK_QUANTITY', false),

    /*
    | Shown in the dashboard, for RisoBuddy's support. Null reports Laravel and its version.
    | Example: ['name' => 'my-shop', 'version' => '2.3.0'].
    */
    'platform' => null,

    /*
    | Requests per client address and minute. RisoBuddy signs its requests and gets the
    | higher limit. false turns limiting off, for example when a proxy already limits.
    | Behind a proxy, configure Laravel's TrustProxies so the client address is right.
    */
    'rate_limit' => [
        'signed' => 600,
        'unsigned' => 60,
    ],

    /*
    | The cache store for the catalogue and for order answers (idempotency, 24 hours). Null is
    | the application's default store. With several servers it must be shared (redis,
    | database, memcached) and support locks; the array store forgets everything per request.
    */
    'cache_store' => env('RISOBUDDY_CACHE_STORE'),

    'catalog_cache_seconds' => 60,

];
