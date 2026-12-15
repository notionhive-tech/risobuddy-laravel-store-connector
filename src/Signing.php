<?php

namespace RisoBuddy\Connector;

/**
 * Request signing of the store contract ("Signing" in the contract). RisoBuddy signs every
 * request; the connector checks the signature before it reads the body.
 */
final class Signing
{
    public const TIMESTAMP_HEADER = 'X-RisoBuddy-Timestamp';

    public const SIGNATURE_HEADER = 'X-RisoBuddy-Signature';

    public const MAX_CLOCK_SKEW_SECONDS = 300;

    /**
     * The five signed lines. `$path` starts at /risobuddy/ and includes the query string,
     * without any platform prefix.
     */
    public static function signedString(int $timestamp, string $method, string $path, string $rawBody = ''): string
    {
        return implode("\n", ['v1', (string) $timestamp, strtoupper($method), $path, hash('sha256', $rawBody)]);
    }

    public static function sign(string $secret, int $timestamp, string $method, string $path, string $rawBody = ''): string
    {
        return 'v1='.hash_hmac('sha256', self::signedString($timestamp, $method, $path, $rawBody), $secret);
    }

    /**
     * Any of the secrets (two during a rotation), a timestamp within five minutes, and a
     * constant-time comparison.
     *
     * @param  list<string>  $secrets
     * @param  int|null  $now  Unix seconds; for tests.
     */
    public static function verify(
        array $secrets,
        ?string $signature,
        ?string $timestamp,
        string $method,
        string $path,
        string $rawBody,
        ?int $now = null,
    ): bool {
        if ($timestamp === null || ! preg_match('/^\d{1,12}$/D', $timestamp)) {
            return false;
        }
        $time = (int) $timestamp;
        if (abs(($now ?? time()) - $time) > self::MAX_CLOCK_SKEW_SECONDS) {
            return false;
        }
        $given = $signature ?? '';
        $valid = false;
        // Every secret is tried, so the time taken does not tell which one matched.
        foreach ($secrets as $secret) {
            if ($secret === '') {
                continue;
            }
            if (hash_equals(self::sign($secret, $time, $method, $path, $rawBody), $given)) {
                $valid = true;
            }
        }

        return $valid;
    }
}
