<?php

namespace RisoBuddy\Connector\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RisoBuddy\Connector\ContractError;
use RisoBuddy\Connector\QuoteBuilder;

class QuoteBuilderTest extends TestCase
{
    private const CATALOG = [
        'currency' => 'BDT',
        'attributes' => [['code' => 'color', 'label' => 'Colour', 'values' => [['code' => 'black', 'label' => 'Black']]]],
    ];

    private const OPTIONS = [
        ['id' => 'inside', 'label' => 'Inside Dhaka', 'fee' => ['amount' => '60.00', 'currency' => 'BDT'], 'minimumOrder' => ['amount' => '500.00', 'currency' => 'BDT']],
    ];

    private function build(array $items, string $option = 'inside'): array
    {
        $product = fn (string $id) => $id === '1' ? [
            'id' => '1',
            'name' => 'Shirt',
            'variants' => [
                ['id' => '1-B', 'attributes' => ['color' => 'black'], 'price' => ['amount' => '450.00', 'currency' => 'BDT'], 'inStock' => true, 'stockQuantity' => 3, 'minQuantity' => 1, 'maxQuantity' => 5],
                ['id' => '1-R', 'attributes' => ['color' => 'red'], 'price' => ['amount' => '520.00', 'currency' => 'BDT'], 'inStock' => false, 'minQuantity' => 1, 'maxQuantity' => 5],
            ],
        ] : null;

        return QuoteBuilder::build($product, self::CATALOG, $items, $option, self::OPTIONS);
    }

    private function error(callable $build): ContractError
    {
        try {
            $build();
        } catch (ContractError $error) {
            return $error;
        }
        $this->fail('No contract error');
    }

    public function test_prices_lines_with_attribute_labels(): void
    {
        $quote = $this->build([['productId' => '1', 'variantId' => '1-B', 'quantity' => 2]])['quote'];

        $this->assertSame('Shirt (Black)', $quote['lines'][0]['name']);
        $this->assertSame('900.00', $quote['subtotal']['amount']);
        $this->assertSame('960.00', $quote['total']['amount']);
    }

    public function test_refuses_what_cannot_be_ordered(): void
    {
        $this->assertSame('out_of_stock', $this->error(fn () => $this->build([['productId' => '1', 'variantId' => '1-R', 'quantity' => 1]]))->errorCode);
        $this->assertSame('out_of_stock', $this->error(fn () => $this->build([['productId' => '1', 'variantId' => '1-B', 'quantity' => 4]]))->errorCode, 'more than the stock');
        $this->assertSame('bad_request', $this->error(fn () => $this->build([['productId' => '1', 'variantId' => '1-B', 'quantity' => 6]]))->errorCode, 'over maxQuantity');
        $this->assertSame('not_found', $this->error(fn () => $this->build([['productId' => '2', 'variantId' => '2', 'quantity' => 1]]))->errorCode);
        $this->assertSame('not_found', $this->error(fn () => $this->build([['productId' => '1', 'variantId' => '1-X', 'quantity' => 1]]))->errorCode);
        $this->assertSame('below_minimum_order', $this->error(fn () => $this->build([['productId' => '1', 'variantId' => '1-B', 'quantity' => 1]]))->errorCode);
        $this->assertSame('delivery_unavailable', $this->error(fn () => $this->build([['productId' => '1', 'variantId' => '1-B', 'quantity' => 2]], 'moon'))->errorCode);

        $error = $this->error(fn () => $this->build([['productId' => '1', 'variantId' => '1-R', 'quantity' => 1]]));
        $this->assertSame([['productId' => '1', 'variantId' => '1-R', 'quantity' => 1]], $error->items);
    }
}
