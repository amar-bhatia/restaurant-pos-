<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Captain · {{ $currentOutlet?->name }}</title>
    @include('partials.pwa-head')
    @vite('resources/js/app.js')
</head>
{{-- Waiters' phone screen. Same component and endpoints as the billing screen; only KOTs are sent from here. --}}
<body class="cap-body" x-data="posScreen({{ Js::from($screen) }})" x-cloak>

<header class="cap-bar d-flex align-items-center gap-2 px-3">
    <button class="btn btn-sm btn-outline-light" x-show="view === 'order'" @click="showFloor()"><i class="bi bi-chevron-left"></i></button>
    <div class="text-white fw-semibold text-truncate me-auto"
         x-text="view === 'order' ? (order ? order.label : 'Table ' + (draft?.table_name ?? '')) : '{{ $currentOutlet?->name }}'"></div>
    <div class="dropdown">
        <button class="btn btn-sm btn-outline-light" data-bs-toggle="dropdown"><i class="bi bi-person-circle"></i></button>
        <ul class="dropdown-menu dropdown-menu-end">
            <li><span class="dropdown-item-text small">{{ auth()->user()->name }}</span></li>
            @can('billing.settle')
                <li><a class="dropdown-item" href="{{ route('pos.index') }}"><i class="bi bi-display"></i> Billing screen</a></li>
            @endcan
            <li><a class="dropdown-item" href="{{ route('help') }}#captain" target="_blank"><i class="bi bi-question-circle"></i> Help</a></li>
            <li><form method="POST" action="{{ route('logout') }}">@csrf<button class="dropdown-item"><i class="bi bi-box-arrow-right"></i> Log out</button></form></li>
        </ul>
    </div>
</header>

{{-- Toasts --}}
<div class="position-fixed top-0 start-0 end-0 mt-5 px-3 d-flex flex-column gap-2" style="z-index: 2000">
    <template x-for="t in toasts" :key="t.id">
        <div class="alert py-2 px-3 shadow mb-0" :class="'alert-' + t.type" x-text="t.message"></div>
    </template>
</div>

{{-- ============ TABLES ============ --}}
<main x-show="view === 'floor'" class="cap-scroll p-3">
    <div class="d-flex gap-2 overflow-auto pb-2 mb-2">
        <button class="btn btn-sm text-nowrap" :class="!areaFilter ? 'btn-dark' : 'btn-outline-secondary'" @click="areaFilter = null">All</button>
        <template x-for="area in floor.areas" :key="area.id">
            <button class="btn btn-sm text-nowrap" :class="areaFilter === area.id ? 'btn-dark' : 'btn-outline-secondary'" @click="areaFilter = area.id" x-text="area.name"></button>
        </template>
    </div>
    <template x-if="!floor.areas.length">
        <p class="text-secondary text-center py-5">No tables set up yet. Ask a manager to add areas and tables.</p>
    </template>
    <template x-for="area in areas" :key="area.id">
        <section class="mb-3">
            <h6 class="text-secondary text-uppercase small fw-semibold mb-2" x-text="area.name"></h6>
            <div class="cap-tables">
                <template x-for="table in area.tables" :key="table.id">
                    <button class="pos-table cap-table" :class="table.status" @click="openTable(table, area)">
                        <span class="fw-bold fs-5" x-text="table.name"></span>
                        <span class="small" x-show="table.order_id" x-text="elapsed(table.since)"></span>
                        <span class="small text-secondary" x-show="!table.order_id"><i class="bi bi-people"></i> <span x-text="table.capacity"></span></span>
                    </button>
                </template>
            </div>
        </section>
    </template>
</main>

{{-- ============ ORDER ============ --}}
<main x-show="view === 'order'" class="cap-order">
    <div class="btn-group w-100 cap-tabs">
        <button class="btn rounded-0" :class="tab === 'menu' ? 'btn-primary' : 'btn-light'" @click="tab = 'menu'"><i class="bi bi-journal-text"></i> Menu</button>
        <button class="btn rounded-0" :class="tab === 'order' ? 'btn-primary' : 'btn-light'" @click="tab = 'order'">
            <i class="bi bi-basket"></i> Order <span class="badge text-bg-warning" x-show="newLines.length" x-text="newLines.reduce((s, l) => s + l.quantity, 0)"></span>
        </button>
    </div>

    {{-- Menu --}}
    <section x-show="tab === 'menu'" class="cap-scroll">
        <div class="p-2 bg-white border-bottom sticky-top">
            <input x-model="search" class="form-control" placeholder="Search item or short code" inputmode="search">
            <div class="d-flex gap-2 overflow-auto pt-2" x-show="!search">
                <template x-for="c in categories.filter(c => !c.parent_id)" :key="c.id">
                    <button class="btn btn-sm text-nowrap" :class="category === c.id ? 'btn-dark' : 'btn-outline-secondary'" @click="category = c.id" x-text="c.name"></button>
                </template>
            </div>
        </div>
        <div class="list-group list-group-flush">
            <template x-for="item in visibleItems" :key="item.id">
                <button class="list-group-item list-group-item-action d-flex align-items-center gap-2 py-3" :class="{ 'opacity-50': item.out_of_stock }" @click="tapItem(item)">
                    <span class="food-mark" :class="item.food_type"></span>
                    <span class="me-auto text-start">
                        <span class="d-block" x-text="item.name"></span>
                        <span class="small text-danger" x-show="item.out_of_stock">Out of stock</span>
                    </span>
                    <span class="small text-secondary text-nowrap" x-text="money(displayPrice(item))"></span>
                    <span class="btn btn-sm btn-outline-primary"><i class="bi bi-plus-lg"></i></span>
                </button>
            </template>
            <div x-show="!visibleItems.length" class="p-4 text-secondary text-center">No items here.</div>
        </div>
    </section>

    {{-- Order --}}
    <section x-show="tab === 'order'" class="cap-scroll">
        <button class="btn btn-light w-100 rounded-0 border-bottom text-start small" @click="modal = 'customer'">
            <i class="bi bi-people"></i> <span x-text="details.pax ? details.pax + ' guests' : 'Add guests / note'"></span>
            <span class="text-secondary" x-show="details.notes" x-text="' · ' + details.notes"></span>
        </button>

        <template x-if="sentLines.length">
            <div class="px-3 pt-3 small text-secondary text-uppercase fw-semibold">In the kitchen</div>
        </template>
        <template x-for="line in sentLines" :key="line.id">
            <div class="pos-line d-flex gap-2" :class="{ 'text-decoration-line-through text-secondary': line.active_quantity <= 0 }">
                <span class="food-mark mt-1" :class="line.food_type"></span>
                <div class="me-auto">
                    <div x-text="line.name"></div>
                    <div class="small text-secondary" x-show="line.addons.length" x-text="'+ ' + line.addons.map(a => a.name).join(', ')"></div>
                    <div class="small text-warning-emphasis" x-show="line.note" x-text="'» ' + line.note"></div>
                </div>
                <span class="fw-semibold" x-text="'× ' + qty(line.active_quantity)"></span>
            </div>
        </template>

        <template x-if="newLines.length">
            <div class="px-3 pt-3 small text-secondary text-uppercase fw-semibold">New: not sent yet</div>
        </template>
        <template x-for="line in newLines" :key="line.key">
            <div class="pos-line new">
                <div class="d-flex gap-2 align-items-center">
                    <span class="food-mark" :class="line.food_type"></span>
                    <div class="me-auto">
                        <div x-text="line.name"></div>
                        <div class="small text-secondary" x-show="line.addons.length" x-text="'+ ' + line.addons.join(', ')"></div>
                        <button class="btn btn-link btn-sm p-0" @click="setNote(line)" x-text="line.note ? '» ' + line.note : '+ note for kitchen'"></button>
                    </div>
                    <div class="btn-group">
                        <button class="btn btn-outline-secondary" @click="changeQty(line, -1)"><i class="bi bi-dash"></i></button>
                        <span class="btn btn-light disabled px-3" x-text="qty(line.quantity)"></span>
                        <button class="btn btn-outline-secondary" @click="changeQty(line, 1)"><i class="bi bi-plus"></i></button>
                    </div>
                </div>
            </div>
        </template>

        <div x-show="!sentLines.length && !newLines.length" class="text-center text-secondary py-5">
            <i class="bi bi-basket fs-1 d-block"></i> Nothing ordered yet.<br>
            <button class="btn btn-link" @click="tab = 'menu'">Open the menu</button>
        </div>
    </section>

    {{-- Send bar --}}
    <footer class="cap-footer d-flex align-items-center gap-3 px-3">
        <div class="me-auto">
            <div class="small text-secondary">Table total</div>
            <div class="fw-bold" x-text="money(totals?.grand_total ?? 0)"></div>
        </div>
        <button class="btn btn-warning btn-lg fw-semibold" @click="save('kot')" :disabled="busy || !newLines.length">
            <i class="bi bi-send"></i> Send KOT
        </button>
    </footer>
</main>

{{-- ============ MODALS (same as the billing screen, trimmed) ============ --}}
<div class="pos-modal-backdrop align-items-end align-items-sm-center p-0 p-sm-3" x-show="modal" @click.self="modal = null" x-transition.opacity>
    <div class="pos-modal cap-sheet" x-show="modal === 'item'">
        <template x-if="itemModal">
            <div>
                <div class="d-flex align-items-center gap-2 mb-3">
                    <span class="food-mark" :class="itemModal.item.food_type"></span>
                    <h5 class="mb-0 me-auto" x-text="itemModal.item.name"></h5>
                    <button class="btn-close" @click="modal = null"></button>
                </div>
                <template x-if="itemModal.item.variations.length">
                    <div class="mb-3 d-grid gap-2">
                        <template x-for="v in itemModal.item.variations" :key="v.id">
                            <button class="btn text-start d-flex" :class="itemModal.variation_id === v.id ? 'btn-primary' : 'btn-outline-secondary'" @click="itemModal.variation_id = v.id">
                                <span class="me-auto" x-text="v.name"></span><span x-text="money(priceFor(itemModal.item, v.id))"></span>
                            </button>
                        </template>
                    </div>
                </template>
                <template x-for="group in addonGroups(itemModal.item)" :key="group.id">
                    <div class="mb-3">
                        <div class="small fw-semibold text-secondary mb-1" x-text="group.name + (group.min ? ' (pick at least ' + group.min + ')' : '') + (group.max ? ' (up to ' + group.max + ')' : '')"></div>
                        <div class="d-flex flex-wrap gap-2">
                            <template x-for="a in group.addons" :key="a.id">
                                <button class="btn btn-sm" :class="itemModal.addon_ids.includes(a.id) ? 'btn-primary' : 'btn-outline-secondary'" @click="toggleAddon(group, a)"
                                        x-text="a.name + (a.price > 0 ? ' +' + money(a.price) : '')"></button>
                            </template>
                        </div>
                    </div>
                </template>
                <div class="d-flex gap-2 mb-3 align-items-center">
                    <div class="btn-group">
                        <button class="btn btn-outline-secondary" @click="itemModal.quantity = Math.max(1, itemModal.quantity - 1)"><i class="bi bi-dash"></i></button>
                        <span class="btn btn-light disabled px-3" x-text="itemModal.quantity"></span>
                        <button class="btn btn-outline-secondary" @click="itemModal.quantity++"><i class="bi bi-plus"></i></button>
                    </div>
                    <input class="form-control" x-model="itemModal.note" placeholder="Note, e.g. less spicy">
                </div>
                <button class="btn btn-primary btn-lg w-100" @click="confirmItem()">Add</button>
            </div>
        </template>
    </div>

    <div class="pos-modal cap-sheet" x-show="modal === 'customer'">
        <div class="d-flex align-items-center mb-3"><h5 class="mb-0 me-auto">Guests &amp; note</h5><button class="btn-close" @click="modal = null"></button></div>
        <label class="form-label small">Guests</label>
        <input type="number" min="1" class="form-control mb-3" x-model.number="details.pax" inputmode="numeric">
        <label class="form-label small">Note on the KOT</label>
        <input class="form-control mb-3" x-model="details.notes" placeholder="e.g. birthday, serve starters first">
        <button class="btn btn-primary w-100" @click="saveDetails()">Done</button>
    </div>
</div>
</body>
</html>
