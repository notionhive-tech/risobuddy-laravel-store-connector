# risobuddy/laravel-connector

Connects a Laravel store to the RisoBuddy chatbot. The package adds the RisoBuddy store contract's routes (`/risobuddy/v1/...`) to your application, so the chatbot can search your products, show prices and stock, and take cash-on-delivery orders.

You write one small **adapter** class that reads your own models. The package does the rest: routes, signature checks, request validation, rate limits, quotes, order idempotency and the answer formats. Your existing routes, middleware and login do not change.

Requires PHP 8.2 or later and Laravel 12 or 13.

## Install

```sh
composer require risobuddy/laravel-connector
```

### Before the package is on Packagist

Point Composer at a copy of this folder, or at its git repository, in your store's `composer.json`:

```json
{
  "repositories": [
    { "type": "path", "url": "../risobuddy-laravel-connector", "options": { "symlink": false } }
  ]
}
```

```sh
composer require "risobuddy/laravel-connector:@dev"
```

With a git repository instead, use `{ "type": "vcs", "url": "https://github.com/notionhive-tech/risobuddy-laravel-store-connector.git" }` and require a tag, such as `composer require risobuddy/laravel-connector:^0.1`. A private repository needs a GitHub token in Composer's `auth.json` on the server.

The service provider is discovered automatically. To change the defaults, publish the configuration:

```sh
php artisan vendor:publish --tag=risobuddy-config
```

## Set up

1. In the RisoBuddy dashboard, open **Store**, choose **Laravel**, enter your store's address and press **Connect**. Copy the secret shown; it is shown once.
2. Add it to `.env`, with your adapter class:

   ```dotenv
   RISOBUDDY_SECRET=the-secret-from-the-dashboard
   RISOBUDDY_ADAPTER="App\RisoBuddy\StoreAdapter"
   ```

3. Write the adapter (below).
4. Press **Test connection** in the dashboard, and run the contract test suite.

The routes are served at `https://shop.example/risobuddy/v1/...`. To serve them under a prefix, set `RISOBUDDY_PATH=api` (then enter `https://shop.example/api` in the dashboard). They use no session, cookies or CSRF token, so they are not in the `web` group.

If you cache routes (`php artisan route:cache`), clear and cache them again after changing `RISOBUDDY_PATH`.

## The adapter

A class implementing `RisoBuddy\Connector\Adapter\StoreAdapter`, resolved from the container, so its constructor can ask for your repositories or services. It returns plain arrays in the contract's format.

```php
namespace App\RisoBuddy;

use RisoBuddy\Connector\Adapter\FindsSimilarProducts;
use RisoBuddy\Connector\Adapter\OffersDelivery;
use RisoBuddy\Connector\Adapter\PlacesOrders;
use RisoBuddy\Connector\Adapter\StoreAdapter as Adapter;
use RisoBuddy\Connector\Adapter\TracksOrders;

class StoreAdapter implements Adapter, FindsSimilarProducts, OffersDelivery, PlacesOrders, TracksOrders
{
    public function catalog(): array { /* currency, categories, filterable attributes, product page patterns */ }
    public function searchProducts(array $request): array { /* products matching the words and filters, $request['limit'] at most */ }
    public function getProduct(string $id): ?array { /* one published product, or null */ }

    // Optional: each interface turns on a feature.
    public function similarProducts(string $id, int $limit): ?array { /* related products, or null for an unknown id */ }
    public function deliveryOptions(array $items): array { /* delivery areas with fees and minimum orders */ }
    public function placeOrder(array $order): array { /* create a PENDING order; return ['orderNumber' => ...] */ }
    public function orderStatus(string $orderNumber, string $phone): ?array { /* status, or null when the number or phone does not match */ }
}
```

| Interface | Feature RisoBuddy uses |
| --------- | ---------------------- |
| `StoreAdapter` (required) | Product search, cards and details |
| `FindsSimilarProducts` | "Similar products" |
| `OffersDelivery` | Delivery areas in the order form |
| `OffersDelivery` and `PlacesOrders` | Cash-on-delivery orders |
| `TracksOrders` | "Check an order" |
| `QuotesOrders` | Optional: price orders in your own code instead of the connector's quote |

The full example, on Eloquent models, is in [`workbench/app/RisoBuddy/ShopAdapter.php`](workbench/app/RisoBuddy/ShopAdapter.php). A product looks like this:

