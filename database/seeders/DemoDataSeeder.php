<?php

namespace Database\Seeders;

use App\Core\Models\Outlet;
use App\Core\Models\Role;
use App\Core\Models\Tenant;
use App\Core\Support\CurrentContext;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Modules\Billing\Models\CashEntry;
use Modules\Billing\Models\Order;
use Modules\Billing\Services\BusinessDayService;
use Modules\Billing\Services\OrderService;
use Modules\Menu\Models\Addon;
use Modules\Menu\Models\AddonGroup;
use Modules\Menu\Models\Category;
use Modules\Menu\Models\Item;
use Modules\Menu\Models\ItemPrice;
use Modules\Menu\Support\ItemSaver;
use Modules\Setup\Models\Area;
use Modules\Setup\Models\DiningTable;
use Modules\Setup\Models\Printer;
use Modules\Setup\Models\Station;
use Modules\Setup\Models\TaxGroup;

/**
 * A realistic demo restaurant: "Spice Route", with a menu, tables, staff, a closed day and a busy
 * "today". Used for the manual's screenshots and for trying the app out.
 *
 *   php artisan db:seed --class=DemoDataSeeder
 *
 * Sign in as asha / demo1234 (owner). Also ravi (captain), meera (cashier), imran (manager).
 * Adds a second restaurant if one already exists, so run it on a scratch database.
 */
class DemoDataSeeder extends Seeder
{
    protected OrderService $orders;

    protected User $owner;

    protected User $captain;

    protected User $cashier;

    /** @var array<string, Item> */
    protected array $items = [];

    public function run(): void
    {
        Artisan::call('pos:install', [
            '--restaurant' => 'Spice Route', '--outlet' => 'Spice Route Bandra', '--code' => 'SRB',
            '--owner' => 'Asha Mehta', '--email' => 'asha@spiceroute.example', '--password' => 'demo1234', '--pin' => '1234',
        ]);

        $tenant = Tenant::where('name', 'Spice Route')->latest()->firstOrFail();
        $outlet = Outlet::where('tenant_id', $tenant->id)->firstOrFail();
        app(CurrentContext::class)->set($tenant->id, $outlet->id);

        $outlet->update([
            'address' => '14 Hill Road, Bandra West', 'city' => 'Mumbai', 'pincode' => '400050', 'state_code' => '27',
            'phone' => '022 2640 1234', 'gstin' => '27ABCDE1234F1Z5', 'fssai' => '11520012345678',
            'settings' => ['bill_footer' => 'Thank you! See you again.', 'bill_prefix' => 'SRB/', 'service_charge_percent' => 0,
                'service_charge_order_types' => ['dine_in'], 'round_off' => 'nearest', 'prices_include_tax' => false, 'max_discount_percent' => 10],
        ]);

        $this->owner = User::where('username', 'asha')->firstOrFail();
        $this->staff();
        $this->floor();
        $this->menu();

        $this->orders = app(OrderService::class);
        $this->yesterday();
        $this->today();
        $this->printers();
    }

    protected function staff(): void
    {
        $role = fn (string $name) => Role::where('name', $name)->value('id');
        foreach ([['Ravi Kumar', 'ravi', 'Captain', '98200 11111'], ['Meera Shah', 'meera', 'Cashier', '98200 22222'],
            ['Imran Qureshi', 'imran', 'Manager', '98200 33333'], ['Suresh Naik', 'suresh', 'Kitchen', null]] as [$name, $username, $roleName, $phone]) {
            $user = User::create(['name' => $name, 'username' => $username, 'phone' => $phone, 'password' => 'demo1234', 'role_id' => $role($roleName),
                'outlet_id' => $roleName === 'Manager' ? null : Outlet::value('id')]);
            if ($username === 'ravi') {
                $this->captain = $user;
            } elseif ($username === 'meera') {
                $this->cashier = $user;
            }
        }
    }

    protected function floor(): void
    {
        $tandoor = Station::create(['name' => 'Tandoor', 'sort_order' => 2]);

        foreach ([['Main Hall', 'T', 8, 4], ['AC Hall', 'A', 4, 4], ['Garden', 'G', 4, 6]] as $i => [$name, $prefix, $count, $seats]) {
            $area = Area::create(['name' => $name, 'sort_order' => $i]);
            foreach (range(1, $count) as $n) {
                DiningTable::create(['area_id' => $area->id, 'name' => $prefix.$n, 'capacity' => $seats, 'sort_order' => $n]);
            }
        }
    }

