<?php

namespace RisoBuddy\Connector\Adapter;

/** Turns on the `delivery_options` feature, and with PlacesOrders `cod_orders`. */
interface OffersDelivery
{
    /**
     * Delivery areas for these items. Unknown products are `not_found`.
     *
     * @param  list<array{productId: string, variantId: string, quantity: int}>  $items
     * @return list<array{id: string, label: string, fee: array{amount: string, currency: string}, estimatedDays?: array{min: int, max: int}, minimumOrder?: array{amount: string, currency: string}}>
     */
    public function deliveryOptions(array $items): array;
}
