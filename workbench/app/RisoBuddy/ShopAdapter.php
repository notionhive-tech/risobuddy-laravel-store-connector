<?php

namespace Workbench\App\RisoBuddy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use RisoBuddy\Connector\Adapter\FindsSimilarProducts;
use RisoBuddy\Connector\Adapter\OffersDelivery;
use RisoBuddy\Connector\Adapter\PlacesOrders;
use RisoBuddy\Connector\Adapter\StoreAdapter;
use RisoBuddy\Connector\Adapter\TracksOrders;
use RisoBuddy\Connector\ContractError;
use RisoBuddy\Connector\Decimal;
use RisoBuddy\Connector\Helpers;
use Workbench\App\Models\Category;
use Workbench\App\Models\Order;
use Workbench\App\Models\Product;
use Workbench\App\Models\Variant;

/**
 * The example shop's adapter: it turns the shop's own Eloquent models into the contract's
 * format. This is the part a store developer writes; everything else comes from the connector.
 */
class ShopAdapter implements FindsSimilarProducts, OffersDelivery, PlacesOrders, StoreAdapter, TracksOrders
{
    private const CURRENCY = 'BDT';

    /** Attribute codes and the variant columns that hold them, with their labels. */
    private const ATTRIBUTES = [
        'color' => ['label' => 'Colour', 'values' => ['black' => 'Black', 'white' => 'White', 'red' => 'Red', 'navy' => 'Navy']],
        'size' => ['label' => 'Size', 'values' => ['M' => 'M', 'L' => 'L', 'XL' => 'XL']],
    ];

    private const DELIVERY_AREAS = [
        ['id' => 'inside-dhaka', 'label' => 'Inside Dhaka', 'fee' => 6000, 'days' => [1, 2], 'minimum' => 20000],
        ['id' => 'outside-dhaka', 'label' => 'Outside Dhaka', 'fee' => 12000, 'days' => [3, 5], 'minimum' => null],
    ];

    public function catalog(): array
    {
        return [
            'currency' => self::CURRENCY,
            'categories' => $this->categories(),
            'attributes' => array_map(
                fn (string $code, array $attribute) => [
                    'code' => $code,
                    'label' => $attribute['label'],
                    'values' => array_map(
                        fn ($value, $label) => ['code' => (string) $value, 'label' => $label],
                        array_keys($attribute['values']),
                        $attribute['values'],
                    ),
                ],
                array_keys(self::ATTRIBUTES),
                self::ATTRIBUTES,
            ),
            'productUrlPatterns' => ['/product/*'],
        ];
    }

    public function searchProducts(array $request): array
    {
        $filters = $request['filters'] ?? [];
        $words = preg_split('/\s+/u', mb_strtolower(trim($request['query'])), -1, PREG_SPLIT_NO_EMPTY);

        $query = Product::query()->published()->with('variants')->orderBy('id');
        if (isset($filters['category'])) {
            $query->whereIn('category_code', Helpers::categoryAndChildren($this->categories(), $filters['category']));
        }
        // Attribute, price and stock filters in ONE whereHas, so they match the same variant.
        if (! empty($filters['attributes']) || isset($filters['price']) || ! empty($filters['inStockOnly'])) {
            $query->whereHas('variants', fn (Builder $variant) => $this->variantFilters($variant, $filters));
        }
        if ($words !== []) {
            $query->where(function (Builder $match) use ($words) {
                foreach ($words as $word) {
                    $like = '%'.addcslashes($word, '%_\\').'%';
                    $match->orWhere('name', 'like', $like)
                        ->orWhere('description_html', 'like', $like)
                        ->orWhere('category_code', 'like', $like);
                }
            });
        }

        $found = $query->get()
            ->map(fn (Product $product) => $this->toProduct($product))
            ->map(fn (array $product) => ['product' => $product, 'score' => $this->score($product, $words)])
            ->filter(fn (array $match) => $words === [] || $match['score'] > 0)
            ->sort(fn (array $a, array $b) => $b['score'] <=> $a['score'])
            ->pluck('product')
            ->values()
            ->all();
        $page = Helpers::pageOf($found, $request);

        return ['products' => $page['items'], 'nextPage' => $page['nextPage']];
    }

