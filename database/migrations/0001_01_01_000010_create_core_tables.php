<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Core tables shared by every module.
 *
 * Tenant tables carry: ULID id, tenant_id, (outlet_id), timestamps, soft deletes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('legal_name')->nullable();
            $table->string('gstin', 15)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email')->nullable();
            $table->json('settings')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('outlets', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('tenant_id')->index();
            $table->string('name');
            $table->string('code', 20);                    // short code used in bill numbers
            $table->string('address')->nullable();
            $table->string('city')->nullable();
            $table->string('state_code', 2)->nullable();   // GST state code, e.g. 27 = Maharashtra
            $table->string('pincode', 10)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('gstin', 15)->nullable();
            $table->string('fssai', 20)->nullable();
            $table->string('timezone')->default('Asia/Kolkata');
            $table->json('settings')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['tenant_id', 'code']);
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('tenant_id')->nullable()->index();
            $table->string('name');
            $table->json('permissions');                   // list of permission keys from config/permissions.php
            $table->boolean('is_system')->default(false);  // built-in roles can't be deleted
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['tenant_id', 'name']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('tenant_id')->nullable()->index();
            $table->ulid('outlet_id')->nullable()->index();
            $table->ulid('user_id')->nullable()->index();
            $table->string('event', 80)->index();          // e.g. bill.cancelled, kot.modified
            $table->nullableUlidMorphs('subject');
            $table->string('reason')->nullable();
            $table->json('properties')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('outlets');
        Schema::dropIfExists('tenants');
    }
};