```php
[
    'id' => '101',
    'name' => 'Classic Cotton T-Shirt',
    'description' => Helpers::plainText($product->description_html),
    'url' => url("/product/{$product->slug}"),
    'images' => [url("/images/{$product->id}.jpg")],
    'category' => 't-shirt',
    'price' => ['amount' => '450.00', 'regular' => '520.00', 'currency' => 'BDT'],
    'inStock' => true,
    'variants' => [[
        'id' => '101-BLK-XL',
        'attributes' => ['color' => 'black', 'size' => 'XL'],
        'price' => ['amount' => '450.00', 'regular' => '520.00', 'currency' => 'BDT'],
        'inStock' => true,
        'minQuantity' => 1,
        'maxQuantity' => 5,
    ]],
]
```

### Rules your adapter must follow

- **Prices are strings**: `'450.00'`, never floats. One currency for the whole store. If you keep prices in cents, format them: `sprintf('%d.%02d', intdiv($cents, 100), $cents % 100)`.
- **Filters match the same variant.** A search for a black XL must not return a shirt that has a black L and a red XL. In Eloquent, put all variant conditions in one `whereHas('variants', ...)`; for products already loaded, `Helpers::productMatches($product, $request['filters'])` checks it. The category filter includes subcategories: `Helpers::categoryAndChildren($categories, $code)` lists them.
- **Only published products**, in search, details and similar products.
- **Plain-text descriptions.** `Helpers::plainText($html)` removes HTML.
- **A product without options has one variant** with no attributes (`'attributes' => []`).
- `price` and `inStock` of a product are the lowest variant price and "any variant in stock": `...Helpers::summarizeVariants($variants)` gives both.
- `minQuantity` and `maxQuantity` are the limits of one order, not stock levels.
- `orderStatus` returns `null` both for an unknown order and for a phone that does not match: order numbers must not be guessable. `Helpers::samePhone($a, $b)` compares phone numbers written differently.
- A `null` optional field (`'regular' => null`) counts as left out.
- Throw `RisoBuddy\Connector\ContractError` for an answer the contract defines, for example `throw new ContractError('out_of_stock', 'Sold out', items: $items)`. Any other exception becomes `500 internal_error`; it goes to your log (Laravel's `report()`), never to RisoBuddy.

### Placing orders

`placeOrder` receives the items, the delivery option, the customer, the quote the connector has just recalculated, and `idempotencyKey`. Create the order as **pending**, and take the stock in the same database transaction. Store `idempotencyKey` with the order under a unique index and return the existing order when it is already there: that is the last guard against a duplicate when two servers receive the same retry at the same moment. The example adapter shows both.

### What the connector does for you

- Checks every request's signature (HMAC-SHA256 of the raw body, five-minute clock window, both secrets during a rotation).
- Refuses unsigned requests on the order routes, and on every route with `RISOBUDDY_REQUIRE_SIGNATURE=true`.
- Validates RisoBuddy's requests and **your adapter's answers** against the contract. An answer with a mistake becomes `500 internal_error` naming the field, instead of a wrong card in the chat.
- Drops search results that break the same-variant rule, and the product itself from similar products.
- Builds quotes from your products and delivery options: current prices, stock, order quantity limits, minimum orders, and line names with your attribute labels.
- Quotes each order again before `placeOrder` and refuses it with `quote_changed` if the total changed.
- Calls `placeOrder` once per `Idempotency-Key`: a retry gets the first answer. Answers are kept 24 hours in Laravel's cache, with a cache lock around each order.
- Rate limits each client address with Laravel's rate limiter: 600 signed and 60 unsigned requests a minute by default.
- Removes `stockQuantity` from every answer unless `RISOBUDDY_STOCK_QUANTITY=true`.
- Caches the catalogue for 60 seconds.

## Configuration

| Key | Environment | Default | |
| --- | ----------- | ------- | - |
| `secret` | `RISOBUDDY_SECRET` | required | The secret from the dashboard |
| `previous_secret` | `RISOBUDDY_PREVIOUS_SECRET` | | The old secret during a rotation |
| `adapter` | `RISOBUDDY_ADAPTER` | | Your adapter class, or bind `StoreAdapter` yourself |
| `path` | `RISOBUDDY_PATH` | `''` | Prefix of the routes, such as `api` |
| `middleware` | | `[]` | Extra middleware for the routes |
| `require_signature` | `RISOBUDDY_REQUIRE_SIGNATURE` | `false` | Require signed requests on the product routes too |
| `stock_quantity` | `RISOBUDDY_STOCK_QUANTITY` | `false` | Send exact stock levels |
| `platform` | | Laravel and its version | Shown in the dashboard: `['name' => 'my-shop', 'version' => '2.3.0']` |
| `rate_limit` | | `['signed' => 600, 'unsigned' => 60]` | `false` to turn off |
| `cache_store` | `RISOBUDDY_CACHE_STORE` | default store | For the catalogue and order answers |
| `catalog_cache_seconds` | | `60` | `0` to read the catalogue on every request |

### Several servers

Order answers and rate limits live in the cache store. With several servers, use a shared store that supports locks (redis, database, memcached), as most Laravel deployments already do. The `array` store forgets everything after each request and must not be used. Behind a proxy or load balancer, configure Laravel's `TrustProxies` so the rate limiter sees the client's address.

## Secret rotation

When you press **New secret** in the dashboard, RisoBuddy keeps using the old secret for 24 hours. Deploy with both, then remove the old one:

```dotenv
RISOBUDDY_SECRET=the-new-secret
RISOBUDDY_PREVIOUS_SECRET=the-old-secret
```

Run `php artisan config:cache` again if you cache configuration.

## Testing on your machine

You do not need RisoBuddy's code. Test in two steps:

1. **Contract test suite, offline.** Start your store locally and run the suite against it (next section). It checks every route, signature and answer format without RisoBuddy. Use any secret, the same one in your store's environment and in the command.
2. **The real chat, through a tunnel.** The live RisoBuddy only connects to public `https://` addresses, and it cannot reach `localhost` on your machine. Give your local store a temporary public address with a tunnel:

   ```sh
   cloudflared tunnel --url http://localhost:8000   # or: ngrok http 8000
   ```

   In the RisoBuddy dashboard, open **Store**, connect the tunnel's `https://` address, put the secret in your environment and press **Test connection**. Then add the widget's script to a page of your local store and try a search, Add to cart and an order. The tunnel's address changes each time it starts: connect again with the new one, or use a named tunnel with a fixed address.

## Contract test suite

The suite checks over HTTP that a store answers the contract: signatures, formats, the same-variant rule, quotes, errors. It comes with the Node connector and works with any store:

```sh
RISOBUDDY_SECRET=... npx -p @risobuddy/store-connector risobuddy-contract-test --url https://shop.example
```

`--url` is where `/risobuddy/v1` starts. It only reads, unless you add `--create-orders`, which places test orders: use it against a test store only. The suite needs at least one published product with a variant in stock.

## Example store

The package's [workbench](workbench) is a small Laravel shop: Eloquent models, migrations, a seeder and the adapter.

```sh
composer install
composer example        # builds the SQLite database and serves http://localhost:4100
RISOBUDDY_SECRET=example-secret-0123456789 npx -p @risobuddy/store-connector risobuddy-contract-test --url http://localhost:4100 --create-orders
```

Until the npm package is published, run the suite from the connector tarball you were given (see the Node connector's README, "Before the package is on npm"): `RISOBUDDY_SECRET=... npx -p /path/to/risobuddy-store-connector-0.1.0.tgz risobuddy-contract-test --url http://localhost:8000 --create-orders`.

To try it with RisoBuddy, connect it in the dashboard as a **Laravel** store at `http://localhost:4100` (outside production RisoBuddy accepts `http://localhost`), put the secret the dashboard shows in `RISOBUDDY_SECRET` in [`testbench.yaml`](testbench.yaml), and start `composer example` again.

## Development

```sh
composer test           # PHPUnit: unit tests and the routes against the example shop
```

Keep `src/Contract.php` and `src/Schema.php` equal to the contract (`risobuddy-store.v1.openapi.yaml` in the backend) and to the Node connector, and `Contract::CONNECTOR_VERSION` equal to the release tag. `tests/fixtures/signing-vectors.json` is a copy of the shared signing values. After a release, update `LATEST_CONNECTORS` in the backend's `store-connection.service.ts`.
