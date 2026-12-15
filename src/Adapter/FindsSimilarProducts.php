<?php

namespace RisoBuddy\Connector\Adapter;

/** Turns on the `similar` feature. */
interface FindsSimilarProducts
{
    /**
     * Related products without the product itself, or null when the product does not exist.
     *
     * @return list<array<string, mixed>>|null
     */
    public function similarProducts(string $id, int $limit): ?array;
}
