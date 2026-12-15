<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_categories', function (Blueprint $table) {
            $table->tenantKeys();
            $table->ulid('parent_id')->nullable()->index();   // optional group, e.g. "Beverages" > "Mocktails"
            $table->string('name', 80);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
        });

        Schema::create('menu_items', function (Blueprint $table) {
            $table->tenantKeys();
            $table->ulid('category_id')->index();
            $table->string('name', 120);
            $table->string('short_code', 20)->nullable();      // typed on the billing screen for quick add
            $table->string('online_name', 120)->nullable();
            $table->text('description')->nullable();
            $table->string('food_type', 10)->default('veg');   // veg | non_veg | egg
            $table->decimal('price', 10, 2)->default(0);       // base price (used when the item has no variations)
            $table->ulid('tax_group_id')->nullable()->index();
            $table->ulid('station_id')->nullable()->index();
            $table->string('hsn_code', 10)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->index(['tenant_id', 'short_code']);
        });

        // Half / Full, Regular / Large… each with its own price.
        Schema::create('item_variations', function (Blueprint $table) {
            $table->tenantKeys();
            $table->ulid('item_id')->index();
            $table->string('name', 60);
            $table->decimal('price', 10, 2)->default(0);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
        });

        Schema::create('addon_groups', function (Blueprint $table) {
            $table->tenantKeys();
            $table->string('name', 80);
            $table->unsignedTinyInteger('min_select')->default(0);
            $table->unsignedTinyInteger('max_select')->default(0);  // 0 = no limit
            $table->unsignedSmallInteger('sort_order')->default(0);
        });

        Schema::create('addons', function (Blueprint $table) {
            $table->tenantKeys();
            $table->ulid('addon_group_id')->index();
            $table->string('name', 80);
            $table->decimal('price', 10, 2)->default(0);
            $table->string('food_type', 10)->default('veg');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
        });

        // Which add-on groups an item offers.
        Schema::create('item_addon_groups', function (Blueprint $table) {
            $table->tenantKeys();
            $table->ulid('item_id')->index();
            $table->ulid('addon_group_id')->index();
            $table->unsignedSmallInteger('sort_order')->default(0);
        });

        // Price overrides: by outlet, area and/or order type. The most specific match wins.
        Schema::create('item_prices', function (Blueprint $table) {
            $table->tenantKeys();
            $table->ulid('item_id')->index();
            $table->ulid('variation_id')->nullable();
            $table->ulid('outlet_id')->nullable();
            $table->ulid('area_id')->nullable();
            $table->string('order_type', 20)->nullable();
            $table->decimal('price', 10, 2);
        });
    }

    public function down(): void
    {
        foreach (['item_prices', 'item_addon_groups', 'addons', 'addon_groups', 'item_variations', 'menu_items', 'menu_categories'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
