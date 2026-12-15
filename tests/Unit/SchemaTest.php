<?php

namespace RisoBuddy\Connector\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RisoBuddy\Connector\Schema;
use stdClass;

class SchemaTest extends TestCase
{
    private function product(array $variant = []): array
    {
        return [
            'id' => '1',
            'name' => 'Mug',
            'description' => 'A mug',
            'url' => 'https://shop.example/product/mug',
            'images' => [],
            'category' => null,
            'attributes' => null,
            'price' => ['amount' => '250.00', 'regular' => null, 'currency' => 'BDT'],
            'inStock' => true,
            'variants' => [$variant + [
                'id' => '1',
                'attributes' => [],
                'price' => ['amount' => '250.00', 'currency' => 'BDT'],
                'inStock' => true,
                'minQuantity' => 1,
                'maxQuantity' => 5,
            ]],
        ];
    }

    public function test_answers_drop_null_optional_fields_and_keep_empty_maps_as_objects(): void
    {
        [$clean, $problems] = Schema::check($this->product(), Schema::get('product'));

        $this->assertSame([], $problems);
        $this->assertArrayNotHasKey('attributes', $clean);
        $this->assertArrayNotHasKey('regular', $clean['price']);
        $this->assertNull($clean['category']);
        $this->assertInstanceOf(stdClass::class, $clean['variants'][0]['attributes']);
        $this->assertStringContainsString('"attributes":{}', json_encode($clean));
    }

    public function test_answers_name_the_fields_that_break_the_contract(): void
    {
        $product = $this->product(['price' => ['amount' => 250.0, 'currency' => 'BDT'], 'colour' => 'red']);
        unset($product['name']);

        [, $problems] = Schema::check($product, Schema::get('product'), 'product');

        $this->assertContains('product.name is missing', $problems);
        $this->assertContains('product.variants[0].price.amount must be a string', $problems);
        $this->assertContains('product.variants[0].colour is not part of the contract', $problems);
    }

    public function test_requests_tell_objects_from_lists(): void
    {
        $check = fn (string $json) => Schema::check(json_decode($json), Schema::get('searchRequest'), 'body', strict: true)[1];

        $this->assertSame([], $check('{"query":"shirt","filters":{"attributes":{"color":"black"}},"limit":5}'));
        $this->assertSame(['body.filters must be an object'], $check('{"query":"shirt","filters":[]}'));
        $this->assertSame(['body.page must be a string'], $check('{"query":"shirt","page":null}'));
        $this->assertSame(['body.limit must be at most 20'], $check('{"query":"shirt","limit":21}'));
        $this->assertSame([], $check('{"query":"shirt","limit":2.0}'));
    }

    public function test_requests_come_back_as_arrays_for_the_adapter(): void
    {
        [$clean] = Schema::check(json_decode('{"query":"","filters":{"attributes":{}}}'), Schema::get('searchRequest'), 'body', strict: true);

        $this->assertSame(['query' => '', 'filters' => ['attributes' => []]], $clean);
    }
}
