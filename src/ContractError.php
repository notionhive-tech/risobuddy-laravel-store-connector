<?php

namespace RisoBuddy\Connector;

use InvalidArgumentException;
use RuntimeException;

/**
 * An error the contract defines. Adapters throw it to give RisoBuddy a specific answer, for
 * example `throw new ContractError('out_of_stock', 'Sold out', items: $items)`. Any other
 * exception thrown by an adapter becomes `500 internal_error`, and its message stays in the
 * store's own logs.
 */
class ContractError extends RuntimeException
{
    /**
     * @param  string  $errorCode  One of the contract's codes, such as `out_of_stock`.
     * @param  array<string, mixed>|null  $quote  With `quote_changed`: the new quote to confirm.
     * @param  list<array{productId: string, variantId: string, quantity: int}>|null  $items  With `out_of_stock`: the items not available.
     */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly ?array $quote = null,
        public readonly ?array $items = null,
    ) {
        if (! isset(Contract::ERRORS[$errorCode])) {
            throw new InvalidArgumentException("Not a contract error code: {$errorCode}");
        }
        parent::__construct($message);
    }

    public function status(): int
    {
        return Contract::ERRORS[$this->errorCode];
    }

    /** @return array{error: array<string, mixed>} */
    public function toBody(): array
    {
        $error = ['code' => $this->errorCode, 'message' => $this->getMessage()];
        if ($this->quote !== null) {
            $error['quote'] = $this->quote;
        }
        if ($this->items !== null) {
            $error['items'] = $this->items;
        }

        return ['error' => $error];
    }
}
