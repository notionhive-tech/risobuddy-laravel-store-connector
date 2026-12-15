<?php

namespace RisoBuddy\Connector\Tests\Fixtures;

use RisoBuddy\Connector\Adapter\StoreAdapter;

/** A store with only the required methods, and a product with a mistake in it. */
class CatalogOnlyAdapter implements StoreAdapter
{
    public function catalog(): array
    {
        return ['currency' => 'BDT', 'categories' => [], 'attributes' => [], 'productUrlPatterns' => []];
    }

    public function searchProducts(array $request): array
    {
        return ['products' => [], 'nextPage' => null];
    }

    public function getProduct(string $id): ?array
    {
        if ($id === 'boom') {
            throw new \RuntimeException('Database password is hunter2');
        }

        return [
            'id' => $id,
            'name' => 'Broken',
            'description' => '',
            'url' => 'https://shop.example/product/broken',
            'images' => [],
            'category' => null,
            'price' => ['amount' => 450.5, 'currency' => 'BDT'],
            'inStock' => true,
            'variants' => [],
        ];
    }
}
