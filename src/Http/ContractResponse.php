<?php

namespace RisoBuddy\Connector\Http;

use Illuminate\Http\Response;
use RisoBuddy\Connector\ContractError;

/** JSON answers in the contract's format: never cached, slashes and Unicode as written. */
final class ContractResponse
{
    public const JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;

    public static function json(int $status, mixed $body): Response
    {
        return self::raw($status, json_encode($body, self::JSON_FLAGS));
    }

    public static function raw(int $status, string $body): Response
    {
        return new Response($body, $status, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    public static function error(ContractError $error): Response
    {
        return self::json($error->status(), $error->toBody());
    }
}
