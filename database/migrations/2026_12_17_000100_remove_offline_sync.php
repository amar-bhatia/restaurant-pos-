<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The app used to replicate between outlet servers and a cloud server. It now runs as one server,
 * so the sync bookkeeping goes. Safe on fresh installs (nothing to drop) and keeps all data.
 */
return new class extends Migration
{
    protected array $tables = [
        'users', 'tenants', 'outlets', 'roles', 'audit_logs',
        'areas', 'dining_tables', 'stations', 'printers', 'tax_groups',
        'menu_categories', 'menu_items', 'item_variations', 'addon_groups', 'addons', 'item_addon_groups', 'item_prices',
        'business_days', 'orders', 'order_items', 'kots', 'payments', 'cash_entries', 'item_outlet_status',
    ];

    public function up(): void
    {
        Schema::dropIfExists('sync_journal');
        Schema::dropIfExists('local_state');

        foreach ($this->tables as $name) {
            if (Schema::hasColumn($name, 'sync_version')) {
                Schema::table($name, fn (Blueprint $table) => $table->dropColumn('sync_version'));
            }
        }

        // Outlet device tokens were only used for syncing.
        if (Schema::hasTable('personal_access_tokens')) {
            DB::table('personal_access_tokens')->where('tokenable_type', 'outlet')->delete();
        }
    }

    public function down(): void
    {
        // One-way: the sync engine no longer exists.
    }
};