    public function getProduct(string $id): ?array
    {
        $product = ctype_digit($id) ? Product::query()->published()->with('variants')->find($id) : null;

        return $product ? $this->toProduct($product) : null;
    }

    public function similarProducts(string $id, int $limit): ?array
    {
        $product = ctype_digit($id) ? Product::query()->published()->find($id) : null;
        if (! $product) {
            return null;
        }
        // The same category, or one with the same parent (a polo for a t-shirt).
        $parent = Category::find($product->category_code)?->parent_code;
        $categories = $parent
            ? Category::where('parent_code', $parent)->pluck('code')->all()
            : [$product->category_code];

        return Product::query()->published()->with('variants')
            ->whereKeyNot($product->id)
            ->whereIn('category_code', $categories)
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->map(fn (Product $similar) => $this->toProduct($similar))
            ->all();
    }

    public function deliveryOptions(array $items): array
    {
        $this->assertProductsExist($items);

        return array_map(fn (array $area) => array_filter([
            'id' => $area['id'],
            'label' => $area['label'],
            'fee' => $this->money($area['fee']),
            'estimatedDays' => ['min' => $area['days'][0], 'max' => $area['days'][1]],
            'minimumOrder' => $area['minimum'] === null ? null : $this->money($area['minimum']),
        ], fn ($value) => $value !== null), self::DELIVERY_AREAS);
    }

    /** The connector has already re-quoted the order and found the total unchanged. */
    public function placeOrder(array $order): array
    {
        $existing = Order::where('idempotency_key', $order['idempotencyKey'])->first();
        if ($existing) {
            return ['orderNumber' => $existing->number, 'status' => $existing->status];
        }
        $address = $order['customer']['address'];

        try {
            return DB::transaction(function () use ($order, $address) {
                // Stock is taken in the same transaction as the order, so two customers cannot
                // both buy the last one.
                foreach ($order['quote']['lines'] as $line) {
                    $taken = Variant::whereKey($line['variantId'])
                        ->where('stock', '>=', $line['quantity'])
                        ->decrement('stock', $line['quantity']);
                    if ($taken === 0) {
                        throw new ContractError('out_of_stock', "{$line['variantId']} sold out", items: [[
                            'productId' => $line['productId'],
                            'variantId' => $line['variantId'],
                            'quantity' => $line['quantity'],
                        ]]);
                    }
                }
                $placed = Order::create([
                    'status' => 'pending',
                    'phone' => $order['customer']['phone'],
                    'customer_name' => $order['customer']['name'],
                    'address' => implode(', ', array_filter([$address['line1'], $address['line2'] ?? null, $address['area'] ?? null, $address['city']])),
                    'delivery_area' => $order['deliveryOption']['id'],
                    'total_cents' => intdiv(Decimal::toUnits($order['quote']['total']['amount']), 100),
                    'payment_method' => $order['paymentMethod'],
                    'idempotency_key' => $order['idempotencyKey'],
                ]);
                $placed->update(['number' => (string) (10_000 + $placed->id)]);
                foreach ($order['quote']['lines'] as $line) {
                    $placed->lines()->create([
                        'variant_id' => $line['variantId'],
                        'name' => $line['name'],
                        'quantity' => $line['quantity'],
                        'unit_price_cents' => intdiv(Decimal::toUnits($line['unitPrice']['amount']), 100),
                    ]);
                }

                return ['orderNumber' => $placed->number];
            });
        } catch (UniqueConstraintViolationException) {
            // The same key from another server at the same moment: that order stands.
            $existing = Order::where('idempotency_key', $order['idempotencyKey'])->firstOrFail();

            return ['orderNumber' => $existing->number, 'status' => $existing->status];
        }
    }

