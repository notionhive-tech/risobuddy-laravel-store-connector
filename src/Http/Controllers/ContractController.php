<?php

namespace RisoBuddy\Connector\Http\Controllers;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RisoBuddy\Connector\AdapterMistake;
use RisoBuddy\Connector\Connector;
use RisoBuddy\Connector\Contract;
use RisoBuddy\Connector\ContractError;
use RisoBuddy\Connector\Http\ContractResponse;
use RisoBuddy\Connector\Http\IdempotentOrders;
use RisoBuddy\Connector\Schema;
use Throwable;

/** The contract's routes. Signatures, rate limits and features are checked by AuthenticateRisoBuddy. */
class ContractController
{
    public function __construct(private readonly Connector $connector) {}

    public function health(): Response
    {
        return $this->respond(fn () => $this->connector->health());
    }

    public function catalog(): Response
    {
        return $this->respond(fn () => $this->connector->catalog());
    }

    public function search(Request $request): Response
    {
        return $this->respond(fn () => $this->connector->search($this->body($request, 'searchRequest')));
    }

    public function product(string $id): Response
    {
        return $this->respond(fn () => $this->connector->product($this->id($id)));
    }

    public function similar(Request $request, string $id): Response
    {
        return $this->respond(function () use ($request, $id) {
            $limit = $request->query('limit', '6');
            if (! is_string($limit) || ! preg_match('/^\d{1,2}$/D', $limit) || (int) $limit < 1 || (int) $limit > 20) {
                throw new ContractError('bad_request', 'limit must be a whole number from 1 to 20');
            }

            return $this->connector->similar($this->id($id), (int) $limit);
        });
    }

    public function deliveryOptions(Request $request): Response
    {
        return $this->respond(fn () => $this->connector->deliveryOptions($this->body($request, 'deliveryOptionsRequest')['items']));
    }

    public function quote(Request $request): Response
    {
        return $this->respond(fn () => $this->connector->quote($this->body($request, 'quoteRequest')));
    }

    public function order(Request $request, IdempotentOrders $orders): Response
    {
        try {
            $body = $this->body($request, 'orderRequest');
        } catch (ContractError $error) {
            return ContractResponse::error($error);
        }
        $key = $request->headers->get('Idempotency-Key');

        return $orders->handle(
            $key,
            $request->getContent(),
            fn () => $this->respond(fn () => $this->connector->placeOrder($body, (string) $key), 201),
        );
    }

    public function orderStatus(Request $request): Response
    {
        return $this->respond(function () use ($request) {
            $body = $this->body($request, 'orderStatusRequest');

            return $this->connector->orderStatus($body['orderNumber'], $body['phone']);
        });
    }

    /** Any other path under /risobuddy/v1. */
    public function missing(): Response
    {
        return ContractResponse::error(new ContractError('not_found', 'No such route'));
    }

    /**
     * Runs one route: contract errors become their answer, anything else `internal_error`,
     * reported to the application's log.
     *
     * @param  Closure(): mixed  $work
     */
    private function respond(Closure $work, int $status = 200): Response
    {
        try {
            return ContractResponse::json($status, $work());
        } catch (ContractError $error) {
            return ContractResponse::error($error);
        } catch (Throwable $thrown) {
            report($thrown);
            $message = $thrown instanceof AdapterMistake ? $thrown->getMessage() : 'The store failed to answer';

            return ContractResponse::error(new ContractError('internal_error', $message));
        }
    }

    /**
     * The request body, checked against the contract.
     *
     * @return array<string, mixed>
     */
    private function body(Request $request, string $schema): array
    {
        $raw = $request->getContent();
        if (strlen($raw) > Contract::MAX_BODY_BYTES) {
            throw new ContractError('bad_request', 'The request body is too large');
        }
        try {
            $body = json_decode($raw, false, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new ContractError('bad_request', 'The request body is not JSON');
        }
        if (! $body instanceof \stdClass) {
            throw new ContractError('bad_request', 'The request body must be an object');
        }
        [$clean, $problems] = Schema::check($body, Schema::get($schema), 'body', strict: true);
        if ($problems !== []) {
            throw new ContractError('bad_request', implode('; ', array_slice($problems, 0, 5)));
        }

        return $clean;
    }

    private function id(string $id): string
    {
        if ($id === '' || mb_strlen($id) > 128) {
            throw new ContractError('not_found', 'No such route');
        }

        return $id;
    }
}
