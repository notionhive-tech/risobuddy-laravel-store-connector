<?php

namespace RisoBuddy\Connector\Adapter;

/** Turns on the `order_status` feature. */
interface TracksOrders
{
    /**
     * The order's status, or null when the order does not exist OR the phone does not match
     * it. `Helpers::samePhone()` compares phone numbers written differently.
     *
     * @return array{orderNumber: string, status: string, updatedAt: string}|null
     */
    public function orderStatus(string $orderNumber, string $phone): ?array;
}
