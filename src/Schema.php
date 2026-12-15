<?php

namespace RisoBuddy\Connector;

use InvalidArgumentException;
use stdClass;

/**
 * The contract's formats as small schemas, mirroring risobuddy-store.v1.openapi.yaml and the
 * Node connector's schema.ts. The connector checks RisoBuddy's requests and the adapter's
 * answers with them. Objects accept no unknown fields, as in the contract.
 *
 * Two modes:
 * - Requests (`strict`): the body decoded with objects as stdClass, so `{}` and `[]` differ.
 *   The result has arrays only, ready for the adapter.
 * - Answers (not strict): PHP arrays from the adapter. A null optional field counts as left
 *   out and is removed, and empty maps become `{}` in the JSON, so adapters can write plain
 *   arrays such as `'regular' => $onSale ? $price : null`.
 */
final class Schema
{
    /** @var array<string, array<string, mixed>>|null */
    private static ?array $schemas = null;

    /**
     * Checks a value and returns it cleaned, with the problems found, each naming the field:
     * `products[0].variants[1].price.amount has the wrong format`.
     *
     * @param  array<string, mixed>  $schema
     * @return array{0: mixed, 1: list<string>}
     */
    public static function check(mixed $value, array $schema, string $path = 'body', bool $strict = false): array
    {
        $problems = [];
        $clean = self::walk($value, $schema, $path, $problems, $strict);

        return [$clean, $problems];
    }

