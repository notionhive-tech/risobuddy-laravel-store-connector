<?php

namespace RisoBuddy\Connector\Adapter;

/**
 * What a store gives the connector: methods that read its own database. The connector does
 * everything else: routes, signatures, request checks, rate limits, quotes, order idempotency
 * and the contract's answer formats.
 *
 * Answers are plain arrays in the contract's format (camelCase keys, prices as decimal
 * strings such as "450.00"). Optional interfaces turn on optional features:
 * FindsSimilarProducts → `similar`, OffersDelivery → `delivery_options`, OffersDelivery and
 * PlacesOrders → `cod_orders`, TracksOrders → `order_status`.
 *
 * Throw RisoBuddy\Connector\ContractError for an answer the contract defines (such as
 * `out_of_stock`). Any other exception becomes `500 internal_error`; it is reported to the
 * application's log, and its message is never sent.
 */
interface StoreAdapter
{
    /**
     * Currency, categories, filterable attributes and product page patterns. Cached by the
     * connector for `catalog_cache_seconds`.
     *
     * @return array{currency: string, categories: list<array<string, string>>, attributes: list<array<string, mixed>>, productUrlPatterns: list<string>}
     */
    public function catalog(): array;

    /**
     * Published products matching the request, best match first, at most `$request['limit']`
     * (already defaulted to 10). Attribute, price and stock filters must match the SAME
     * variant: `Helpers::productMatches()` does that for products already loaded, or put all
     * three in one `whereHas('variants', ...)`. The category filter includes subcategories:
     * `Helpers::categoryAndChildren()` lists them. The connector drops any product that breaks
     * the same-variant rule, as a safety net.
     *
     * @param  array{query: string, filters?: array<string, mixed>, page?: string, limit: int}  $request
     * @return array{products: list<array<string, mixed>>, nextPage: string|null}
     */
    public function searchProducts(array $request): array;

    /**
     * A published product, or null.
     *
     * @return array<string, mixed>|null
     */
    public function getProduct(string $id): ?array;
}
