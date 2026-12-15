<?php

namespace RisoBuddy\Connector;

use Closure;
use UnexpectedValueException;

/**
 * The connector's own quote, built from the adapter's products and delivery options, with the
 * store's current prices and stock. Creates and reserves nothing.
 */
final class QuoteBuilder
{
    /**
     * @param  Closure(string): (array<string, mixed>|null)  $getProduct  The adapter's product, checked against the contract.
     * @param  array<string, mixed>  $catalog
     * @param  list<array{productId: string, variantId: string, quantity: int}>  $items
     * @param  list<array<string, mixed>>  $deliveryOptions  The adapter's options for these items, checked.
     * @return array{quote: array<string, mixed>, deliveryOption: array<string, mixed>}
     */
    public static function build(Closure $getProduct, array $catalog, array $items, string $deliveryOptionId, array $deliveryOptions): array
    {
        $products = [];
        $unavailable = [];
        $lines = [];

        foreach ($items as $item) {
            $product = $products[$item['productId']] ??= $getProduct($item['productId']);
            if ($product === null) {
                throw new ContractError('not_found', "No product {$item['productId']}");
            }
            $variant = null;
            foreach ($product['variants'] as $candidate) {
                if ((string) $candidate['id'] === $item['variantId']) {
                    $variant = $candidate;
                    break;
                }
            }
            if ($variant === null) {
                throw new ContractError('not_found', "Product {$item['productId']} has no variant {$item['variantId']}");
            }
            if ($item['quantity'] < $variant['minQuantity'] || $item['quantity'] > $variant['maxQuantity']) {
                throw new ContractError(
                    'bad_request',
                    "Quantity of {$item['variantId']} must be between {$variant['minQuantity']} and {$variant['maxQuantity']}",
                );
            }
            $stockShort = isset($variant['stockQuantity']) && $item['quantity'] > $variant['stockQuantity'];
            if (! $variant['inStock'] || $stockShort) {
                $unavailable[] = $item;

                continue;
            }
            if ($variant['price']['currency'] !== $catalog['currency']) {
                throw new UnexpectedValueException(
                    "Variant {$variant['id']} is priced in {$variant['price']['currency']}, the catalogue in {$catalog['currency']}",
                );
            }
            $unitPrice = ['amount' => $variant['price']['amount'], 'currency' => $variant['price']['currency']];
            $lines[] = [
                'productId' => (string) $product['id'],
                'variantId' => (string) $variant['id'],
                'name' => self::lineName($product['name'], (array) ($variant['attributes'] ?? []), $catalog),
                'quantity' => $item['quantity'],
                'unitPrice' => $unitPrice,
                'lineTotal' => Decimal::multiplyMoney($unitPrice, $item['quantity']),
            ];
        }
        if ($unavailable !== []) {
            throw new ContractError('out_of_stock', 'Some items are not available', items: $unavailable);
        }

        $deliveryOption = self::findOption($deliveryOptions, $deliveryOptionId);
        if ($deliveryOption === null) {
            throw new ContractError(
                'delivery_unavailable',
                "Delivery option {$deliveryOptionId} is not available for these items",
            );
        }

        $subtotal = Decimal::addMoney($catalog['currency'], ...array_column($lines, 'lineTotal'));
        $minimum = $deliveryOption['minimumOrder'] ?? null;
        if ($minimum !== null && Decimal::compare($subtotal['amount'], $minimum['amount']) < 0) {
            throw new ContractError(
                'below_minimum_order',
                "The minimum order for {$deliveryOption['label']} is {$minimum['amount']}",
            );
        }
        $deliveryFee = ['amount' => $deliveryOption['fee']['amount'], 'currency' => $deliveryOption['fee']['currency']];

        return [
            'quote' => [
                'lines' => $lines,
                'subtotal' => $subtotal,
                'deliveryFee' => $deliveryFee,
                'total' => Decimal::addMoney($catalog['currency'], $subtotal, $deliveryFee),
            ],
            'deliveryOption' => $deliveryOption,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $options
     * @return array<string, mixed>|null
     */
    public static function findOption(array $options, string $id): ?array
    {
        foreach ($options as $option) {
            if ((string) $option['id'] === $id) {
                return $option;
            }
        }

        return null;
    }

    /**
     * "Classic Cotton T-Shirt (Black, XL)", using the catalogue's labels.
     *
     * @param  array<string, string>  $attributes
     * @param  array<string, mixed>  $catalog
     */
    private static function lineName(string $name, array $attributes, array $catalog): string
    {
        $labels = [];
        foreach ($attributes as $code => $value) {
            $label = $value;
            foreach ($catalog['attributes'] as $attribute) {
                if ($attribute['code'] !== $code) {
                    continue;
                }
                foreach ($attribute['values'] as $known) {
                    if ($known['code'] === $value) {
                        $label = $known['label'];
                    }
                }
            }
            $labels[] = $label;
        }

        return $labels === [] ? $name : $name.' ('.implode(', ', $labels).')';
    }
}
