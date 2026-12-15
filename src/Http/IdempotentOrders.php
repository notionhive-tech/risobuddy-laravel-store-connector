<?php

namespace RisoBuddy\Connector\Http;

use Closure;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Response;
use RisoBuddy\Connector\ContractError;
use RuntimeException;

/**
 * Order requests go through here: the same Idempotency-Key gets the same answer for 24 hours
 * and creates nothing more. Answers live in the connector's cache store, and a lock makes a
 * retry that arrives while the first attempt is still running wait for its answer. With
 * several servers, the cache store must be shared (redis, database, memcached), as Laravel's
 * cache usually is.
 */
class IdempotentOrders
{
    public const TTL_SECONDS = 24 * 60 * 60;

    /** How long a retry waits for the first attempt, and how long a lock may be held. */
    public const LOCK_SECONDS = 30;

    public function __construct(private readonly Cache $cache) {}

    /**
     * @param  Closure(): Response  $place  Places the order and answers.
     */
    public function handle(?string $key, string $rawBody, Closure $place): Response
    {
        if ($key === null || strlen($key) < 16 || strlen($key) > 128) {
            return ContractResponse::error(new ContractError('bad_request', 'Idempotency-Key must have 16 to 128 characters'));
        }
        $bodyHash = hash('sha256', $rawBody);
        $cacheKey = 'risobuddy:order:'.hash('sha256', $key);

        $store = $this->cache->getStore();
        if (! $store instanceof LockProvider) {
            throw new RuntimeException('RisoBuddy connector: the cache store must support locks (redis, database, file, memcached, array)');
        }
        $lock = $store->lock($cacheKey.':lock', self::LOCK_SECONDS);
        try {
            $lock->block(self::LOCK_SECONDS);
        } catch (LockTimeoutException) {
            return ContractResponse::error(new ContractError('internal_error', 'An order with this Idempotency-Key is still being placed'));
        }

        try {
            $stored = $this->cache->get($cacheKey);
            if (is_array($stored)) {
                return $stored['bodyHash'] === $bodyHash
                    ? ContractResponse::raw($stored['status'], $stored['body'])
                    : ContractResponse::error(new ContractError('idempotency_conflict', 'This Idempotency-Key was used for a different order'));
            }
            $response = $place();
            // Only created orders are kept: after an error, a retry may succeed.
            if ($response->getStatusCode() === 201) {
                $this->cache->put($cacheKey, [
                    'bodyHash' => $bodyHash,
                    'status' => 201,
                    'body' => (string) $response->getContent(),
                ], self::TTL_SECONDS);
            }

            return $response;
        } finally {
            $lock->release();
        }
    }
}
