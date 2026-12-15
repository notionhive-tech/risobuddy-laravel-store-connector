<?php

namespace RisoBuddy\Connector\Tests\Feature;

use RisoBuddy\Connector\Signing;
use RisoBuddy\Connector\Tests\TestCase;

class AccessTest extends TestCase
{
    public function test_health_reports_the_contract_and_the_adapter_features(): void
    {
        $this->contract('GET', '/health', secret: null)
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json; charset=utf-8')
            ->assertExactJson([
                'contractVersion' => '1.0.0',
                'connector' => ['name' => 'risobuddy/laravel-connector', 'version' => '0.1.0'],
                'platform' => ['name' => 'laravel', 'version' => app()->version()],
                'features' => ['search', 'similar', 'delivery_options', 'cod_orders', 'order_status'],
                'publicProducts' => true,
            ]);
    }

    public function test_product_routes_are_public_and_order_routes_are_not(): void
    {
        $this->contract('GET', '/catalog', secret: null)->assertOk();
        $this->contract('POST', '/products/search', ['query' => 'shirt'], secret: null)->assertOk();

        $this->contract('POST', '/orders/delivery-options', ['items' => [['productId' => '104', 'variantId' => '104', 'quantity' => 1]]], secret: null)
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'unauthorized');
        $this->contract('POST', '/orders', $this->orderRequest(), secret: null, headers: ['Idempotency-Key' => str_repeat('k', 20)])
            ->assertUnauthorized();
    }

    public function test_a_wrong_signature_is_refused_even_on_public_routes(): void
    {
        $this->contract('GET', '/catalog', secret: 'not-the-secret')->assertUnauthorized()->assertJsonPath('error.code', 'unauthorized');
        $this->contract('GET', '/catalog', timestamp: time() - 301)->assertUnauthorized();
        $this->contract('POST', '/products/search', ['query' => 'shirt'], signedPath: '/risobuddy/v1/products/search?x=1')->assertUnauthorized();
    }

    public function test_a_changed_body_is_refused(): void
    {
        $timestamp = time();
        $headers = [
            Signing::TIMESTAMP_HEADER => (string) $timestamp,
            Signing::SIGNATURE_HEADER => Signing::sign(self::SECRET, $timestamp, 'POST', '/risobuddy/v1/products/search', '{"query":"shirt"}'),
        ];

        $this->contract('POST', '/products/search', raw: '{"query":"hoodie"}', secret: null, headers: $headers)->assertUnauthorized();
        $this->contract('POST', '/products/search', raw: '{"query":"shirt"}', secret: null, headers: $headers)->assertOk();
    }

    public function test_the_previous_secret_works_during_a_rotation(): void
    {
        config(['risobuddy.secret' => 'new-secret-0123456789', 'risobuddy.previous_secret' => self::SECRET]);

        $this->contract('POST', '/orders/delivery-options', ['items' => [['productId' => '104', 'variantId' => '104', 'quantity' => 1]]])->assertOk();
        $this->contract('GET', '/catalog', secret: 'new-secret-0123456789')->assertOk();
    }

    public function test_require_signature_closes_the_product_routes(): void
    {
        config(['risobuddy.require_signature' => true]);

        $this->contract('GET', '/catalog', secret: null)->assertUnauthorized();
        $this->contract('GET', '/catalog')->assertOk();
        $this->contract('GET', '/health')->assertJsonPath('publicProducts', false);
    }

    public function test_unknown_routes_get_the_contract_not_found(): void
    {
        $this->contract('GET', '/nothing-here', secret: null)->assertNotFound()->assertExactJson(['error' => ['code' => 'not_found', 'message' => 'No such route']]);
        $this->contract('GET', '/products/search', secret: null)->assertNotFound()->assertJsonPath('error.code', 'not_found');
        $this->contract('DELETE', '/orders', secret: null)->assertNotFound()->assertJsonPath('error.code', 'not_found');
    }

    public function test_clients_are_rate_limited(): void
    {
        config(['risobuddy.rate_limit' => ['signed' => 3, 'unsigned' => 2]]);

        $this->contract('GET', '/catalog', secret: null)->assertOk();
        $this->contract('GET', '/catalog', secret: null)->assertOk();
        $this->contract('GET', '/catalog', secret: null)
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'rate_limited')
            ->assertHeader('Retry-After');
        // RisoBuddy's signed requests count apart, with their own higher limit.
        $this->contract('GET', '/catalog')->assertOk();
        // Another client is not affected.
        $this->contract('GET', '/catalog', secret: null, ip: '10.0.0.2')->assertOk();

        config(['risobuddy.rate_limit' => false]);
        $this->contract('GET', '/catalog', secret: null)->assertOk();
    }

    public function test_without_a_secret_nothing_is_served(): void
    {
        config(['risobuddy.secret' => null]);

        $this->contract('GET', '/health', secret: null)->assertStatus(500)->assertJsonPath('error.code', 'internal_error');
    }

    public function test_request_bodies_are_checked_against_the_contract(): void
    {
        $this->contract('POST', '/products/search', raw: '{not json')->assertStatus(400)->assertJsonPath('error.message', 'The request body is not JSON');
        $this->contract('POST', '/products/search', raw: '[]')->assertStatus(400)->assertJsonPath('error.message', 'The request body must be an object');
        $this->contract('POST', '/products/search', ['query' => 'shirt', 'sort' => 'price'])
            ->assertStatus(400)
            ->assertJsonPath('error.message', 'body.sort is not part of the contract');
        $this->contract('POST', '/products/search', raw: json_encode(['query' => str_repeat('a', 70_000)]))
            ->assertStatus(400)
            ->assertJsonPath('error.message', 'The request body is too large');
    }
}
