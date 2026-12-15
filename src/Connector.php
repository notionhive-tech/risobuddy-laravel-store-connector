<?php

namespace RisoBuddy\Connector;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Foundation\Application;
use RisoBuddy\Connector\Adapter\FindsSimilarProducts;
use RisoBuddy\Connector\Adapter\OffersDelivery;
use RisoBuddy\Connector\Adapter\PlacesOrders;
use RisoBuddy\Connector\Adapter\QuotesOrders;
use RisoBuddy\Connector\Adapter\StoreAdapter;
use RisoBuddy\Connector\Adapter\TracksOrders;

/**
 * The contract's answers, from the store's adapter. Checks every adapter answer against the
 * contract, so a mistake in the store's code shows up as a clear error in its log instead of a
 * broken card in the chat. HTTP, signatures and idempotency are in the Http namespace.
 */
class Connector
{
    /** @var array<string, mixed>|null */
    private ?array $catalog = null;

    /**
     * @param  array<string, mixed>  $config  The `risobuddy` configuration.
     */
    public function __construct(
        private readonly StoreAdapter $adapter,
        private readonly Cache $cache,
        private readonly Application $app,
        private readonly array $config,
    ) {}

    public function adapter(): StoreAdapter
    {
        return $this->adapter;
    }

    /** @return list<string> */
    public function features(): array
    {
        $features = ['search'];
        if ($this->adapter instanceof FindsSimilarProducts) {
            $features[] = 'similar';
        }
        if ($this->adapter instanceof OffersDelivery) {
            $features[] = 'delivery_options';
            if ($this->adapter instanceof PlacesOrders) {
                $features[] = 'cod_orders';
            }
        }
        if ($this->adapter instanceof TracksOrders) {
            $features[] = 'order_status';
        }
        if (! empty($this->config['stock_quantity'])) {
            $features[] = 'stock_quantity';
        }

        return $features;
    }

    /** @return array<string, mixed> */
    public function health(): array
    {
        $platform = $this->config['platform'] ?? null;

        return [
            'contractVersion' => Contract::VERSION,
            'connector' => ['name' => Contract::CONNECTOR_NAME, 'version' => Contract::CONNECTOR_VERSION],
            'platform' => is_array($platform) && isset($platform['name'])
                ? array_filter($platform, fn ($value) => $value !== null)
                : ['name' => 'laravel', 'version' => $this->app->version()],
            'features' => $this->features(),
            'publicProducts' => empty($this->config['require_signature']),
        ];
    }

    /** @return array<string, mixed> */
    public function catalog(): array
    {
        $seconds = (int) ($this->config['catalog_cache_seconds'] ?? 60);

        return $this->catalog ??= $seconds > 0
            ? $this->cache->remember('risobuddy:catalog', $seconds, fn () => $this->checkedCatalog())
            : $this->checkedCatalog();
    }

    /**
     * @param  array<string, mixed>  $request  A checked search request.
     * @return array{products: list<array<string, mixed>>, nextPage: string|null}
     */
    public function search(array $request): array
    {
        $price = $request['filters']['price'] ?? null;
        $currency = $this->catalog()['currency'];
        if ($price !== null && $price['currency'] !== $currency) {
            throw new ContractError('bad_request', "Prices are in {$currency}");
        }
        $request['limit'] ??= 10;
        $list = $this->answer('search answer', 'productList', $this->adapter->searchProducts($request));
        $products = array_filter(
            $list['products'],
            fn (array $product) => Helpers::productMatches($product, $request['filters'] ?? []),
        );

        return [
            'products' => array_map($this->withoutStock(...), array_slice(array_values($products), 0, $request['limit'])),
            'nextPage' => $list['nextPage'],
        ];
    }

    /** @return array<string, mixed> */
    public function product(string $id): array
    {
        $product = $this->checkedProduct($id);
        if ($product === null) {
            throw new ContractError('not_found', "No product {$id}");
        }

        return $this->withoutStock($product);
    }

    /** @return array{products: list<array<string, mixed>>} */
    public function similar(string $id, int $limit): array
    {
        $products = $this->adapter instanceof FindsSimilarProducts
            ? $this->adapter->similarProducts($id, $limit)
            : throw new ContractError('unsupported_feature', 'This store does not offer similar');
        if ($products === null) {
            throw new ContractError('not_found', "No product {$id}");
        }
        $checked = $this->answer('similar products', 'similarProducts', ['products' => $products]);
        $others = array_filter($checked['products'], fn (array $product) => $product['id'] !== $id);

        return ['products' => array_map($this->withoutStock(...), array_slice(array_values($others), 0, $limit))];
    }

    /**
     * @param  list<array{productId: string, variantId: string, quantity: int}>  $items
     * @return array{options: list<array<string, mixed>>}
     */
    public function deliveryOptions(array $items): array
    {
        return $this->answer('delivery options', 'deliveryOptions', ['options' => $this->delivery()->deliveryOptions($items)]);
    }

