<?php

namespace Modules\Setup\Providers;

use App\Core\Tenancy\TenantProvisioner;
use Illuminate\Database\Eloquent\Relations\Relation;
use Modules\Setup\Models\Area;
use Modules\Setup\Models\DiningTable;
use Modules\Setup\Models\Printer;
use Modules\Setup\Models\Station;
use Modules\Setup\Models\TaxGroup;
use Nwidart\Modules\Support\ModuleServiceProvider;

class SetupServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Setup';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'setup';

    /**
     * Command classes to register.
     *
     * @var string[]
     */
    // protected array $commands = [];

    /**
     * Provider classes to register.
     *
     * @var string[]
     */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    /**
     * Health indicators to register with nwidart/laravel-actuator.
     * Each one is registered as "module:setup:{key}".
     *
     * @var array<string, class-string|array{0: class-string, 1?: array<string, mixed>}>
     */
    // protected array $healthIndicators = [];

    /**
     * Define module schedules.
     *
     * @param  $schedule
     */
    // protected function configureSchedules(Schedule $schedule): void
    // {
    //     $schedule->command('inspire')->hourly();
    // }

    public function boot(): void
    {
        parent::boot();

        Relation::morphMap([
            'area' => Area::class,
            'dining_table' => DiningTable::class,
            'station' => Station::class,
            'printer' => Printer::class,
            'tax_group' => TaxGroup::class,
        ]);

        TenantProvisioner::register(function () {
            foreach (TaxGroup::defaults() as $i => $group) {
                TaxGroup::firstOrCreate(['name' => $group['name']], ['components' => $group['components'], 'sort_order' => $i]);
            }
            foreach (['Kitchen', 'Bar'] as $i => $name) {
                Station::firstOrCreate(['name' => $name], ['sort_order' => $i]);
            }
        });
    }
}
