<?php

namespace RisoBuddy\Connector;

use InvalidArgumentException;
use OverflowException;

/**
 * Arithmetic on the contract's decimal strings without floating-point rounding errors: amounts
 * become whole numbers of 1/10,000 (the contract allows four decimal places and twelve digits
 * before the point, so every amount fits in a PHP integer).
 */
final class Decimal
{
    private const SCALE = 10_000;

    private const PATTERN = '/^(\d{1,12})(?:\.(\d{1,4}))?$/D';

    /** The largest amount the contract allows, in units. */
    private const MAX_UNITS = 999_999_999_999_9999;

    public static function isDecimal(mixed $value): bool
    {
        return is_string($value) && preg_match(self::PATTERN, $value) === 1;
    }

    public static function toUnits(string $amount): int
    {
        if (! preg_match(self::PATTERN, $amount, $match)) {
            throw new InvalidArgumentException('Not a contract decimal: '.json_encode($amount));
        }

        return (int) $match[1] * self::SCALE + (int) str_pad($match[2] ?? '', 4, '0');
    }

    /** Two decimal places at least, more only when needed ("450.00", "0.125"). */
    public static function fromUnits(int $units): string
    {
        if ($units < 0) {
            throw new InvalidArgumentException('Contract amounts cannot be negative');
        }
        if ($units > self::MAX_UNITS) {
            throw new OverflowException('The amount is larger than the contract allows');
        }
        $fraction = preg_replace('/0{1,2}$/D', '', str_pad((string) ($units % self::SCALE), 4, '0', STR_PAD_LEFT));

        return intdiv($units, self::SCALE).'.'.str_pad($fraction, 2, '0');
    }

    public static function compare(string $a, string $b): int
    {
        return self::toUnits($a) <=> self::toUnits($b);
    }

    /**
     * @param  array{amount: string, currency: string}  ...$amounts
     * @return array{amount: string, currency: string}
     */
    public static function addMoney(string $currency, array ...$amounts): array
    {
        $sum = 0;
        foreach ($amounts as $money) {
            if ($money['currency'] !== $currency) {
                throw new InvalidArgumentException("Cannot add {$money['currency']} to {$currency}");
            }
            $sum += self::toUnits($money['amount']);
        }

        return ['amount' => self::fromUnits($sum), 'currency' => $currency];
    }

    /**
     * @param  array{amount: string, currency: string}  $money
     * @return array{amount: string, currency: string}
     */
    public static function multiplyMoney(array $money, int $quantity): array
    {
        $units = self::toUnits($money['amount']);
        if ($quantity > 0 && $units > intdiv(self::MAX_UNITS, $quantity)) {
            throw new OverflowException('The amount is larger than the contract allows');
        }

        return ['amount' => self::fromUnits($units * $quantity), 'currency' => $money['currency']];
    }

    /**
     * @param  array{amount: string, currency: string}  $a
     * @param  array{amount: string, currency: string}  $b
     */
    public static function sameMoney(array $a, array $b): bool
    {
        return $a['currency'] === $b['currency'] && self::toUnits($a['amount']) === self::toUnits($b['amount']);
    }
}