    /**
     * @param  array{items: list<array<string, mixed>>, deliveryOptionId: string}  $request
     * @return array<string, mixed>
     */
    public function quote(array $request): array
    {
        return $this->priced($request['items'], $request['deliveryOptionId'])['quote'];
    }

    /**
     * Quotes the order again and places it when the customer's total is unchanged.
     *
     * @param  array<string, mixed>  $request  A checked order request.
     * @return array{orderNumber: string, status: string, total: array<string, string>}
     */
    public function placeOrder(array $request, string $idempotencyKey): array
    {
        if (! $this->adapter instanceof PlacesOrders) {
            throw new ContractError('unsupported_feature', 'This store does not offer cod_orders');
        }
        ['quote' => $quote, 'deliveryOption' => $deliveryOption] = $this->priced($request['items'], $request['deliveryOptionId']);
        // The customer confirmed a total; if prices or delivery changed since, they confirm again.
        if (! Decimal::sameMoney($quote['total'], $request['expectedTotal'])) {
            throw new ContractError('quote_changed', 'The total has changed', quote: $quote);
        }
        $placed = $this->adapter->placeOrder([
            'items' => $request['items'],
            'deliveryOption' => $deliveryOption,
            'customer' => $request['customer'],
            'quote' => $quote,
            'paymentMethod' => 'cod',
            'idempotencyKey' => $idempotencyKey,
        ]);

        return $this->answer('order', 'order', [
            'orderNumber' => (string) ($placed['orderNumber'] ?? ''),
            'status' => $placed['status'] ?? 'pending',
            'total' => $quote['total'],
        ]);
    }

    /** @return array{orderNumber: string, status: string, updatedAt: string} */
    public function orderStatus(string $orderNumber, string $phone): array
    {
        $status = $this->adapter instanceof TracksOrders
            ? $this->adapter->orderStatus($orderNumber, $phone)
            : throw new ContractError('unsupported_feature', 'This store does not offer order_status');
        // The same answer for "no such order" and "wrong phone", so numbers cannot be guessed.
        if ($status === null) {
            throw new ContractError('not_found', 'No matching order');
        }

        return $this->answer('order status', 'orderStatus', $status);
    }

    /**
     * Checks an adapter answer against the contract and returns it cleaned (null optional
     * fields removed, empty maps as JSON objects).
     *
     * @throws AdapterMistake
     */
    public function answer(string $what, string $schema, mixed $value): mixed
    {
        [$clean, $problems] = Schema::check($value, Schema::get($schema), $what);
        if ($problems !== []) {
            throw new AdapterMistake(
                "The adapter's {$what} does not match the contract: ".implode('; ', array_slice($problems, 0, 5)),
            );
        }

        return $clean;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array{quote: array<string, mixed>, deliveryOption: array<string, mixed>}
     */
    private function priced(array $items, string $deliveryOptionId): array
    {
        if ($this->adapter instanceof QuotesOrders) {
            $quote = $this->answer('quote', 'quote', $this->adapter->quote([
                'items' => $items,
                'deliveryOptionId' => $deliveryOptionId,
            ]));
            $option = QuoteBuilder::findOption($this->deliveryOptions($items)['options'], $deliveryOptionId)
                ?? throw new ContractError('delivery_unavailable', "Delivery option {$deliveryOptionId} is not available");

            return ['quote' => $quote, 'deliveryOption' => $option];
        }
        $priced = QuoteBuilder::build(
            $this->checkedProduct(...),
            $this->catalog(),
            $items,
            $deliveryOptionId,
            $this->deliveryOptions($items)['options'],
        );

        return ['quote' => $this->answer('quote', 'quote', $priced['quote']), 'deliveryOption' => $priced['deliveryOption']];
    }

    private function delivery(): OffersDelivery
    {
        return $this->adapter instanceof OffersDelivery
            ? $this->adapter
            : throw new ContractError('unsupported_feature', 'This store does not offer delivery_options');
    }

    /** @return array<string, mixed>|null */
    private function checkedProduct(string $id): ?array
    {
        $product = $this->adapter->getProduct($id);

        return $product === null ? null : $this->answer('product', 'product', $product);
    }

    /** @return array<string, mixed> */
    private function checkedCatalog(): array
    {
        return $this->answer('catalog', 'catalog', $this->adapter->catalog());
    }

    /**
     * Exact stock levels are often private: removed unless `stock_quantity` is on.
     *
     * @param  array<string, mixed>  $product
     * @return array<string, mixed>
     */
    private function withoutStock(array $product): array
    {
        if (! empty($this->config['stock_quantity'])) {
            return $product;
        }
        foreach ($product['variants'] as $i => $variant) {
            unset($product['variants'][$i]['stockQuantity']);
        }

        return $product;
    }
}
