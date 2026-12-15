<?php

namespace RisoBuddy\Connector\Http\Middleware;

use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\Request;
use RisoBuddy\Connector\Connector;
use RisoBuddy\Connector\ContractError;
use RisoBuddy\Connector\Http\ContractResponse;
use RisoBuddy\Connector\Signing;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Checks the signature, rate limits each client and refuses what the request may not use.
 * Route parameters: `public` or `protected`, then the feature the route needs, if any:
 * `AuthenticateRisoBuddy::class.':protected,cod_orders'`.
 */
class AuthenticateRisoBuddy
{
    public function __construct(
        private readonly Config $config,
        private readonly RateLimiter $limiter,
        private readonly Connector $connector,
    ) {}

    public function handle(Request $request, Closure $next, string $access = 'public', ?string $feature = null): Response
    {
        $secrets = array_values(array_filter(array_map(
            fn ($secret) => trim((string) $secret),
            [$this->config->get('risobuddy.secret'), $this->config->get('risobuddy.previous_secret')],
        )));
        if ($secrets === []) {
            report(new RuntimeException('RisoBuddy connector: RISOBUDDY_SECRET is not set'));

            return ContractResponse::error(new ContractError('internal_error', 'The connector has no secret'));
        }

        $signature = $request->headers->get(Signing::SIGNATURE_HEADER);
        $signed = $signature !== null && Signing::verify(
            secrets: $secrets,
            signature: $signature,
            timestamp: $request->headers->get(Signing::TIMESTAMP_HEADER),
            method: $request->getMethod(),
            path: self::signedPath($request),
            rawBody: $request->getContent(),
        );

        $wait = $this->throttle($request, $signed);
        if ($wait > 0) {
            $response = ContractResponse::error(new ContractError('rate_limited', 'Too many requests'));
            $response->headers->set('Retry-After', (string) $wait);

            return $response;
        }
        // A wrong signature is refused even on public routes: it is never treated as unsigned.
        if ($signature !== null && ! $signed) {
            return ContractResponse::error(new ContractError('unauthorized', 'Invalid signature or timestamp'));
        }
        if (! $signed && ($access === 'protected' || $this->config->get('risobuddy.require_signature'))) {
            return ContractResponse::error(new ContractError('unauthorized', 'This route needs a signed request'));
        }
        if ($feature !== null && ! in_array($feature, $this->connector->features(), true)) {
            return ContractResponse::error(new ContractError('unsupported_feature', "This store does not offer {$feature}"));
        }
        $request->attributes->set('risobuddy.signed', $signed);

        return $next($request);
    }

    /**
     * The signed path starts at /risobuddy/ and keeps the query string as sent, whatever
     * prefix the application or the web server adds.
     */
    public static function signedPath(Request $request): string
    {
        $uri = $request->server->get('REQUEST_URI') ?: $request->getRequestUri();
        $at = strpos($uri, '/risobuddy/v1/');

        return $at === false ? $uri : substr($uri, $at);
    }

    /** Seconds to wait, or 0 when the request may go ahead. */
    private function throttle(Request $request, bool $signed): int
    {
        $limits = $this->config->get('risobuddy.rate_limit');
        if ($limits === false || $limits === null) {
            return 0;
        }
        $max = (int) ($signed ? ($limits['signed'] ?? 600) : ($limits['unsigned'] ?? 60));
        $key = 'risobuddy:'.($signed ? 's:' : 'u:').$request->ip();
        if ($this->limiter->tooManyAttempts($key, $max)) {
            return max(1, $this->limiter->availableIn($key));
        }
        $this->limiter->hit($key, 60);

        return 0;
    }
}
