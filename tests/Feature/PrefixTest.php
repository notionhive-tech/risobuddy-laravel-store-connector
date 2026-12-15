<?php

namespace RisoBuddy\Connector\Tests\Feature;

use RisoBuddy\Connector\Tests\TestCase;

class PrefixTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('risobuddy.path', '/api/');
    }

    public function test_routes_move_under_the_prefix_and_sign_from_risobuddy(): void
    {
        $this->contract('POST', '/orders/delivery-options', ['items' => [['productId' => '104', 'variantId' => '104', 'quantity' => 1]]], prefix: '/api')
            ->assertOk()
            ->assertJsonPath('options.0.id', 'inside-dhaka');
        $this->contract('GET', '/health')->assertNotFound();
    }
}
