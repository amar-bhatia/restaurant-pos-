<?php

namespace App\Http\Controllers;

use Illuminate\View\View;
use Modules\Menu\Models\Category;
use Modules\Menu\Models\Item;
use Modules\Setup\Models\Area;
use Modules\Setup\Models\DiningTable;
use Modules\Setup\Models\Printer;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        // Sales figures arrive with billing (milestone 3). For now: setup progress.
        $steps = [
            ['Add menu categories', Category::count(), 'menu.categories.index'],
            ['Add menu items', Item::count(), 'menu.items.index'],
            ['Create areas', Area::forOutlet()->count(), 'setup.areas.index'],
            ['Add tables', DiningTable::forOutlet()->count(), 'setup.areas.index'],
            ['Connect printers', Printer::forOutlet()->count(), 'setup.printers.index'],
        ];

        return view('dashboard', compact('steps'));
    }
}
