<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Sections of an outlet (AC hall, Garden, Rooftop…). Each can have its own menu prices.
        Schema::create('areas', function (Blueprint $table) {
            $table->tenantKeys(outlet: true);
            $table->string('name', 60);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
        });

        Schema::create('dining_tables', function (Blueprint $table) {
            $table->tenantKeys(outlet: true);
            $table->ulid('area_id')->index();
            $table->string('name', 30);                     // T1, 12, Cabin-2…
            $table->unsignedTinyInteger('capacity')->default(4);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
        });

        // Where a KOT goes: Kitchen, Bar, Tandoor, Desserts… Items are assigned to a station.
        Schema::create('stations', function (Blueprint $table) {
            $table->tenantKeys();
            $table->string('name', 60);
            $table->unsignedSmallInteger('sort_order')->default(0);
        });

        // Thermal printers on the outlet's network.
        Schema::create('printers', function (Blueprint $table) {
            $table->tenantKeys(outlet: true);
            $table->string('name', 60);
            $table->string('connection', 20);               // network | windows
            $table->string('address');                      // IP address, or Windows printer share name
            $table->unsignedSmallInteger('port')->default(9100);
            $table->unsignedTinyInteger('paper_width')->default(80); // mm: 80 or 58
            $table->boolean('prints_bills')->default(false);
            $table->json('station_ids')->nullable();        // KOTs of these stations print here
            $table->unsignedTinyInteger('copies')->default(1);
            $table->boolean('is_active')->default(true);
        });

        // "GST 5%" = CGST 2.5% + SGST 2.5%. Items point to a tax group.
        Schema::create('tax_groups', function (Blueprint $table) {
            $table->tenantKeys();
            $table->string('name', 60);
            $table->json('components');                     // [{"name":"CGST","rate":2.5},{"name":"SGST","rate":2.5}]
            $table->unsignedSmallInteger('sort_order')->default(0);
        });
    }

    public function down(): void
    {
        foreach (['tax_groups', 'printers', 'stations', 'dining_tables', 'areas'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
