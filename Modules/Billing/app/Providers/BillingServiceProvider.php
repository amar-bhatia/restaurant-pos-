<?php

namespace Modules\Billing\Providers;

use Illuminate\Database\Eloquent\Relations\Relation;
use Modules\Billing\Models\BusinessDay;
use Modules\Billing\Models\CashEntry;
use Modules\Billing\Models\ItemOutletStatus;
use Modules\Billing\Models\Kot;
use Modules\Billing\Models\Order;
use Modules\Billing\Models\OrderItem;
use Modules\Billing\Models\Payment;
use Modules\Billing\Printing\TicketSpool;
use Nwidart\Modules\Support\ModuleServiceProvider;

class BillingServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Billing';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'billing';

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
     * Each one is registered as "module:billing:{key}".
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
    public function register(): void
    {
        parent::register();

        // One spool per request: billing code adds tickets, the controller prints them after commit.
        $this->app->scoped(TicketSpool::class);
    }

    public function boot(): void
    {
        parent::boot();

        Relation::morphMap([
            'business_day' => BusinessDay::class,
            'order' => Order::class,
            'order_item' => OrderItem::class,
            'kot' => Kot::class,
            'payment' => Payment::class,
            'cash_entry' => CashEntry::class,
            'item_outlet_status' => ItemOutletStatus::class,
        ]);
    }
}
