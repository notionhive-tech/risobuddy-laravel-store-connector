<?php

namespace RisoBuddy\Connector\Tests\Feature;

use RisoBuddy\Connector\Adapter\StoreAdapter;
use RisoBuddy\Connector\Tests\Fixtures\CatalogOnlyAdapter;
use RisoBuddy\Connector\Tests\TestCase;

class ProductsTest extends TestCase
{
    private function ids(array $json): array
    {
        return array_column($json['products'], 'id');
    }

    public function test_catalog(): void
    {
        $this->contract('GET', '/catalog')
            ->assertOk()
            ->assertJsonPath('currency', 'BDT')
            ->assertJsonPath('productUrlPatterns', ['/product/*'])
            ->assertJsonFragment(['code' => 'polo', 'label' => 'Polo Shirts', 'parentCode' => 'clothing'])
            ->assertJsonFragment(['code' => 'navy', 'label' => 'Navy']);
    }

    public function test_search_filters_match_the_same_variant(): void
    {
        // The t-shirt has a black L and a red XL, but no black XL.
        $all = $this->contract('POST', '/products/search', ['query' => '', 'filters' => ['attributes' => ['color' => 'black', 'size' => 'XL']]])->assertOk();
        $this->assertSame(['102', '103'], $this->ids($all->json()));

        $inStock = $this->contract('POST', '/products/search', ['query' => '', 'filters' => ['attributes' => ['color' => 'black', 'size' => 'XL'], 'inStockOnly' => true]]);
        $this->assertSame(['102'], $this->ids($inStock->json()));

        $cheap = $this->contract('POST', '/products/search', ['query' => '', 'filters' => ['attributes' => ['color' => 'black'], 'price' => ['max' => '500', 'currency' => 'BDT']]]);
        $this->assertSame(['101'], $this->ids($cheap->json()));
    }

    public function test_search_by_words_and_category_with_subcategories(): void
    {
        $shirts = $this->contract('POST', '/products/search', ['query' => 'cotton shirt']);
        $this->assertSame(['101', '102'], $this->ids($shirts->json()));

        $clothing = $this->contract('POST', '/products/search', ['query' => '', 'filters' => ['category' => 'clothing']]);
        $this->assertSame(['101', '102', '103'], $this->ids($clothing->json()));

        $this->contract('POST', '/products/search', ['query' => 'draft'])->assertExactJson(['products' => [], 'nextPage' => null]);
    }

    public function test_search_pages(): void
    {
        $first = $this->contract('POST', '/products/search', ['query' => '', 'limit' => 2])->assertJsonPath('nextPage', '2');
        $this->assertCount(2, $first->json('products'));

        $second = $this->contract('POST', '/products/search', ['query' => '', 'limit' => 2, 'page' => '2'])->assertJsonPath('nextPage', null);
        $this->assertSame(['103', '104'], $this->ids($second->json()));
    }

    public function test_search_refuses_another_currency(): void
    {
        $this->contract('POST', '/products/search', ['query' => '', 'filters' => ['price' => ['max' => '10', 'currency' => 'USD']]])
            ->assertStatus(400)
            ->assertJsonPath('error.message', 'Prices are in BDT');
    }

    public function test_product_hides_stock_levels_and_drafts(): void
    {
        $product = $this->contract('GET', '/products/101')->assertOk()->assertJsonPath('price', ['amount' => '450.00', 'regular' => '520.00', 'currency' => 'BDT']);
        $this->assertArrayNotHasKey('stockQuantity', $product->json('variants.0'));

        $this->contract('GET', '/products/104')->assertOk()->assertJsonPath('variants.0.attributes', [])
            ->assertSee('"attributes":{}', false);
        $this->contract('GET', '/products/105')->assertNotFound()->assertJsonPath('error.code', 'not_found');
        $this->contract('GET', '/products/'.rawurlencode('no such'))->assertNotFound()->assertJsonPath('error.code', 'not_found');
    }

    public function test_stock_quantity_when_the_merchant_turns_it_on(): void
    {
        config(['risobuddy.stock_quantity' => true]);

        $this->contract('GET', '/products/101')->assertJsonPath('variants.1.stockQuantity', 12);
        $this->assertContains('stock_quantity', $this->contract('GET', '/health')->json('features'));
    }

    public function test_similar_products_leave_out_the_product_itself(): void
    {
        $similar = $this->contract('GET', '/products/101/similar?limit=2', secret: null)->assertOk();
        $this->assertSame(['102', '103'], $this->ids($similar->json()));

        $this->contract('GET', '/products/101/similar?limit=50')->assertStatus(400);
        $this->contract('GET', '/products/999/similar')->assertNotFound();
    }

    public function test_features_the_adapter_lacks_are_refused(): void
    {
        $this->app->instance(StoreAdapter::class, new CatalogOnlyAdapter);

        $this->contract('GET', '/health')->assertJsonPath('features', ['search']);
        $this->contract('GET', '/products/1/similar')->assertNotFound()->assertJsonPath('error.code', 'unsupported_feature');
        $this->contract('POST', '/orders/quote', ['items' => [['productId' => '1', 'variantId' => '1', 'quantity' => 1]], 'deliveryOptionId' => 'x'])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'unsupported_feature');
    }

    public function test_adapter_mistakes_are_named_and_other_errors_stay_in_the_log(): void
    {
        $this->app->instance(StoreAdapter::class, new CatalogOnlyAdapter);

        $mistake = $this->contract('GET', '/products/1')->assertStatus(500)->assertJsonPath('error.code', 'internal_error');
        $this->assertStringContainsString('product.price.amount must be a string', $mistake->json('error.message'));
        $this->assertStringContainsString('product.variants must have at least 1 items', $mistake->json('error.message'));

        $this->contract('GET', '/products/boom')
            ->assertStatus(500)
            ->assertExactJson(['error' => ['code' => 'internal_error', 'message' => 'The store failed to answer']]);
    }
}
