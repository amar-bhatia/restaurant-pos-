<?php

namespace Modules\Menu\Providers;

use Illuminate\Database\Eloquent\Relations\Relation;
use Modules\Menu\Models\Addon;
use Modules\Menu\Models\AddonGroup;
use Modules\Menu\Models\Category;
use Modules\Menu\Models\Item;
use Modules\Menu\Models\ItemAddonGroup;
use Modules\Menu\Models\ItemPrice;
use Modules\Menu\Models\ItemVariation;
use Nwidart\Modules\Support\ModuleServiceProvider;

class MenuServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Menu';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'menu';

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
     * Each one is registered as "module:menu:{key}".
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
            'menu_category' => Category::class,
            'menu_item' => Item::class,
            'item_variation' => ItemVariation::class,
            'addon_group' => AddonGroup::class,
            'addon' => Addon::class,
            'item_addon_group' => ItemAddonGroup::class,
            'item_price' => ItemPrice::class,
        ]);
    }
}
