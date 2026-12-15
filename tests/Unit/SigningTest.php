<?php

namespace RisoBuddy\Connector\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RisoBuddy\Connector\Signing;

class SigningTest extends TestCase
{
    /** @return iterable<string, array{array<string, mixed>}> */
    public static function vectors(): iterable
    {
        $file = json_decode(file_get_contents(__DIR__.'/../Fixtures/signing-vectors.json'), true, flags: JSON_THROW_ON_ERROR);
        foreach ($file['vectors'] as $vector) {
            yield $vector['name'] => [$vector];
        }
    }

    /** The values computed independently with Python, shared by every connector. */
    #[DataProvider('vectors')]
    public function test_matches_the_shared_signing_values(array $vector): void
    {
        $this->assertSame(
            $vector['signedString'],
            Signing::signedString($vector['timestamp'], $vector['method'], $vector['path'], $vector['body']),
        );
        $this->assertSame(
            $vector['signature'],
            Signing::sign($vector['secret'], $vector['timestamp'], $vector['method'], $vector['path'], $vector['body']),
        );
        $this->assertTrue(Signing::verify(
            $vector['secret'],
            $vector['signature'],
            (string) $vector['timestamp'],
            $vector['method'],
            $vector['path'],
            $vector['body'],
            now: $vector['timestamp'],
        ));
    }

    public function test_refuses_a_wrong_or_empty_secret(): void
    {
        $signature = Signing::sign('secret', 1_700_000_000, 'GET', '/risobuddy/v1/health');

        $this->assertTrue(Signing::verify('secret', $signature, '1700000000', 'GET', '/risobuddy/v1/health', '', now: 1_700_000_000));
        $this->assertFalse(Signing::verify('other', $signature, '1700000000', 'GET', '/risobuddy/v1/health', '', now: 1_700_000_000));
        $this->assertFalse(Signing::verify('', $signature, '1700000000', 'GET', '/risobuddy/v1/health', '', now: 1_700_000_000));
    }

    public function test_refuses_old_timestamps_and_changed_requests(): void
    {
        $signature = Signing::sign('secret', 1_700_000_000, 'POST', '/risobuddy/v1/orders', '{"a":1}');
        $verify = fn (string $timestamp, string $body, int $now) => Signing::verify('secret', $signature, $timestamp, 'POST', '/risobuddy/v1/orders', $body, $now);

        $this->assertTrue($verify('1700000000', '{"a":1}', 1_700_000_300));
        $this->assertFalse($verify('1700000000', '{"a":1}', 1_700_000_301), 'more than five minutes late');
        $this->assertFalse($verify('1700000000', '{"a":2}', 1_700_000_000), 'body changed');
        $this->assertFalse($verify('1700000000 ', '{"a":1}', 1_700_000_000), 'timestamp not a number');
        $this->assertFalse($verify("1700000000\n", '{"a":1}', 1_700_000_000), 'timestamp with a newline');
        $this->assertFalse(Signing::verify('secret', null, '1700000000', 'POST', '/risobuddy/v1/orders', '{"a":1}', 1_700_000_000));
    }
}
