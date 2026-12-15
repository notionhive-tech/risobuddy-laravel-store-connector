<?php

namespace RisoBuddy\Connector;

use InvalidArgumentException;

/**
 * Helpers for adapters. None of them is required.
 */
final class Helpers
{
    /**
     * The contract's search rule: attribute, price and stock filters must all match the SAME
     * variant. A black L and a red XL are not a black XL. Category is not checked here.
     *
     * @param  array<string, mixed>  $variant
     * @param  array<string, mixed>  $filters
     */
    public static function variantMatches(array $variant, array $filters = []): bool
    {
        foreach ($filters['attributes'] ?? [] as $code => $value) {
            $has = ((array) ($variant['attributes'] ?? []))[$code] ?? null;
            if ($has === null || mb_strtolower((string) $has) !== mb_strtolower((string) $value)) {
                return false;
            }
        }
        if (isset($filters['price'])) {
            $price = $filters['price'];
            if ($variant['price']['currency'] !== $price['currency']) {
                return false;
            }
            if (isset($price['min']) && Decimal::compare($variant['price']['amount'], $price['min']) < 0) {
                return false;
            }
            if (isset($price['max']) && Decimal::compare($variant['price']['amount'], $price['max']) > 0) {
                return false;
            }
        }

        return empty($filters['inStockOnly']) || $variant['inStock'];
    }

    /**
     * @param  array<string, mixed>  $product
     * @param  array<string, mixed>  $filters
     */
    public static function productMatches(array $product, array $filters = []): bool
    {
        foreach ($product['variants'] as $variant) {
            if (self::variantMatches($variant, $filters)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The category and all its subcategories, for the category filter.
     *
     * @param  list<array{code: string, label?: string, parentCode?: string|null}>  $categories
     * @return list<string>
     */
    public static function categoryAndChildren(array $categories, string $code): array
    {
        $found = [$code => true];
        do {
            $grew = false;
            foreach ($categories as $category) {
                $parent = $category['parentCode'] ?? null;
                if ($parent !== null && isset($found[$parent]) && ! isset($found[$category['code']])) {
                    $found[$category['code']] = true;
                    $grew = true;
                }
            }
        } while ($grew);

        return array_map('strval', array_keys($found));
    }

    /**
     * A page of an already sorted list, with an offset as the `nextPage` cursor.
     *
     * @template T
     *
     * @param  list<T>  $items
     * @param  array{page?: string|null, limit?: int|null}  $request
     * @return array{items: list<T>, nextPage: string|null}
     */
    public static function pageOf(array $items, array $request): array
    {
        $limit = $request['limit'] ?? 10;
        $offset = self::offset($request);
        $next = $offset + $limit;

        return [
            'items' => array_slice($items, $offset, $limit),
            'nextPage' => $next < count($items) ? (string) $next : null,
        ];
    }

    /**
     * The offset of an offset `page` cursor, for adapters that page in the database:
     * `->skip(Helpers::offset($request))->take($request['limit'] + 1)`.
     *
     * @param  array{page?: string|null}  $request
     */
    public static function offset(array $request): int
    {
        $page = $request['page'] ?? '0';

        return preg_match('/^\d{1,9}$/D', $page) ? (int) $page : 0;
    }

    /**
     * A product's card price and stock from its variants: the lowest price and "any in stock".
     *
     * @param  list<array<string, mixed>>  $variants
     * @return array{price: array<string, string>, inStock: bool}
     */
    public static function summarizeVariants(array $variants): array
    {
        if ($variants === []) {
            throw new InvalidArgumentException('A product needs at least one variant');
        }
        $lowest = $variants[0];
        $inStock = false;
        foreach ($variants as $variant) {
            if (Decimal::compare($variant['price']['amount'], $lowest['price']['amount']) < 0) {
                $lowest = $variant;
            }
            $inStock = $inStock || $variant['inStock'];
        }

        return ['price' => $lowest['price'], 'inStock' => $inStock];
    }

    /**
     * True when two phone numbers have the same digits, ignoring spaces, dashes and a missing
     * country code ("+880 1712-345678" and "01712345678"). For order status checks.
     */
    public static function samePhone(string $a, string $b): bool
    {
        $x = preg_replace('/\D/', '', $a);
        $y = preg_replace('/\D/', '', $b);
        if ($x === '' || $y === '') {
            return false;
        }
        if ($x === $y) {
            return true;
        }
        [$short, $long] = strlen($x) < strlen($y) ? [$x, $y] : [$y, $x];
        // A local number written without the country code, possibly with a leading 0.
        $local = preg_replace('/^0/', '', $short);

        return strlen($local) >= 6 && str_ends_with($long, $local);
    }

    /** HTML to plain text for product descriptions (the contract wants no HTML). */
    public static function plainText(string $html, int $max = 5000): string
    {
        $text = preg_replace('~<(script|style)[^>]*>.*?</\1>~is', ' ', $html);
        $text = preg_replace('~<br\s*/?>|</p>|</li>~i', "\n", $text);
        $text = preg_replace('~<[^>]+>~', ' ', $text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\u{00A0}", ' ', $text);
        $text = preg_replace('/[ \t]+/u', ' ', $text);
        $text = preg_replace('/\s*\n\s*/u', "\n", $text);

        return mb_substr(trim($text), 0, $max);
    }
}