    /** @return array<string, mixed> */
    public static function get(string $name): array
    {
        $schemas = self::$schemas ??= self::build();

        return $schemas[$name] ?? throw new InvalidArgumentException("No contract schema {$name}");
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  list<string>  $problems
     */
    private static function walk(mixed $value, array $schema, string $path, array &$problems, bool $strict): mixed
    {
        switch ($schema['type']) {
            case 'string':
                if (! is_string($value)) {
                    $problems[] = "{$path} must be a string";

                    return $value;
                }
                $length = mb_strlen($value);
                if (isset($schema['min']) && $length < $schema['min']) {
                    $problems[] = "{$path} must have at least {$schema['min']} characters";
                }
                if (isset($schema['max']) && $length > $schema['max']) {
                    $problems[] = "{$path} must have at most {$schema['max']} characters";
                }
                if (isset($schema['pattern']) && preg_match($schema['pattern'], $value) !== 1) {
                    $problems[] = "{$path} has the wrong format (".json_encode(mb_substr($value, 0, 40), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).')';
                }
                if (isset($schema['values']) && ! in_array($value, $schema['values'], true)) {
                    $problems[] = "{$path} must be one of ".implode(', ', $schema['values']);
                }

                return $value;

            case 'integer':
                // JSON's 2.0 is a whole number too.
                if (is_float($value) && is_finite($value) && floor($value) === $value && abs($value) < PHP_INT_MAX) {
                    $value = (int) $value;
                }
                if (! is_int($value)) {
                    $problems[] = "{$path} must be a whole number";

                    return $value;
                }
                if (isset($schema['min']) && $value < $schema['min']) {
                    $problems[] = "{$path} must be at least {$schema['min']}";
                }
                if (isset($schema['max']) && $value > $schema['max']) {
                    $problems[] = "{$path} must be at most {$schema['max']}";
                }

                return $value;

            case 'boolean':
                if (! is_bool($value)) {
                    $problems[] = "{$path} must be true or false";
                }

                return $value;

            case 'nullable':
                return $value === null ? null : self::walk($value, $schema['schema'], $path, $problems, $strict);

            case 'array':
                if (! is_array($value) || ! array_is_list($value)) {
                    $problems[] = "{$path} must be a list";

                    return $value;
                }
                $count = count($value);
                if (isset($schema['min']) && $count < $schema['min']) {
                    $problems[] = "{$path} must have at least {$schema['min']} items";
                }
                if (isset($schema['max']) && $count > $schema['max']) {
                    $problems[] = "{$path} must have at most {$schema['max']} items";
                }
                if (! empty($schema['unique'])) {
                    $encoded = array_map(fn ($item) => json_encode($item), $value);
                    if (count(array_unique($encoded)) !== $count) {
                        $problems[] = "{$path} has repeated items";
                    }
                }
                $items = [];
                foreach ($value as $i => $item) {
                    $items[] = self::walk($item, $schema['items'], "{$path}[{$i}]", $problems, $strict);
                }

                return $items;

            case 'object':
                if (! self::isObject($value, $strict)) {
                    $problems[] = "{$path} must be an object";

                    return $value;
                }
                $fields = is_array($value) ? $value : get_object_vars($value);
                foreach ($schema['required'] as $key) {
                    if (! array_key_exists($key, $fields)) {
                        $problems[] = "{$path}.{$key} is missing";
                    }
                }
                $clean = [];
                foreach ($fields as $key => $item) {
                    $prop = $schema['props'][$key] ?? null;
                    if ($prop === null) {
                        $problems[] = "{$path}.{$key} is not part of the contract";

                        continue;
                    }
                    $optional = ! in_array($key, $schema['required'], true);
                    if (! $strict && $item === null && $optional && $prop['type'] !== 'nullable') {
                        continue;
                    }
                    $clean[$key] = self::walk($item, $prop, "{$path}.{$key}", $problems, $strict);
                }

                return $clean === [] && ! $strict ? new stdClass : $clean;

            case 'map':
                if (! self::isObject($value, $strict)) {
                    $problems[] = "{$path} must be an object";

                    return $value;
                }
                $fields = is_array($value) ? $value : get_object_vars($value);
                if (isset($schema['max']) && count($fields) > $schema['max']) {
                    $problems[] = "{$path} must have at most {$schema['max']} entries";
                }
                $clean = [];
                foreach ($fields as $key => $item) {
                    $clean[(string) $key] = self::walk($item, $schema['values'], "{$path}.{$key}", $problems, $strict);
                }

                return $clean === [] && ! $strict ? new stdClass : $clean;
        }

        throw new InvalidArgumentException("Unknown schema type {$schema['type']}");
    }

    private static function isObject(mixed $value, bool $strict): bool
    {
        if ($value instanceof stdClass) {
            return true;
        }

        return ! $strict && is_array($value) && ($value === [] || ! array_is_list($value));
    }

    /** @return array<string, array<string, mixed>> */
    private static function build(): array
    {
        $str = fn (?int $max = null, ?int $min = null) => array_filter(
            ['type' => 'string', 'max' => $max, 'min' => $min],
            fn ($v) => $v !== null,
        );
        $int = fn (?int $min = null, ?int $max = null) => array_filter(
            ['type' => 'integer', 'min' => $min, 'max' => $max],
            fn ($v) => $v !== null,
        );
        $bool = ['type' => 'boolean'];
        $obj = fn (array $props, array $required) => ['type' => 'object', 'props' => $props, 'required' => $required];
        $list = fn (array $items, ?int $min = null, ?int $max = null) => array_filter(
            ['type' => 'array', 'items' => $items, 'min' => $min, 'max' => $max],
            fn ($v) => $v !== null,
        );
        $nullable = fn (array $schema) => ['type' => 'nullable', 'schema' => $schema];

        $decimal = ['type' => 'string', 'pattern' => '/^\d{1,12}(\.\d{1,4})?$/D'];
        $currency = ['type' => 'string', 'pattern' => '/^[A-Z]{3}$/D'];
        $code = $str(100, 1);
        $id = $str(128, 1);
        $httpUrl = ['type' => 'string', 'max' => 2000, 'pattern' => '~^https?://\S+$~iD'];
        $phone = ['type' => 'string', 'pattern' => '/^\+[1-9]\d{6,14}$/D'];
        $money = $obj(['amount' => $decimal, 'currency' => $currency], ['amount', 'currency']);
        $price = $obj(['amount' => $decimal, 'regular' => $decimal, 'currency' => $currency], ['amount', 'currency']);
        $attributeValues = ['type' => 'map', 'values' => $code, 'max' => 20];
        $orderState = ['type' => 'string', 'values' => Contract::ORDER_STATES];

        $variant = $obj([
            'id' => $id,
            'sku' => $str(),
            'attributes' => $attributeValues,
            'price' => $price,
            'inStock' => $bool,
            'stockQuantity' => $int(0),
            'minQuantity' => $int(1),
            'maxQuantity' => $int(1),
        ], ['id', 'attributes', 'price', 'inStock', 'minQuantity', 'maxQuantity']);

        $product = $obj([
            'id' => $id,
            'name' => $str(300),
            'description' => $str(5000),
            'url' => $httpUrl,
            'images' => $list($httpUrl, 0, 10),
            'category' => $nullable($code),
            'attributes' => $attributeValues,
            'price' => $price,
            'inStock' => $bool,
            'variants' => $list($variant, 1, 200),
        ], ['id', 'name', 'description', 'url', 'images', 'category', 'price', 'inStock', 'variants']);

        $orderItem = $obj(
            ['productId' => $id, 'variantId' => $id, 'quantity' => $int(1, 1000)],
            ['productId', 'variantId', 'quantity'],
        );
        $orderItems = $list($orderItem, 1, 20);

        $quote = $obj([
            'lines' => $list($obj([
                'productId' => $str(),
                'variantId' => $str(),
                'name' => $str(),
                'quantity' => $int(1),
                'unitPrice' => $money,
                'lineTotal' => $money,
            ], ['productId', 'variantId', 'name', 'quantity', 'unitPrice', 'lineTotal'])),
            'subtotal' => $money,
            'deliveryFee' => $money,
            'total' => $money,
        ], ['lines', 'subtotal', 'deliveryFee', 'total']);

        return [
            'health' => $obj([
                'contractVersion' => ['type' => 'string', 'pattern' => '/^1\.\d+\.\d+$/D'],
                'connector' => $obj(['name' => $str(), 'version' => $str()], ['name', 'version']),
                'platform' => $obj(['name' => $str(), 'version' => $str()], ['name']),
                'features' => ['type' => 'array', 'items' => ['type' => 'string', 'values' => Contract::FEATURES], 'unique' => true],
                'publicProducts' => $bool,
            ], ['contractVersion', 'features', 'publicProducts']),
            'catalog' => $obj([
                'currency' => $currency,
                'categories' => $list($obj(['code' => $code, 'label' => $str(), 'parentCode' => $code], ['code', 'label'])),
                'attributes' => $list($obj([
                    'code' => $code,
                    'label' => $str(),
                    'values' => $list($obj(['code' => $code, 'label' => $str()], ['code', 'label'])),
                ], ['code', 'label', 'values'])),
                'productUrlPatterns' => $list($str()),
            ], ['currency', 'categories', 'attributes', 'productUrlPatterns']),
            'product' => $product,
            'productList' => $obj(
                ['products' => $list($product), 'nextPage' => $nullable($str())],
                ['products', 'nextPage'],
            ),
            'similarProducts' => $obj(['products' => $list($product)], ['products']),
            'deliveryOptions' => $obj([
                'options' => $list($obj([
                    'id' => $id,
                    'label' => $str(),
                    'fee' => $money,
                    'estimatedDays' => $obj(['min' => $int(0), 'max' => $int(0)], ['min', 'max']),
                    'minimumOrder' => $money,
                ], ['id', 'label', 'fee'])),
            ], ['options']),
            'quote' => $quote,
            'order' => $obj(
                ['orderNumber' => $str(64, 1), 'status' => $orderState, 'total' => $money],
                ['orderNumber', 'status', 'total'],
            ),
            'orderStatus' => $obj([
                'orderNumber' => $str(),
                'status' => $orderState,
                'updatedAt' => ['type' => 'string', 'pattern' => '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d+)?(Z|[+-]\d{2}:\d{2})$/D'],
            ], ['orderNumber', 'status', 'updatedAt']),

            // Requests RisoBuddy sends.
            'searchRequest' => $obj([
                'query' => $str(200),
                'filters' => $obj([
                    'category' => $code,
                    'attributes' => $attributeValues,
                    'price' => $obj(['min' => $decimal, 'max' => $decimal, 'currency' => $currency], ['currency']),
                    'inStockOnly' => $bool,
                ], []),
                'page' => $str(500),
                'limit' => $int(1, 20),
            ], ['query']),
            'deliveryOptionsRequest' => $obj(['items' => $orderItems], ['items']),
            'quoteRequest' => $obj(['items' => $orderItems, 'deliveryOptionId' => $id], ['items', 'deliveryOptionId']),
            'orderRequest' => $obj([
                'items' => $orderItems,
                'deliveryOptionId' => $id,
                'customer' => $obj([
                    'name' => $str(100, 1),
                    'phone' => $phone,
                    'address' => $obj([
                        'line1' => $str(200, 1),
                        'line2' => $str(200),
                        'area' => $str(100),
                        'city' => $str(100, 1),
                        'postcode' => $str(20),
                    ], ['line1', 'city']),
                    'note' => $str(500),
                ], ['name', 'phone', 'address']),
                'expectedTotal' => $money,
                'paymentMethod' => ['type' => 'string', 'values' => ['cod']],
            ], ['items', 'deliveryOptionId', 'customer', 'expectedTotal', 'paymentMethod']),
            'orderStatusRequest' => $obj(['orderNumber' => $str(64, 1), 'phone' => $phone], ['orderNumber', 'phone']),
        ];
    }
}