    public function orderStatus(string $orderNumber, string $phone): ?array
    {
        $order = Order::where('number', $orderNumber)->first();
        if (! $order || ! Helpers::samePhone($order->phone, $phone)) {
            return null;
        }

        return [
            'orderNumber' => $order->number,
            'status' => $order->status,
            'updatedAt' => $order->updated_at->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function toProduct(Product $product): array
    {
        $variants = $product->variants->map(fn (Variant $variant) => [
            'id' => $variant->id,
            'sku' => $variant->sku,
            'attributes' => array_filter(['color' => $variant->color, 'size' => $variant->size]),
            'price' => [
                'amount' => $this->money($variant->currentPriceCents())['amount'],
                'regular' => $variant->sale_price_cents === null ? null : $this->money($variant->price_cents)['amount'],
                'currency' => self::CURRENCY,
            ],
            'inStock' => $variant->stock > 0,
            'stockQuantity' => $variant->stock,
            'minQuantity' => 1,
            'maxQuantity' => 10,
        ])->all();

        return [
            'id' => (string) $product->id,
            'name' => $product->name,
            'description' => Helpers::plainText($product->description_html),
            'url' => url("/product/{$product->slug}"),
            'images' => [url("/images/{$product->id}.svg")],
            'category' => $product->category_code,
            'attributes' => $product->material ? ['material' => $product->material] : null,
            ...Helpers::summarizeVariants($variants),
            'variants' => $variants,
        ];
    }

    /** @param array<string, mixed> $filters */
    private function variantFilters(Builder $variant, array $filters): void
    {
        foreach ($filters['attributes'] ?? [] as $code => $value) {
            if (! isset(self::ATTRIBUTES[$code])) {
                // An attribute the shop does not have: nothing matches.
                $variant->whereRaw('1 = 0');

                continue;
            }
            $variant->whereRaw("lower({$code}) = ?", [mb_strtolower($value)]);
        }
        if (isset($filters['price'])) {
            $current = DB::raw('coalesce(sale_price_cents, price_cents)');
            if (isset($filters['price']['min'])) {
                $variant->where($current, '>=', intdiv(Decimal::toUnits($filters['price']['min']) + 99, 100));
            }
            if (isset($filters['price']['max'])) {
                $variant->where($current, '<=', intdiv(Decimal::toUnits($filters['price']['max']), 100));
            }
        }
        if (! empty($filters['inStockOnly'])) {
            $variant->where('stock', '>', 0);
        }
    }

    /** @param list<array{productId: string}> $items */
    private function assertProductsExist(array $items): void
    {
        $ids = array_unique(array_column($items, 'productId'));
        $known = Product::query()->published()->whereIn('id', array_filter($ids, 'ctype_digit'))->count();
        if ($known !== count($ids)) {
            throw new ContractError('not_found', 'Unknown product in the order');
        }
    }

    /** @return list<array{code: string, label: string, parentCode?: string}> */
    private function categories(): array
    {
        return Category::orderBy('code')->get()
            ->map(fn (Category $category) => array_filter([
                'code' => $category->code,
                'label' => $category->label,
                'parentCode' => $category->parent_code,
            ]))
            ->all();
    }

    /** @return array{amount: string, currency: string} */
    private function money(int $cents): array
    {
        return ['amount' => sprintf('%d.%02d', intdiv($cents, 100), $cents % 100), 'currency' => self::CURRENCY];
    }

    /**
     * @param  array<string, mixed>  $product
     * @param  list<string>  $words
     */
    private function score(array $product, array $words): int
    {
        $name = mb_strtolower($product['name']);
        $text = mb_strtolower($product['description'].' '.$product['category']);
        $score = 0;
        foreach ($words as $word) {
            $score += str_contains($name, $word) ? 2 : (str_contains($text, $word) ? 1 : 0);
        }

        return $score;
    }
}
