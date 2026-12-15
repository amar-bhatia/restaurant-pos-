<?php

namespace App\Http\Controllers;

use App\Core\Database\DefaultRoles;
use Illuminate\View\View;

/** The built-in user manual (open to every signed-in user). */
class HelpController extends Controller
{
    public function __invoke(): View
    {
        // "Who can do what" is worked out from the built-in roles, so the manual cannot drift from the app.
        $abilities = [
            'Take orders and send KOTs' => 'kot.create',
            'Print bills and take payment' => 'billing.settle',
            'Give discounts' => 'billing.discount',
            'Give discounts above the limit' => 'billing.discount_unlimited',
            'Mark items complimentary' => 'billing.complimentary',
            'Cancel items already in the kitchen' => 'kot.cancel',
            'Cancel a bill' => 'billing.cancel',
            'Reopen a printed bill' => 'billing.modify_printed',
            'Move and merge tables' => 'tables.manage',
            'Cash in / out and shifts' => 'cash.inout',
            'Run the day end' => 'cash.day_end',
            'Change the menu and taxes' => 'menu.manage',
            'Outlet settings, printers, tables' => 'settings.manage',
            'Manage staff and roles' => 'staff.manage',
        ];

        $roles = collect(array_keys(DefaultRoles::ROLES))->mapWithKeys(fn ($name) => [$name => DefaultRoles::permissionsFor($name)]);

        return view('help.index', [
            'abilities' => $abilities,
            'matrix' => $roles->map(fn ($granted) => collect($abilities)->map(fn ($key) => in_array('*', $granted, true) || in_array($key, $granted, true))->all()),
        ]);
    }
}
