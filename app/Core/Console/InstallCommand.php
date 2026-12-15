<?php

namespace App\Core\Console;

use App\Core\Models\Outlet;
use App\Core\Models\Role;
use App\Core\Models\Tenant;
use App\Core\Tenancy\TenantProvisioner;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * First-run setup: creates the restaurant (tenant), its first outlet, default roles and the owner login.
 * Run once per restaurant.
 */
class InstallCommand extends Command
{
    protected $signature = 'pos:install
        {--restaurant= : Restaurant / brand name}
        {--outlet= : First outlet name}
        {--code= : Short outlet code used in bill numbers}
        {--owner= : Owner name}
        {--email= : Owner email}
        {--password= : Owner password}
        {--pin= : Owner POS PIN}';

    protected $description = 'Create a restaurant, its first outlet and the owner account';

    public function handle(): int
    {
        $restaurant = $this->option('restaurant') ?? text('Restaurant name', required: true);
        $outletName = $this->option('outlet') ?? text('First outlet name', default: $restaurant);
        $code = strtoupper($this->option('code') ?? text('Outlet code (used in bill numbers)', default: Str::upper(Str::substr(Str::slug($outletName, ''), 0, 4))));
        $owner = $this->option('owner') ?? text('Owner name', required: true);
        $email = $this->option('email') ?? text('Owner email', required: true);
        $pass = $this->option('password') ?? password('Owner password', required: true);
        $pin = $this->option('pin') ?? text('Owner POS PIN (4–6 digits)', default: '1234');

        [$tenant, $outlet] = DB::transaction(function () use ($restaurant, $outletName, $code, $owner, $email, $pass, $pin) {
            $tenant = Tenant::create(['name' => $restaurant, 'slug' => $this->uniqueSlug($restaurant)]);
            $outlet = Outlet::create(['tenant_id' => $tenant->id, 'name' => $outletName, 'code' => $code]);

            TenantProvisioner::provision($tenant, $outlet);

            User::create([
                'tenant_id' => $tenant->id,
                'role_id' => Role::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('name', 'Owner')->value('id'),
                'name' => $owner,
                'email' => $email,
                'username' => Str::before($email, '@'),
                'password' => $pass,
                'pin' => $pin,
            ]);

            return [$tenant, $outlet];
        });

        $this->info("Created {$tenant->name} with outlet {$outlet->name} ({$outlet->code}).");

        return self::SUCCESS;
    }

    protected function uniqueSlug(string $name): string
    {
        $slug = $base = Str::slug($name);

        for ($i = 2; Tenant::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
