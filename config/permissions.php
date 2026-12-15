<?php

/*
| Permission keys grouped the way the role editor shows them. Roles store a flat list of keys;
| "*" grants everything. Check with Gate / @can / ->can('billing.discount').
*/
return [
    'Billing' => [
        'billing.create' => 'Create orders and bills',
        'billing.settle' => 'Settle bills (take payment)',
        'billing.discount' => 'Give discounts',
        'billing.discount_unlimited' => 'Give discounts above the limit',
        'billing.complimentary' => 'Mark items complimentary',
        'billing.modify_printed' => 'Modify a printed bill',
        'billing.cancel' => 'Cancel bills',
        'billing.reprint' => 'Reprint bills',
        'billing.due' => 'Settle as due / credit',
    ],
    'KOT & Kitchen' => [
        'kot.create' => 'Send KOTs',
        'kot.cancel' => 'Cancel or reduce KOT items',
        'kds.view' => 'Use the kitchen display',
    ],
    'Tables' => [
        'tables.manage' => 'Move, merge and transfer tables',
        'reservations.manage' => 'Manage reservations',
    ],
    'Cash' => [
        'cash.shift' => 'Open / close shift',
        'cash.inout' => 'Cash in / cash out / expenses',
        'cash.day_end' => 'Run day end',
    ],
    'Menu' => [
        'menu.view' => 'View menu',
        'menu.manage' => 'Edit menu, prices and taxes',
        'menu.availability' => 'Mark items in / out of stock',
    ],
    'Inventory' => [
        'inventory.view' => 'View stock',
        'inventory.manage' => 'Purchases, transfers, wastage, stock counts',
    ],
    'Customers' => [
        'customers.view' => 'View customers',
        'customers.manage' => 'Edit customers, loyalty and campaigns',
    ],
    'Online orders' => [
        'online.manage' => 'Accept / reject online orders',
    ],
    'Reports' => [
        'reports.view' => 'View reports',
        'reports.export' => 'Export reports',
    ],
    'Settings' => [
        'settings.manage' => 'Outlet settings, printers, areas, tables',
        'staff.manage' => 'Manage staff and roles',
    ],
];
