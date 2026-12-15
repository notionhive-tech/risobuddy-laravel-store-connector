<?php

namespace RisoBuddy\Connector\Adapter;

/**
 * Optional: prices orders in the store's own code. Without it, the connector builds the quote
 * from getProduct() and deliveryOptions(), checking stock, order quantity limits and minimum
 * orders.
 */
interface QuotesOrders
{
    /**
     * @param  array{items: list<array{productId: string, variantId: string, quantity: int}>, deliveryOptionId: string}  $request
     * @return array{lines: list<array<string, mixed>>, subtotal: array{amount: string, currency: string}, deliveryFee: array{amount: string, currency: string}, total: array{amount: string, currency: string}}
     */
    public function quote(array $request): array;
}
