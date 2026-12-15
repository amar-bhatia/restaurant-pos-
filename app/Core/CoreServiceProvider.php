<?php

namespace App\Core;

use App\Core\Models\AuditLog;
use App\Core\Models\Outlet;
use App\Core\Models\Role;
use App\Core\Models\Tenant;
use App\Core\Support\CurrentContext;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class CoreServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(CurrentContext::class);

        /*
         * $table->tenantKeys(outlet: true) adds the columns every tenant table needs:
         * ULID id, tenant_id, (outlet_id), timestamps, soft deletes.
         */
        Blueprint::macro('tenantKeys', function (bool $outlet = false) {
            /** @var Blueprint $this */
            $this->ulid('id')->primary();
            $this->ulid('tenant_id')->index();
            if ($outlet) {
                $this->ulid('outlet_id')->index();
            }
            $this->timestamps();
            $this->softDeletes();
        });
    }

    public function boot(): void
    {
        // Short type names in polymorphic columns (audit log subjects). Modules add theirs the same way.
        Relation::morphMap([
            'tenant' => Tenant::class,
            'outlet' => Outlet::class,
            'user' => User::class,
            'role' => Role::class,
            'audit_log' => AuditLog::class,
        ]);

        // Permission keys from config/permissions.php work with Gate, @can and the `can:` middleware.
        Gate::before(function ($user, string $ability) {
            if ($user instanceof User && str_contains($ability, '.')) {
                return $user->hasPermission($ability) ?: null;
            }

            return null;
        });

        if ($this->app->runningInConsole()) {
            $this->commands([
                Console\InstallCommand::class,
                Console\ProvisionCommand::class,
            ]);
        }
    }
}
