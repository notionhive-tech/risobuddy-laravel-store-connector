<?php

namespace RisoBuddy\Connector\Tests\Feature;

use RisoBuddy\Connector\Tests\TestCase;
use Workbench\App\Models\Order;
use Workbench\App\Models\Variant;

class OrdersTest extends TestCase
{
    private const KEY = 'order-key-0123456789';

    private function place(array $request, string $key = self::KEY)
    {
        return $this->contract('POST', '/orders', $request, headers: ['Idempotency-Key' => $key]);
    }

    public function test_delivery_options(): void
    {
        $this->contract('POST', '/orders/delivery-options', ['items' => [['productId' => '104', 'variantId' => '104', 'quantity' => 1]]])
            ->assertOk()
            ->assertJsonPath('options.0', [
                'id' => 'inside-dhaka',
                'label' => 'Inside Dhaka',
                'fee' => ['amount' => '60.00', 'currency' => 'BDT'],
                'estimatedDays' => ['min' => 1, 'max' => 2],
                'minimumOrder' => ['amount' => '200.00', 'currency' => 'BDT'],
            ])
            ->assertJsonMissingPath('options.1.minimumOrder');

        $this->contract('POST', '/orders/delivery-options', ['items' => [['productId' => '105', 'variantId' => '105-BLK-M', 'quantity' => 1]]])
            ->assertNotFound();
    }

    public function test_quote_uses_current_prices_and_attribute_labels(): void
    {
        $this->contract('POST', '/orders/quote', [
            'items' => [
                ['productId' => '101', 'variantId' => '101-BLK-M', 'quantity' => 2],
                ['productId' => '104', 'variantId' => '104', 'quantity' => 1],
            ],
            'deliveryOptionId' => 'outside-dhaka',
        ])
            ->assertOk()
            ->assertJsonPath('lines.0.name', 'Classic Cotton T-Shirt (Black, M)')
            ->assertJsonPath('lines.0.lineTotal', ['amount' => '900.00', 'currency' => 'BDT'])
            ->assertJsonPath('subtotal.amount', '1150.00')
            ->assertJsonPath('deliveryFee.amount', '120.00')
            ->assertJsonPath('total.amount', '1270.00');
    }

    public function test_quote_refusals(): void
    {
        $quote = fn (array $item, string $option = 'inside-dhaka') => $this->contract('POST', '/orders/quote', ['items' => [$item], 'deliveryOptionId' => $option]);

        $quote(['productId' => '101', 'variantId' => '101-WHT-L', 'quantity' => 1])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'out_of_stock')
            ->assertJsonPath('error.items', [['productId' => '101', 'variantId' => '101-WHT-L', 'quantity' => 1]]);
        $quote(['productId' => '101', 'variantId' => '101-BLK-L', 'quantity' => 5])->assertJsonPath('error.code', 'out_of_stock');
        $quote(['productId' => '101', 'variantId' => '101-BLK-M', 'quantity' => 11])->assertStatus(400);
        $quote(['productId' => '101', 'variantId' => '101-BLK-M', 'quantity' => 1], 'moon')->assertJsonPath('error.code', 'delivery_unavailable');
        $quote(['productId' => '101', 'variantId' => 'nope', 'quantity' => 1])->assertNotFound();
    }

    public function test_an_order_is_placed_once_per_idempotency_key(): void
    {
        $first = $this->place($this->orderRequest())
            ->assertCreated()
            ->assertExactJson(['orderNumber' => '10001', 'status' => 'pending', 'total' => ['amount' => '960.00', 'currency' => 'BDT']]);

        $this->place($this->orderRequest())->assertCreated()->assertExactJson($first->json());
        $this->assertSame(1, Order::count());
        $this->assertSame(10, Variant::find('101-BLK-M')->stock);
        $this->assertSame('House 12, Road 5, Dhanmondi, Dhaka', Order::first()->address);

        $this->place($this->orderRequest(['deliveryOptionId' => 'outside-dhaka']))
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'idempotency_conflict');

        $this->place($this->orderRequest(), 'other-key-0123456789')->assertCreated()->assertJsonPath('orderNumber', '10002');
    }

    public function test_an_order_needs_a_proper_idempotency_key(): void
    {
        $this->place($this->orderRequest(), 'short')->assertStatus(400)->assertJsonPath('error.message', 'Idempotency-Key must have 16 to 128 characters');
        $this->contract('POST', '/orders', $this->orderRequest())->assertStatus(400);
        $this->assertSame(0, Order::count());
    }

    public function test_a_changed_total_is_confirmed_again(): void
    {
        $this->place($this->orderRequest(['expectedTotal' => ['amount' => '900.00', 'currency' => 'BDT']]))
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'quote_changed')
            ->assertJsonPath('error.quote.total.amount', '960.00');
        $this->assertSame(0, Order::count());

        // After an error the same key may still place the order.
        $this->place($this->orderRequest())->assertCreated();
    }

    public function test_an_order_is_refused_when_stock_ran_out(): void
    {
        Variant::whereKey('101-BLK-M')->update(['stock' => 1]);

        $this->place($this->orderRequest())->assertStatus(409)->assertJsonPath('error.code', 'out_of_stock');
        $this->assertSame(0, Order::count());
    }

    public function test_order_requests_are_checked(): void
    {
        $this->place($this->orderRequest(['paymentMethod' => 'card']))->assertStatus(400)->assertJsonPath('error.message', 'body.paymentMethod must be one of cod');
        $this->place($this->orderRequest(['customer' => ['name' => 'R', 'phone' => '01712345678', 'address' => ['line1' => 'x', 'city' => 'Dhaka']]]))
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'bad_request');
    }

    public function test_order_status_needs_the_matching_phone(): void
    {
        $this->place($this->orderRequest())->assertCreated();

        $this->contract('POST', '/orders/status', ['orderNumber' => '10001', 'phone' => '+8801712345678'])
            ->assertOk()
            ->assertJsonPath('orderNumber', '10001')
            ->assertJsonPath('status', 'pending');
        $this->contract('POST', '/orders/status', ['orderNumber' => '10001', 'phone' => '+8801799999999'])
            ->assertNotFound()
            ->assertExactJson(['error' => ['code' => 'not_found', 'message' => 'No matching order']]);
        $this->contract('POST', '/orders/status', ['orderNumber' => '99999', 'phone' => '+8801712345678'])
            ->assertExactJson(['error' => ['code' => 'not_found', 'message' => 'No matching order']]);
    }
}
