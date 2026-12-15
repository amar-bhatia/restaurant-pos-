<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Transactional tables: orders, KOTs, payments, the trading day and cash movements.
 */
return new class extends Migration
{
    public function up(): void
    {
        // A trading day. Stays open past midnight until the day end is run.
        Schema::create('business_days', function (Blueprint $table) {
            $table->tenantKeys(outlet: true);
            $table->date('business_date');
            $table->timestamp('opened_at');
            $table->ulid('opened_by')->nullable();
            $table->decimal('opening_cash', 12, 2)->default(0);
            $table->timestamp('closed_at')->nullable();
            $table->ulid('closed_by')->nullable();
            $table->decimal('expected_cash', 12, 2)->nullable();
            $table->decimal('counted_cash', 12, 2)->nullable();
            $table->json('denominations')->nullable();
            $table->json('summary')->nullable();          // frozen Z-report figures
            $table->index(['outlet_id', 'business_date']);
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->tenantKeys(outlet: true);
            $table->ulid('business_day_id')->index();
            $table->date('business_date')->index();
            $table->unsignedInteger('order_no');           // daily running number / token
            $table->string('bill_no', 16)->nullable();     // assigned when the bill is printed (GST: max 16 chars)
            $table->unsignedInteger('bill_seq')->nullable();
            $table->string('order_type', 20);
            $table->string('status', 20)->index();         // open | billed | settled | cancelled
            $table->ulid('table_id')->nullable()->index();
            $table->ulid('area_id')->nullable();
            $table->unsignedSmallInteger('pax')->nullable();
            $table->string('customer_name', 100)->nullable();
            $table->string('customer_phone', 20)->nullable();
            $table->string('customer_address')->nullable();
            $table->string('customer_gstin', 15)->nullable();
            $table->text('notes')->nullable();
            $table->ulid('captain_id')->nullable();
            $table->ulid('created_by')->nullable();

            // Pricing snapshot and totals (recalculated whenever lines or discounts change).
            $table->boolean('prices_include_tax')->default(false);
            $table->string('discount_type', 10)->nullable();   // percent | amount
            $table->decimal('discount_value', 10, 2)->default(0);
            $table->string('discount_reason')->nullable();
            $table->decimal('service_charge_percent', 5, 2)->default(0);
            $table->decimal('sub_total', 12, 2)->default(0);
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->decimal('service_charge_amount', 12, 2)->default(0);
            $table->decimal('tax_total', 12, 2)->default(0);
            $table->json('tax_breakdown')->nullable();
            $table->decimal('round_off', 6, 2)->default(0);
            $table->decimal('grand_total', 12, 2)->default(0);
            $table->decimal('paid_total', 12, 2)->default(0);

            $table->timestamp('billed_at')->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->ulid('cancelled_by')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->index(['outlet_id', 'status']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->tenantKeys(outlet: true);
            $table->ulid('order_id')->index();
            $table->ulid('item_id');
            $table->ulid('variation_id')->nullable();
            $table->string('name', 200);                   // "Paneer Tikka (Half)", frozen at order time
            $table->string('food_type', 10)->default('veg');
            $table->decimal('quantity', 10, 3);
            $table->decimal('cancelled_quantity', 10, 3)->default(0);
            $table->decimal('unit_price', 10, 2);          // item price + add-ons, per unit
            $table->json('addons')->nullable();            // [{id, name, price}]
            $table->string('note')->nullable();            // "less spicy"
            $table->ulid('station_id')->nullable();
            $table->ulid('tax_group_id')->nullable();
            $table->json('taxes')->nullable();             // [{name, rate}] frozen at order time
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->boolean('is_complimentary')->default(false);
            $table->ulid('kot_id')->nullable()->index();   // null until sent to the kitchen
            $table->ulid('created_by')->nullable();
            // Calculated
            $table->decimal('line_total', 12, 2)->default(0);   // qty × unit price, before discounts
            $table->decimal('taxable_amount', 12, 2)->default(0);
            $table->decimal('tax_amount', 12, 2)->default(0);
        });

        Schema::create('kots', function (Blueprint $table) {
            $table->tenantKeys(outlet: true);
            $table->ulid('order_id')->index();
            $table->unsignedInteger('kot_no');             // daily running number
            $table->string('type', 10)->default('new');    // new | cancel
            $table->ulid('station_id')->nullable();
            $table->json('lines');                         // [{name, quantity, note, addons}]
            $table->string('reason')->nullable();          // for cancellations
            $table->string('status', 20)->default('pending'); // pending | preparing | ready | served (KDS)
            $table->ulid('created_by')->nullable();
            $table->timestamp('printed_at')->nullable();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->tenantKeys(outlet: true);
            $table->ulid('order_id')->index();
            $table->date('business_date')->index();
            $table->string('method', 20);                  // cash | card | upi | wallet | due | other
            $table->decimal('amount', 12, 2);
            $table->decimal('tendered', 12, 2)->nullable(); // cash handed over; change = tendered - amount
            $table->string('reference', 100)->nullable();   // card / UPI transaction id
            $table->ulid('created_by')->nullable();
        });

        Schema::create('cash_entries', function (Blueprint $table) {
            $table->tenantKeys(outlet: true);
            $table->ulid('business_day_id')->index();
            $table->string('type', 10);                    // in | out | expense
            $table->decimal('amount', 12, 2);
            $table->string('reason');
            $table->ulid('created_by')->nullable();
        });

        // Items marked out of stock at this outlet today.
        Schema::create('item_outlet_status', function (Blueprint $table) {
            $table->tenantKeys(outlet: true);
            $table->ulid('item_id');
            $table->boolean('out_of_stock')->default(true);
            $table->unique(['outlet_id', 'item_id']);
        });

        // Running numbers (bill, KOT, order) per outlet.
        Schema::create('number_sequences', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->unsignedInteger('value')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['number_sequences', 'item_outlet_status', 'cash_entries', 'payments', 'kots', 'order_items', 'orders', 'business_days'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
