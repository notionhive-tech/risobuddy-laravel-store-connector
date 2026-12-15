<?php

use Illuminate\Support\Facades\Route;
use Workbench\App\Models\Product;

// The example shop's own pages, linked from the product cards in the chat.

Route::get('/', function () {
    $items = Product::query()->published()->orderBy('id')->get()
        ->map(fn (Product $p) => '<li><a href="'.e(url("/product/{$p->slug}")).'">'.e($p->name).'</a></li>')
        ->implode('');

    return response("<!DOCTYPE html><title>Example shop</title><h1>Example shop</h1><ul>{$items}</ul>");
});

Route::get('/product/{slug}', function (string $slug) {
    $product = Product::query()->published()->where('slug', $slug)->firstOrFail();

    return response('<!DOCTYPE html><title>'.e($product->name).'</title><h1>'.e($product->name).'</h1>'.$product->description_html);
});

Route::get('/images/{id}.svg', function (string $id) {
    $product = Product::query()->published()->findOrFail($id);
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="400" height="400"><rect width="400" height="400" fill="#e5e7eb"/>'
        .'<text x="200" y="210" font-family="sans-serif" font-size="24" text-anchor="middle">'.e($product->name).'</text></svg>';

    return response($svg, 200, ['Content-Type' => 'image/svg+xml']);
})->whereNumber('id');
