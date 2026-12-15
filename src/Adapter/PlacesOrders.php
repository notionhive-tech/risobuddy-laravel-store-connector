<?php

namespace RisoBuddy\Connector\Adapter;

/** With OffersDelivery, turns on the `cod_orders` feature. */
interface PlacesOrders
{
    /**
     * Creates a PENDING cash-on-delivery order. Called only after the connector has quoted
     * the order again and found the customer's total unchanged, and only once per
     * Idempotency-Key while the connector's cache remembers it (24 hours). Store
     * `$order['idempotencyKey']` with the order under a unique constraint for a check of your
     * own.
     *
     * @param  array{items: list<array{productId: string, variantId: string, quantity: int}>, deliveryOption: array<string, mixed>, customer: array<string, mixed>, quote: array<string, mixed>, paymentMethod: 'cod', idempotencyKey: string}  $order
     * @return array{orderNumber: string|int, status?: string}
     */
    public function placeOrder(array $order): array;
}
