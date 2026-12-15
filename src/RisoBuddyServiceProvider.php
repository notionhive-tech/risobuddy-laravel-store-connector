<?php

namespace RisoBuddy\Connector;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use RisoBuddy\Connector\Adapter\StoreAdapter;
use RisoBuddy\Connector\Http\IdempotentOrders;
use RuntimeException;

class RisoBuddyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/risobuddy.php', 'risobuddy');

        if (! $this->app->bound(StoreAdapter::class)) {
            $this->app->scoped(StoreAdapter::class, function (Application $app) {
                $class = $app['config']->get('risobuddy.adapter');
                if (! $class) {
                    throw new RuntimeException(
                        'RisoBuddy connector: set risobuddy.adapter (RISOBUDDY_ADAPTER) to your StoreAdapter class, or bind '.StoreAdapter::class,
                    );
                }

                return $app->make($class);
            });
        }

        // Scoped: one per request, also under Octane, so the catalogue is read once per request.
        $this->app->scoped(Connector::class, fn (Application $app) => new Connector(
            $app->make(StoreAdapter::class),
            $this->cacheStore($app),
            $app,
            $app['config']->get('risobuddy', []),
        ));
        $this->app->scoped(IdempotentOrders::class, fn (Application $app) => new IdempotentOrders($this->cacheStore($app)));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/risobuddy.php' => config_path('risobuddy.php'),
            ], 'risobuddy-config');
        }

        $this->loadRoutesFrom(__DIR__.'/../routes/risobuddy.php');
    }

    private function cacheStore(Application $app): \Illuminate\Contracts\Cache\Repository
    {
        return $app->make(CacheFactory::class)->store($app['config']->get('risobuddy.cache_store'));
    }
}
