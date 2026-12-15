<?php

namespace RisoBuddy\Connector;

/**
 * Constants of the RisoBuddy store contract (risobuddy-store.v1.openapi.yaml, served with the
 * RisoBuddy backend). Kept equal to the backend's contract.types.ts and the Node connector.
 */
final class Contract
{
    /** Version of the contract this connector implements, reported in `health`. */
    public const VERSION = '1.0.0';

    /** Reported in `health`, so RisoBuddy can warn about old connectors. Equal to the release tag. */
    public const CONNECTOR_NAME = 'risobuddy/laravel-connector';

    public const CONNECTOR_VERSION = '0.2.0';

    public const FEATURES = [
        'search',
        'similar',
        'delivery_options',
        'cod_orders',
        'order_status',
        'stock_quantity',
    ];

    public const ORDER_STATES = ['pending', 'confirmed', 'shipped', 'delivered', 'cancelled'];

    /** Error code to HTTP status. */
    public const ERRORS = [
        'bad_request' => 400,
        'unauthorized' => 401,
        'not_found' => 404,
        'unsupported_feature' => 404,
        'rate_limited' => 429,
        'quote_changed' => 409,
        'out_of_stock' => 409,
        'below_minimum_order' => 409,
        'delivery_unavailable' => 409,
        'idempotency_conflict' => 409,
        'internal_error' => 500,
    ];

    /** Largest request body RisoBuddy sends, in bytes. */
    public const MAX_BODY_BYTES = 64 * 1024;

    public const BASE_PATH = '/risobuddy/v1';
}