    protected function menu(): void
    {
        $gst5 = TaxGroup::where('name', 'GST 5%')->value('id');
        $kitchen = Station::where('name', 'Kitchen')->value('id');
        $bar = Station::where('name', 'Bar')->value('id');
        $tandoor = Station::where('name', 'Tandoor')->value('id');
        $saver = app(ItemSaver::class);

        $categories = [];
        foreach (['Starters', 'Tandoor', 'Main Course', 'Breads', 'Rice & Biryani', 'Desserts', 'Beverages'] as $i => $name) {
            $categories[$name] = Category::create(['name' => $name, 'sort_order' => $i]);
        }
        $categories['Mocktails'] = Category::create(['name' => 'Mocktails', 'parent_id' => $categories['Beverages']->id, 'sort_order' => 7]);

        $dips = AddonGroup::create(['name' => 'Choose your dip', 'min_select' => 0, 'max_select' => 1, 'sort_order' => 0]);
        foreach ([['Mint Chutney', 15], ['Garlic Mayo', 25], ['Schezwan Sauce', 25]] as $i => [$name, $price]) {
            Addon::create(['addon_group_id' => $dips->id, 'name' => $name, 'price' => $price, 'food_type' => 'veg', 'sort_order' => $i]);
        }
        $extras = AddonGroup::create(['name' => 'Extras', 'min_select' => 0, 'max_select' => 0, 'sort_order' => 1]);
        foreach ([['Extra Butter', 20], ['Extra Cheese', 40]] as $i => [$name, $price]) {
            Addon::create(['addon_group_id' => $extras->id, 'name' => $name, 'price' => $price, 'food_type' => 'veg', 'sort_order' => $i]);
        }

        // code, name, category, type, price, station, variations, addon groups
        $menu = [
            ['PT', 'Paneer Tikka', 'Starters', 'veg', 180, $kitchen, [['Half', 180], ['Full', 320]], [$dips]],
            ['VSR', 'Veg Spring Roll', 'Starters', 'veg', 150, $kitchen, [], [$dips]],
            ['HBK', 'Hara Bhara Kebab', 'Starters', 'veg', 190, $kitchen, [], [$dips]],
            ['CCH', 'Chilli Chicken', 'Starters', 'non_veg', 240, $kitchen, [], []],
            ['TC', 'Tandoori Chicken', 'Tandoor', 'non_veg', 280, $tandoor, [['Half', 280], ['Full', 520]], []],
            ['CT', 'Chicken Tikka', 'Tandoor', 'non_veg', 260, $tandoor, [], [$dips]],
            ['DM', 'Dal Makhani', 'Main Course', 'veg', 220, $kitchen, [], []],
            ['BC', 'Butter Chicken', 'Main Course', 'non_veg', 260, $kitchen, [['Half', 260], ['Full', 420]], []],
            ['PBM', 'Paneer Butter Masala', 'Main Course', 'veg', 280, $kitchen, [], []],
            ['VK', 'Veg Kolhapuri', 'Main Course', 'veg', 240, $kitchen, [], []],
            ['MRJ', 'Mutton Rogan Josh', 'Main Course', 'non_veg', 380, $kitchen, [], []],
            ['BN', 'Butter Naan', 'Breads', 'veg', 55, $tandoor, [], [$extras]],
            ['GN', 'Garlic Naan', 'Breads', 'veg', 65, $tandoor, [], [$extras]],
            ['TR', 'Tandoori Roti', 'Breads', 'veg', 30, $tandoor, [], []],
            ['LP', 'Laccha Paratha', 'Breads', 'veg', 60, $tandoor, [], []],
            ['JR', 'Jeera Rice', 'Rice & Biryani', 'veg', 140, $kitchen, [], []],
            ['VB', 'Veg Biryani', 'Rice & Biryani', 'veg', 220, $kitchen, [], []],
            ['CB', 'Chicken Biryani', 'Rice & Biryani', 'non_veg', 240, $kitchen, [['Half', 240], ['Full', 380]], []],
            ['GJ', 'Gulab Jamun', 'Desserts', 'veg', 90, $kitchen, [], []],
            ['BIC', 'Brownie with Ice Cream', 'Desserts', 'egg', 180, $kitchen, [], []],
            ['FLS', 'Fresh Lime Soda', 'Beverages', 'veg', 90, $bar, [], []],
            ['CC', 'Cold Coffee', 'Beverages', 'veg', 140, $bar, [], []],
            ['ML', 'Mango Lassi', 'Beverages', 'veg', 110, $bar, [], []],
            ['VM', 'Virgin Mojito', 'Mocktails', 'veg', 180, $bar, [], []],
            ['BL', 'Blue Lagoon', 'Mocktails', 'veg', 190, $bar, [], []],
        ];

        foreach ($menu as $i => [$code, $name, $category, $type, $price, $station, $variations, $groups]) {
            $this->items[$code] = $saver->save(new Item, [
                'name' => $name, 'short_code' => $code, 'category_id' => $categories[$category]->id, 'food_type' => $type,
                'price' => $variations ? min(array_column($variations, 1)) : $price, 'tax_group_id' => $gst5, 'station_id' => $station,
                'hsn_code' => '996331', 'sort_order' => $i,
                'variations' => array_map(fn ($v) => ['name' => $v[0], 'price' => $v[1]], $variations),
                'addon_group_ids' => array_map(fn ($g) => $g->id, $groups),
            ]);
        }

        // Cold coffee costs a little more in the AC Hall.
        $ac = Area::where('name', 'AC Hall')->first();
        ItemPrice::create(['item_id' => $this->items['CC']->id, 'area_id' => $ac->id, 'outlet_id' => $ac->outlet_id, 'price' => 160]);
    }

