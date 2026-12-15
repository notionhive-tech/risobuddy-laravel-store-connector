<?php

namespace RisoBuddy\Connector\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase as BaseTestCase;
use RisoBuddy\Connector\Signing;
use Workbench\App\RisoBuddy\ShopAdapter;
use Workbench\Database\Seeders\DatabaseSeeder;

/** The example shop (workbench) with the connector, called through Laravel's HTTP kernel. */
abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;
    use WithWorkbench;

    public const SECRET = 'test-secret-0123456789';

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'sqlite');
        $app['config']->set('database.connections.sqlite.database', ':memory:');
        $app['config']->set('cache.default', 'array');
        $app['config']->set('risobuddy.secret', self::SECRET);
        $app['config']->set('risobuddy.adapter', ShopAdapter::class);
    }

    /**
     * A contract request, signed with the test secret unless `secret` is null. `signedPath`
     * signs a different path than the one requested.
     *
     * @param  array<string, string>  $headers
     */
    protected function contract(
        string $method,
        string $path,
        mixed $body = null,
        ?string $secret = self::SECRET,
        ?string $raw = null,
        ?int $timestamp = null,
        array $headers = [],
        string $prefix = '',
        string $ip = '127.0.0.1',
        ?string $signedPath = null,
    ): TestResponse {
        $raw ??= $body === null ? '' : json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $headers += ['Content-Type' => 'application/json', 'Accept' => 'application/json'];
        if ($secret !== null) {
            $timestamp ??= time();
            $headers[Signing::TIMESTAMP_HEADER] = (string) $timestamp;
            $headers[Signing::SIGNATURE_HEADER] = Signing::sign($secret, $timestamp, $method, $signedPath ?? '/risobuddy/v1'.$path, $raw);
        }
        $server = $this->transformHeadersToServerVars($headers) + ['REMOTE_ADDR' => $ip];

        return $this->call($method, $prefix.'/risobuddy/v1'.$path, [], [], [], $server, $raw);
    }

    /** @return array<string, mixed> */
    protected function orderRequest(array $overrides = []): array
    {
        return array_replace([
            'items' => [['productId' => '101', 'variantId' => '101-BLK-M', 'quantity' => 2]],
            'deliveryOptionId' => 'inside-dhaka',
            'customer' => [
                'name' => 'Rahim Uddin',
                'phone' => '+8801712345678',
                'address' => ['line1' => 'House 12, Road 5', 'area' => 'Dhanmondi', 'city' => 'Dhaka'],
            ],
            'expectedTotal' => ['amount' => '960.00', 'currency' => 'BDT'],
            'paymentMethod' => 'cod',
        ], $overrides);
    }
}
