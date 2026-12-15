<?php

namespace App\Core\Console;

use App\Core\Models\Tenant;
use App\Core\Tenancy\TenantProvisioner;
use App\Core\Tenancy\TenantScope;
use Illuminate\Console\Command;

class ProvisionCommand extends Command
{
    protected $signature = 'pos:provision {tenant? : Tenant slug; all restaurants when omitted}';

    protected $description = 'Add missing starter data (roles, tax groups, stations…) to existing restaurants';

    public function handle(): int
    {
        $tenants = Tenant::query()
            ->when($this->argument('tenant'), fn ($q, $slug) => $q->where('slug', $slug))
            ->get();

        foreach ($tenants as $tenant) {
            TenantProvisioner::provision($tenant, $tenant->outlets()->withoutGlobalScope(TenantScope::class)->first());
            $this->info("Provisioned {$tenant->name}.");
        }

        return self::SUCCESS;
    }
}