    protected function yesterday(): void
    {
        Carbon::setTestNow(now('Asia/Kolkata')->subDay()->setTime(13, 5));   // the outlet's own timezone

        $this->settle($this->table('T1'), [['PT', 'Full', 1], ['BC', 'Full', 1], ['BN', null, 4], ['FLS', null, 2]], 'cash', $this->cashier);
        $this->settle($this->table('T3'), [['CB', 'Full', 2], ['ML', null, 2]], 'upi', $this->captain);
        $this->settle($this->table('A2'), [['HBK', null, 1], ['DM', null, 1], ['PBM', null, 1], ['GN', null, 3], ['CC', null, 2]], 'card', $this->cashier);

        Carbon::setTestNow(now()->setTime(20, 40));
        $this->settle($this->table('T2'), [['TC', 'Full', 1], ['VB', null, 1], ['TR', null, 4], ['BL', null, 2]], 'cash', $this->cashier);
        $this->settle(null, [['BC', 'Half', 1], ['BN', null, 2]], 'upi', $this->cashier, 'pickup');
        $this->settle($this->table('G1'), [['MRJ', null, 1], ['JR', null, 2], ['LP', null, 4], ['GJ', null, 3]], 'cash', $this->cashier);

        $days = app(BusinessDayService::class);
        $day = $days->open();
        $day->update(['opening_cash' => 2000]);
        CashEntry::create(['business_day_id' => $day->id, 'type' => 'expense', 'amount' => 350, 'reason' => 'Milk and curd']);
        CashEntry::create(['business_day_id' => $day->id, 'type' => 'in', 'amount' => 500, 'reason' => 'Change float from owner']);
        $days->close($day, [500 => 4, 200 => 3, 100 => 2, 50 => 3, 20 => 1], $this->owner, 'Day closed on time.');

        Carbon::setTestNow();
    }

