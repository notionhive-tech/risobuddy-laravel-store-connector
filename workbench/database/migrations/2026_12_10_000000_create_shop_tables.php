<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The example shop's own tables. A real store already has its own; the adapter maps them.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->string('code')->primary();
            $table->string('label');
            $table->string('parent_code')->nullable();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->text('description_html');
            $table->string('category_code')->index();
            $table->string('material')->nullable();
            $table->boolean('published')->default(false);
            $table->timestamps();
        });

        Schema::create('variants', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('sku')->unique();
            $table->string('color')->nullable();
            $table->string('size')->nullable();
            // Prices in poisha (1/100 taka), as many stores keep them.
            $table->unsignedInteger('price_cents');
            $table->unsignedInteger('sale_price_cents')->nullable();
            $table->unsignedInteger('stock')->default(0);
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('number')->nullable()->unique();
            $table->string('status')->default('pending');
            $table->string('phone');
            $table->string('customer_name');
            $table->string('address');
            $table->string('delivery_area');
            $table->unsignedInteger('total_cents');
            $table->string('payment_method')->default('cod');
            // RisoBuddy's Idempotency-Key: a second request with the same key finds this order.
            $table->string('idempotency_key')->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('variant_id');
            $table->string('name');
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('unit_price_cents');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_lines');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('variants');
        Schema::dropIfExists('products');
        Schema::dropIfExists('categories');
    }
};
