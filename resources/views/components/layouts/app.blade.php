@props(['title' => null, 'help' => null])
@php
    $nav = [
        ['section' => null, 'items' => [
            ['Dashboard', 'dashboard', 'bi-speedometer2', null],
        ]],
        ['section' => 'Billing', 'items' => [
            ['Billing screen', 'pos.index', 'bi-display', 'billing.create'],
            ['Orders', 'billing.orders.index', 'bi-receipt', 'billing.create'],
            ['Day end & cash', 'billing.day.index', 'bi-cash-stack', 'cash.shift'],
        ]],
        ['section' => 'Menu', 'items' => [
            ['Items', 'menu.items.index', 'bi-journal-text', 'menu.view'],
            ['Categories', 'menu.categories.index', 'bi-folder2', 'menu.view'],
            ['Add-ons', 'menu.addon-groups.index', 'bi-plus-square', 'menu.view'],
            ['Taxes', 'setup.tax-groups.index', 'bi-percent', 'menu.manage'],
            ['Import / Export', 'menu.import.show', 'bi-file-earmark-spreadsheet', 'menu.manage'],
        ]],
        ['section' => 'Outlet setup', 'items' => [
            ['Outlet details', 'setup.outlet.edit', 'bi-shop', 'settings.manage'],
            ['Areas & tables', 'setup.areas.index', 'bi-grid-3x3-gap', 'settings.manage'],
            ['Kitchen stations', 'setup.stations.index', 'bi-fire', 'settings.manage'],
            ['Printers', 'setup.printers.index', 'bi-printer', 'settings.manage'],
        ]],
        ['section' => 'People', 'items' => [
            ['Staff', 'setup.staff.index', 'bi-people', 'staff.manage'],
            ['Roles', 'setup.roles.index', 'bi-shield-check', 'staff.manage'],
        ]],
    ];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ? $title.' · ' : '' }}{{ config('app.name') }}</title>
    @include('partials.pwa-head')
    @vite('resources/js/app.js')
</head>
<body x-data="{ sidebar: false }">
<nav class="pos-sidebar" :class="{ show: sidebar }">
    <a href="{{ route('dashboard') }}" class="brand"><i class="bi bi-receipt-cutoff me-1"></i> {{ config('app.name') }}</a>
    @foreach ($nav as $group)
        @php $visible = collect($group['items'])->filter(fn ($i) => $i[3] === null || auth()->user()->can($i[3])); @endphp
        @continue($visible->isEmpty())
        @if ($group['section'])
            <div class="nav-section">{{ $group['section'] }}</div>
        @endif
        @foreach ($visible as [$label, $route, $icon])
            @php $base = \Illuminate\Support\Str::beforeLast($route, '.'); @endphp
            <a href="{{ route($route) }}" class="nav-link {{ request()->routeIs($route, $base.'.*') ? 'active' : '' }}">
                <i class="bi {{ $icon }}"></i> {{ $label }}
            </a>
        @endforeach
    @endforeach
</nav>

<div class="pos-main">
    <header class="pos-topbar d-flex align-items-center px-3 gap-3">
        <button class="btn btn-sm btn-light d-lg-none" @click="sidebar = !sidebar"><i class="bi bi-list"></i></button>
        <div class="fw-semibold">
            <i class="bi bi-shop text-secondary"></i> {{ $currentOutlet?->name ?? 'No outlet' }}
            @if ($currentTenant)
                <span class="text-secondary fw-normal">· {{ $currentTenant->name }}</span>
            @endif
        </div>
        @if ($switchableOutlets->count() > 1)
            <form method="POST" action="{{ route('outlet.switch') }}" class="ms-2">
                @csrf
                <select name="outlet_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    @foreach ($switchableOutlets as $o)
                        <option value="{{ $o->id }}" @selected($o->id === $currentOutlet?->id)>{{ $o->name }}</option>
                    @endforeach
                </select>
            </form>
        @endif
        <div class="ms-auto d-flex align-items-center gap-3">
            <a href="{{ route('help') }}{{ $help ? '#'.$help : '' }}" class="btn btn-sm btn-outline-secondary" title="User manual"><i class="bi bi-question-circle"></i> Help</a>
            <div class="dropdown">
                <button class="btn btn-sm btn-light dropdown-toggle" data-bs-toggle="dropdown">
                    <i class="bi bi-person-circle"></i> {{ auth()->user()->name }}
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><span class="dropdown-item-text small text-secondary">{{ auth()->user()->role?->name }}</span></li>
                    <li>
                        <form method="POST" action="{{ route('logout') }}">@csrf
                            <button class="dropdown-item"><i class="bi bi-box-arrow-right"></i> Log out</button>
                        </form>
                    </li>
                </ul>
            </div>
        </div>
    </header>

    <main class="p-3 p-lg-4">
        @foreach (['success' => 'success', 'error' => 'danger', 'warning' => 'warning'] as $key => $style)
            @if (session($key))
                <div class="alert alert-{{ $style }} alert-dismissible fade show py-2">
                    {{ session($key) }}
                    <button type="button" class="btn-close btn-sm" data-bs-dismiss="alert"></button>
                </div>
            @endif
        @endforeach
        @if ($errors->any() && ! ($hideErrorSummary ?? false))
            <div class="alert alert-danger py-2">
                <i class="bi bi-exclamation-triangle"></i> Please fix the highlighted fields.
            </div>
        @endif

        {{ $slot }}
    </main>
</div>
@stack('scripts')
</body>
</html>