    protected function today(): void
    {
        $days = app(BusinessDayService::class);
        $days->current($this->owner)->update(['opening_cash' => 2000]);

        // Finished orders
        $this->settle($this->table('T4'), [['PT', 'Half', 1], ['DM', null, 1], ['BN', null, 3], ['FLS', null, 2]], 'cash', $this->cashier);
        $this->settle($this->table('A1'), [['CT', null, 1], ['BC', 'Full', 1], ['GN', null, 4], ['CC', null, 2]], 'upi', $this->cashier);
        $this->settle(null, [['VB', null, 2], ['GJ', null, 2]], 'card', $this->cashier, 'pickup', ['customer_name' => 'Priya Nair', 'customer_phone' => '98765 43210']);

        $discounted = $this->settle($this->table('G2'), [['MRJ', null, 1], ['PBM', null, 1], ['TR', null, 6], ['ML', null, 4]], 'cash', $this->cashier, 'dine_in', [], function (Order $order) {
            $this->orders->applyDiscount($order, 'percent', 10, 'Regular customer', $this->owner);
        });

        $cancelled = $this->start($this->table('T7'), [['CCH', null, 1], ['VM', null, 2]], $this->captain);
        $this->orders->sendKot($cancelled, $this->captain);
        $this->orders->cancel($cancelled, 'Guests left before ordering more', $this->owner);

        // Still running
        $a = $this->start($this->table('T2'), [['PT', 'Full', 1, ['Garlic Mayo']], ['HBK', null, 1], ['FLS', null, 3]], $this->captain, 4);
        $this->orders->sendKot($a, $this->captain);

        $b = $this->start($this->table('T5'), [['BC', 'Full', 1], ['PBM', null, 1], ['GN', null, 3], ['JR', null, 1]], $this->captain, 3);
        $this->orders->sendKot($b, $this->captain);
        $this->orders->bill($b, $this->cashier);

        $c = $this->start($this->table('A3'), [['TC', 'Half', 1], ['CT', null, 1], ['VM', null, 2]], $this->captain, 2);
        $this->orders->sendKot($c, $this->captain);

        $d = $this->orders->open(['order_type' => 'delivery', 'customer_name' => 'Rahul Verma', 'customer_phone' => '99887 76655', 'customer_address' => 'B-204, Sea View Apartments, Carter Road'], $this->cashier);
        $this->orders->addLines($d, $this->lines([['CB', 'Full', 2], ['GJ', null, 2]]), $this->cashier);
        $this->orders->sendKot($d, $this->cashier);
    }

    protected function printers(): void
    {
        $kitchen = Station::whereIn('name', ['Kitchen', 'Tandoor'])->pluck('id')->all();
        $bar = Station::where('name', 'Bar')->value('id');

        Printer::create(['name' => 'Kitchen', 'connection' => 'network', 'address' => '192.168.1.51', 'paper_width' => 80, 'station_ids' => $kitchen]);
        Printer::create(['name' => 'Bar', 'connection' => 'network', 'address' => '192.168.1.52', 'paper_width' => 58, 'station_ids' => [$bar]]);
        Printer::create(['name' => 'Counter (bills)', 'connection' => 'network', 'address' => '192.168.1.50', 'paper_width' => 80, 'prints_bills' => true]);
    }

    // ---- helpers ----

    protected function table(string $name): DiningTable
    {
        return DiningTable::where('name', $name)->firstOrFail();
    }

    /** @param list<array{0: string, 1: ?string, 2: int|float, 3?: list<string>}> $spec  code, variation, quantity, add-on names */
    protected function lines(array $spec): array
    {
        return array_map(function (array $row) {
            $item = $this->items[$row[0]]->load(['variations', 'addonGroupLinks.addonGroup.addons']);
            $addons = $item->addonGroupLinks->flatMap(fn ($link) => $link->addonGroup->addons)->whereIn('name', $row[3] ?? [])->pluck('id')->all();

            return [
                'item_id' => $item->id,
                'variation_id' => $row[1] ? $item->variations->firstWhere('name', $row[1])->id : null,
                'quantity' => $row[2],
                'addon_ids' => $addons,
            ];
        }, $spec);
    }

    protected function start(?DiningTable $table, array $spec, User $user, ?int $pax = null, string $type = 'dine_in', array $details = []): Order
    {
        $order = $this->orders->open(['order_type' => $type, 'table_id' => $table?->id, 'pax' => $pax ?? ($table ? 2 : null)] + $details, $user);
        $this->orders->addLines($order, $this->lines($spec), $user);

        return $order;
    }

    protected function settle(?DiningTable $table, array $spec, string $method, User $user, string $type = 'dine_in', array $details = [], ?callable $before = null): Order
    {
        $order = $this->start($table, $spec, $user, null, $type, $details);
        $this->orders->sendKot($order, $user);
        $before?->__invoke($order);
        $this->orders->bill($order, $user);
        $order->refresh();
        $this->orders->settle($order, [['method' => $method, 'amount' => (float) $order->balanceDue(), 'reference' => $method === 'upi' ? 'UPI'.random_int(100000, 999999) : null]], $user);

        return $order->refresh();
    }
}
