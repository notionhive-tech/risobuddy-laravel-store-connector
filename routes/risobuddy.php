<?php

use Illuminate\Support\Facades\Route;
use RisoBuddy\Connector\Http\Controllers\ContractController;
use RisoBuddy\Connector\Http\Middleware\AuthenticateRisoBuddy;

$public = AuthenticateRisoBuddy::class.':public';
$protected = AuthenticateRisoBuddy::class.':protected';

Route::prefix(trim(trim((string) config('risobuddy.path', '')), '/').'/risobuddy/v1')
    ->middleware(config('risobuddy.middleware', []))
    ->name('risobuddy.')
    ->group(function () use ($public, $protected) {
        Route::get('health', [ContractController::class, 'health'])->middleware($public)->name('health');
        Route::get('catalog', [ContractController::class, 'catalog'])->middleware($public)->name('catalog');
        Route::post('products/search', [ContractController::class, 'search'])->middleware($public)->name('products.search');
        Route::get('products/{id}', [ContractController::class, 'product'])
            ->where('id', '(?!search$)[^/]+')
            ->middleware($public)
            ->name('products.show');
        Route::get('products/{id}/similar', [ContractController::class, 'similar'])
            ->where('id', '[^/]+')
            ->middleware("{$public},similar")
            ->name('products.similar');

        Route::post('orders/delivery-options', [ContractController::class, 'deliveryOptions'])
            ->middleware("{$protected},delivery_options")
            ->name('orders.delivery-options');
        Route::post('orders/quote', [ContractController::class, 'quote'])->middleware("{$protected},cod_orders")->name('orders.quote');
        Route::post('orders/status', [ContractController::class, 'orderStatus'])->middleware("{$protected},order_status")->name('orders.status');
        Route::post('orders', [ContractController::class, 'order'])->middleware("{$protected},cod_orders")->name('orders.store');

        // Anything else under /risobuddy/v1 gets the contract's not_found, not the site's 404 page.
        Route::any('{path}', [ContractController::class, 'missing'])->where('path', '.*')->name('missing');
    });
