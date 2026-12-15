<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Billing · {{ $currentOutlet?->name }}</title>
    @include('partials.pwa-head')
    @vite('resources/js/app.js')
</head>
<body class="pos-body" x-data="posScreen({{ Js::from($screen) }})" x-cloak>

{{-- Top bar --}}
<header class="pos-bar d-flex align-items-center gap-2 px-2">
    <a href="{{ route('dashboard') }}" class="btn btn-sm btn-dark" title="Back to admin"><i class="bi bi-grid-3x3-gap"></i></a>
    <span class="fw-semibold text-white me-2 d-none d-md-inline">{{ $currentOutlet?->name }}</span>

    <button class="btn btn-sm" :class="view === 'floor' ? 'btn-light' : 'btn-outline-light'" @click="showFloor()"><i class="bi bi-grid-3x3"></i> Tables <kbd>F6</kbd></button>
    <button class="btn btn-sm btn-outline-light" @click="startDraft('pickup')"><i class="bi bi-bag"></i> Pick Up <kbd>F7</kbd></button>
    <button class="btn btn-sm btn-outline-light" @click="startDraft('delivery')"><i class="bi bi-scooter"></i> Delivery <kbd>F8</kbd></button>

    <div class="ms-auto d-flex align-items-center gap-2">
        <a href="{{ route('billing.orders.index') }}" class="btn btn-sm btn-outline-light"><i class="bi bi-receipt"></i> Orders</a>
        <a href="{{ route('help') }}#billing" target="_blank" class="btn btn-sm btn-outline-light" title="User manual (opens in a new tab)"><i class="bi bi-question-circle"></i> Help</a>
        @can('cash.shift')
            <a href="{{ route('billing.day.index') }}" class="btn btn-sm btn-outline-light"><i class="bi bi-cash-stack"></i> Day end</a>
        @endcan
        <span class="text-white-50 small d-none d-lg-inline"><i class="bi bi-person-circle"></i> {{ auth()->user()->name }}</span>
    </div>
</header>

{{-- Toasts --}}
<div class="position-fixed top-0 start-50 translate-middle-x mt-5 d-flex flex-column gap-2" style="z-index: 2000">
    <template x-for="t in toasts" :key="t.id">
        <div class="alert py-2 px-3 shadow mb-0" :class="'alert-' + t.type" x-text="t.message"></div>
    </template>
</div>

{{-- ============ FLOOR ============ --}}
<main x-show="view === 'floor'" class="pos-floor p-3">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <button class="btn btn-sm" :class="!areaFilter ? 'btn-dark' : 'btn-outline-secondary'" @click="areaFilter = null">All areas</button>
        <template x-for="area in floor.areas" :key="area.id">
            <button class="btn btn-sm" :class="areaFilter === area.id ? 'btn-dark' : 'btn-outline-secondary'" @click="areaFilter = area.id" x-text="area.name"></button>
        </template>
        <div class="ms-auto small d-flex gap-3 text-secondary">
            <span><span class="legend vacant"></span> Vacant</span>
            <span><span class="legend open"></span> Running</span>
            <span><span class="legend billed"></span> Bill printed</span>
        </div>
    </div>

    <template x-if="!floor.areas.length">
        <div class="text-center text-secondary py-5">
            <i class="bi bi-grid-3x3-gap fs-1 d-block mb-2"></i>
            No tables yet. <a href="{{ route('setup.areas.index') }}">Set up areas and tables</a>, or take a Pick Up order (F7).
        </div>
    </template>

    <template x-for="area in areas" :key="area.id">
        <section class="mb-4">
            <h6 class="text-secondary text-uppercase small fw-semibold mb-2" x-text="area.name"></h6>
            <div class="d-flex flex-wrap gap-2">
                <template x-for="table in area.tables" :key="table.id">
                    <button class="pos-table" :class="table.status" @click="openTable(table, area)">
                        <span class="fw-bold fs-5" x-text="table.name"></span>
                        <template x-if="table.order_id">
                            <span class="small">
                                <span x-text="money(table.amount)"></span><br>
                                <span class="opacity-75"><i class="bi bi-clock"></i> <span x-text="elapsed(table.since)"></span></span>
                            </span>
                        </template>
                        <template x-if="!table.order_id"><span class="small text-secondary"><i class="bi bi-people"></i> <span x-text="table.capacity"></span></span></template>
                    </button>
                </template>
            </div>
        </section>
    </template>

    <section x-show="floor.orders.length">
        <h6 class="text-secondary text-uppercase small fw-semibold mb-2">Pick up &amp; delivery</h6>
        <div class="d-flex flex-wrap gap-2">
            <template x-for="o in floor.orders" :key="o.id">
                <button class="pos-table wide" :class="o.status" @click="loadOrder(o.id)">
                    <span class="fw-bold" x-text="o.label"></span>
                    <span class="small text-truncate w-100" x-text="o.customer"></span>
                    <span class="small"><span x-text="money(o.amount)"></span> · <span x-text="elapsed(o.since)"></span></span>
                </button>
            </template>
        </div>
    </section>
</main>

{{-- ============ ORDER ============ --}}
<main x-show="view === 'order'" class="pos-order">
    {{-- Categories --}}
    <nav class="pos-categories">
        <template x-for="c in categories.filter(c => !c.parent_id)" :key="c.id">
            <button class="pos-category" :class="{ active: category === c.id && !search }" @click="category = c.id; search = ''" x-text="c.name"></button>
        </template>
    </nav>

    {{-- Items --}}
    <section class="pos-items">
        <div class="p-2 border-bottom bg-white d-flex gap-2">
            <div class="input-group">
                <span class="input-group-text"><i class="bi bi-search"></i></span>
                <input x-ref="search" x-model="search" @keydown.enter.prevent="searchEnter()" class="form-control" placeholder="Search item or type short code, then Enter   ( / )">
            </div>
        </div>
        <div class="pos-item-grid p-2">
            <template x-for="item in visibleItems" :key="item.id">
                <button class="pos-item" :class="{ 'out': item.out_of_stock }" @click="tapItem(item)" @contextmenu.prevent="toggleStock(item)"
                        :title="can('menu.availability') ? 'Right-click to mark out of stock' : ''">
                    <span class="d-flex align-items-start gap-1">
                        <span class="food-mark mt-1" :class="item.food_type"></span>
                        <span class="pos-item-name" x-text="item.name"></span>
                    </span>
                    <span class="d-flex justify-content-between align-items-end w-100 mt-auto">
                        <code class="small text-secondary" x-text="item.short_code"></code>
                        <span class="fw-semibold" x-text="(item.variations.length ? 'from ' : '') + money(displayPrice(item))"></span>
                    </span>
                    <span x-show="item.out_of_stock" class="badge text-bg-danger position-absolute top-0 end-0 m-1">Out of stock</span>
                </button>
            </template>
            <div x-show="!visibleItems.length" class="text-secondary p-4">No items here.</div>
        </div>
    </section>

    {{-- Cart --}}
    <aside class="pos-cart">
        <div class="p-2 border-bottom d-flex align-items-center gap-2">
            <div class="me-auto">
                <div class="fw-bold" x-text="order ? order.label : (draft?.table_name ? 'Table ' + draft.table_name : config.order_types[orderType] + ' (new)')"></div>
                <div class="small text-secondary">
                    <template x-if="order"><span><span x-text="'Order #' + order.order_no"></span><span x-show="order.bill_no" x-text="' · Bill ' + order.bill_no"></span> · <span x-text="order.status_label"></span></span></template>
                    <template x-if="!order"><span>Not saved yet</span></template>
                </div>
            </div>
            <button class="btn btn-sm btn-outline-secondary" @click="modal = 'customer'" title="Customer & guests"><i class="bi bi-person"></i> <span x-text="details.customer_name || details.customer_phone || 'Customer'"></span></button>
            <div class="dropdown" x-show="order">
                <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="dropdown"><i class="bi bi-three-dots-vertical"></i></button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li x-show="order?.order_type === 'dine_in' && can('tables.manage')"><button class="dropdown-item" @click="modal = 'move'"><i class="bi bi-arrow-left-right"></i> Move table</button></li>
                    <li x-show="can('tables.manage')"><button class="dropdown-item" @click="modal = 'merge'"><i class="bi bi-intersect"></i> Merge another order in</button></li>
                    <li x-show="order?.status === 'billed' && can('billing.modify_printed')"><button class="dropdown-item" @click="simple('reopen', 'Bill reopened.')"><i class="bi bi-unlock"></i> Reopen bill</button></li>
                    <li x-show="order?.bill_no && can('billing.reprint')"><button class="dropdown-item" @click="simple('reprint', 'Duplicate bill sent to printer.')"><i class="bi bi-printer"></i> Reprint bill</button></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><button class="dropdown-item text-danger" @click="orderCancelReason = ''; modal = 'cancelOrder'"><i class="bi bi-x-octagon"></i> Cancel order</button></li>
                </ul>
            </div>
        </div>

        <div class="pos-cart-lines">
            {{-- Sent lines --}}
            <template x-for="line in sentLines" :key="line.id">
                <div class="pos-line" :class="{ 'text-decoration-line-through text-secondary': line.active_quantity <= 0 }">
                    <div class="d-flex gap-2">
                        <span class="food-mark mt-1" :class="line.food_type"></span>
                        <div class="me-auto">
                            <div x-text="line.name"></div>
                            <div class="small text-secondary" x-show="line.addons.length" x-text="'+ ' + line.addons.map(a => a.name).join(', ')"></div>
                            <div class="small text-warning-emphasis" x-show="line.note" x-text="'» ' + line.note"></div>
                            <div class="small">
                                <span class="badge text-bg-light border" x-text="line.sent ? 'KOT sent' : 'Saved'"></span>
                                <span class="badge text-bg-success" x-show="line.is_complimentary">Free</span>
                                <span class="text-danger small" x-show="line.cancelled_quantity > 0" x-text="qty(line.cancelled_quantity) + ' cancelled'"></span>
                            </div>
                        </div>
                        <div class="text-end">
                            <div><span x-text="qty(line.active_quantity)"></span> × <span x-text="money(line.unit_price)"></span></div>
                            <div class="fw-semibold" x-text="line.is_complimentary ? 'Free' : money(line.active_quantity * line.unit_price)"></div>
                            <div class="btn-group btn-group-sm mt-1" x-show="order?.status === 'open' && line.active_quantity > 0">
                                <button class="btn btn-outline-secondary" x-show="can('billing.complimentary')" @click="toggleComplimentary(line)" title="Complimentary"><i class="bi bi-gift"></i></button>
                                <button class="btn btn-outline-danger" x-show="!line.sent || can('kot.cancel')" @click="askCancelLine(line)" title="Cancel item"><i class="bi bi-x-lg"></i></button>
                            </div>
                        </div>
                    </div>
                </div>
            </template>

            {{-- New lines --}}
            <template x-for="line in newLines" :key="line.key">
                <div class="pos-line new">
                    <div class="d-flex gap-2">
                        <span class="food-mark mt-1" :class="line.food_type"></span>
                        <div class="me-auto">
                            <div x-text="line.name"></div>
                            <div class="small text-secondary" x-show="line.addons.length" x-text="'+ ' + line.addons.join(', ')"></div>
                            <button class="btn btn-link btn-sm p-0 small" @click="setNote(line)" x-text="line.note ? '» ' + line.note : '+ note'"></button>
                        </div>
                        <div class="text-end">
                            <div class="btn-group btn-group-sm">
                                <button class="btn btn-outline-secondary" @click="changeQty(line, -1)"><i class="bi bi-dash"></i></button>
                                <span class="btn btn-light disabled px-2" x-text="qty(line.quantity)"></span>
                                <button class="btn btn-outline-secondary" @click="changeQty(line, 1)"><i class="bi bi-plus"></i></button>
                            </div>
                            <div class="fw-semibold mt-1" x-text="money(line.quantity * line.unit_price)"></div>
                        </div>
                    </div>
                </div>
            </template>

            <div x-show="!sentLines.length && !newLines.length" class="text-center text-secondary py-5">
                <i class="bi bi-basket fs-1 d-block"></i> Tap items to add them
            </div>
        </div>

        {{-- Totals --}}
        <div class="pos-totals border-top p-2 small" x-show="totals">
            <div class="d-flex"><span class="me-auto">Sub total</span><span x-text="money(totals?.sub_total)"></span></div>
            <div class="d-flex text-success" x-show="totals?.discount_amount > 0"><span class="me-auto">Discount</span><span x-text="'− ' + money(totals?.discount_amount)"></span></div>
            <div class="d-flex" x-show="totals?.service_charge_amount > 0"><span class="me-auto">Service charge</span><span x-text="money(totals?.service_charge_amount)"></span></div>
            <template x-for="t in (totals?.tax_breakdown ?? [])" :key="t.name + t.rate">
                <div class="d-flex text-secondary"><span class="me-auto" x-text="t.name + ' ' + t.rate + '%'"></span><span x-text="money(t.amount)"></span></div>
            </template>
            <div class="d-flex text-secondary" x-show="totals?.round_off != 0"><span class="me-auto">Round off</span><span x-text="money(totals?.round_off)"></span></div>
            <div class="d-flex fs-5 fw-bold mt-1"><span class="me-auto">Total</span><span x-text="money(totals?.grand_total)"></span></div>
            <div class="text-secondary" x-show="config.prices_include_tax">Prices include taxes</div>
        </div>

        {{-- Actions --}}
        <div class="pos-actions p-2 border-top">
            <div class="d-flex gap-2 mb-2">
                <button class="btn btn-outline-secondary flex-fill" @click="openDiscount()" :disabled="order && order.status !== 'open'"><i class="bi bi-percent"></i> Discount</button>
                <button class="btn btn-outline-secondary flex-fill" @click="save('save')" :disabled="!newLines.length" title="Save without sending to kitchen"><i class="bi bi-save"></i> Save</button>
            </div>
            <div class="d-flex gap-2">
                <button class="btn btn-warning flex-fill fw-semibold" @click="save('kot')" :disabled="busy || !newLines.length"><i class="bi bi-send"></i> KOT <kbd>F2</kbd></button>
                <button class="btn btn-primary flex-fill fw-semibold" @click="save('bill')" :disabled="busy || !hasItems"><i class="bi bi-printer"></i> Bill <kbd>F3</kbd></button>
                <button class="btn btn-success flex-fill fw-semibold" @click="openSettle()" :disabled="busy || !hasItems"><i class="bi bi-cash-coin"></i> Settle <kbd>F4</kbd></button>
            </div>
        </div>
    </aside>
</main>

{{-- ============ MODALS ============ --}}
<div class="pos-modal-backdrop" x-show="modal" @click.self="modal = null" x-transition.opacity>
    {{-- Item: variation + add-ons --}}
    <div class="pos-modal" x-show="modal === 'item'" style="width: 520px">
        <template x-if="itemModal">
            <div>
                <div class="d-flex align-items-center gap-2 mb-3">
                    <span class="food-mark" :class="itemModal.item.food_type"></span>
                    <h5 class="mb-0 me-auto" x-text="itemModal.item.name"></h5>
                    <button class="btn-close" @click="modal = null"></button>
                </div>
                <template x-if="itemModal.item.variations.length">
                    <div class="mb-3">
                        <div class="small fw-semibold text-secondary mb-1">Variation</div>
                        <div class="d-flex flex-wrap gap-2">
                            <template x-for="v in itemModal.item.variations" :key="v.id">
                                <button class="btn" :class="itemModal.variation_id === v.id ? 'btn-primary' : 'btn-outline-secondary'" @click="itemModal.variation_id = v.id">
                                    <span x-text="v.name"></span> · <span x-text="money(priceFor(itemModal.item, v.id))"></span>
                                </button>
                            </template>
                        </div>
                    </div>
                </template>
                <template x-for="group in addonGroups(itemModal.item)" :key="group.id">
                    <div class="mb-3">
                        <div class="small fw-semibold text-secondary mb-1">
                            <span x-text="group.name"></span>
                            <span class="fw-normal" x-show="group.min || group.max" x-text="'(' + (group.min ? 'min ' + group.min : '') + (group.min && group.max ? ', ' : '') + (group.max ? 'max ' + group.max : '') + ')'"></span>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <template x-for="a in group.addons" :key="a.id">
                                <button class="btn btn-sm" :class="itemModal.addon_ids.includes(a.id) ? 'btn-primary' : 'btn-outline-secondary'" @click="toggleAddon(group, a)">
                                    <span x-text="a.name"></span><span x-show="a.price > 0" x-text="' +' + money(a.price)"></span>
                                </button>
                            </template>
                        </div>
                    </div>
                </template>
                <div class="row g-2 mb-3">
                    <div class="col-4"><label class="form-label small">Quantity</label><input type="number" min="1" step="1" class="form-control" x-model.number="itemModal.quantity"></div>
                    <div class="col-8"><label class="form-label small">Note for kitchen</label><input class="form-control" x-model="itemModal.note" placeholder="e.g. less spicy"></div>
                </div>
                <button class="btn btn-primary w-100" @click="confirmItem()">Add to order</button>
            </div>
        </template>
    </div>

    {{-- Settle --}}
    <div class="pos-modal" x-show="modal === 'settle'" style="width: 560px">
        <template x-if="settle">
            <div>
                <div class="d-flex align-items-center mb-3"><h5 class="mb-0 me-auto">Settle bill</h5><button class="btn-close" @click="modal = null"></button></div>
                <div class="display-6 fw-bold text-center mb-3" x-text="money(settleBalance)"></div>
                <template x-for="(p, i) in settle.payments" :key="i">
                    <div class="row g-2 align-items-end mb-2">
                        <div class="col-4">
                            <label class="form-label small mb-0">Mode</label>
                            <select class="form-select" x-model="p.method">
                                <template x-for="(label, value) in config.payment_methods" :key="value">
                                    <option :value="value" x-text="label" :disabled="value === 'due' && !can('billing.due')"></option>
                                </template>
                            </select>
                        </div>
                        <div class="col-3"><label class="form-label small mb-0">Amount</label><input type="number" step="0.01" min="0" class="form-control" x-model.number="p.amount"></div>
                        <div class="col-4" x-show="p.method === 'cash'"><label class="form-label small mb-0">Cash received</label><input type="number" step="1" min="0" class="form-control" x-model.number="p.tendered" placeholder="optional"></div>
                        <div class="col-4" x-show="['card','upi','wallet','other'].includes(p.method)"><label class="form-label small mb-0">Reference</label><input class="form-control" x-model="p.reference" placeholder="optional"></div>
                        <div class="col-4" x-show="p.method === 'due'"><span class="small text-secondary">Customer name &amp; phone needed</span></div>
                        <div class="col-1"><button class="btn btn-outline-danger" x-show="settle.payments.length > 1" @click="settle.payments.splice(i, 1)"><i class="bi bi-x"></i></button></div>
                        <div class="col-12 small text-success" x-show="change(p) > 0">Return change: <strong x-text="money(change(p))"></strong></div>
                    </div>
                </template>
                <div class="d-flex flex-wrap gap-2 my-3">
                    <span class="small text-secondary align-self-center">Split:</span>
                    <template x-for="(label, value) in config.payment_methods" :key="value">
                        <button class="btn btn-sm btn-outline-secondary" x-show="value !== 'due' || can('billing.due')" @click="addPayment(value)" x-text="'+ ' + label"></button>
                    </template>
                </div>
                <div class="d-flex small mb-3" :class="Math.abs(settlePaid - settleBalance) < 0.01 ? 'text-success' : 'text-danger'">
                    <span class="me-auto">Payments</span><span x-text="money(settlePaid) + ' of ' + money(settleBalance)"></span>
                </div>
                <button class="btn btn-success btn-lg w-100" @click="confirmSettle()" :disabled="busy || Math.abs(settlePaid - settleBalance) >= 0.01"><i class="bi bi-check2-circle"></i> Settle</button>
            </div>
        </template>
    </div>

    {{-- Discount --}}
    <div class="pos-modal" x-show="modal === 'discount'" style="width: 420px">
        <div class="d-flex align-items-center mb-3"><h5 class="mb-0 me-auto">Discount</h5><button class="btn-close" @click="modal = null"></button></div>
        <div class="btn-group w-100 mb-3">
            <button class="btn" :class="discountForm.type === 'percent' ? 'btn-primary' : 'btn-outline-secondary'" @click="discountForm.type = 'percent'">Percent %</button>
            <button class="btn" :class="discountForm.type === 'amount' ? 'btn-primary' : 'btn-outline-secondary'" @click="discountForm.type = 'amount'">Amount ₹</button>
        </div>
        <input type="number" step="0.01" min="0" class="form-control form-control-lg mb-2" x-model="discountForm.value" placeholder="0">
        <div class="small text-secondary mb-2" x-show="!can('billing.discount_unlimited')" x-text="'Your limit: ' + config.max_discount_percent + '%'"></div>
        <input class="form-control mb-3" x-model="discountForm.reason" placeholder="Reason (e.g. regular customer)">
        <div class="d-flex gap-2">
            <button class="btn btn-outline-danger" @click="applyDiscount(true)">Remove</button>
            <button class="btn btn-primary flex-fill" @click="applyDiscount()">Apply</button>
        </div>
    </div>

    {{-- Cancel line --}}
    <div class="pos-modal" x-show="modal === 'cancelLine'" style="width: 420px">
        <div class="d-flex align-items-center mb-3"><h5 class="mb-0 me-auto">Cancel item</h5><button class="btn-close" @click="modal = null"></button></div>
        <div class="mb-2 fw-semibold" x-text="cancelForm.line?.name"></div>
        <label class="form-label small">Quantity to cancel</label>
        <input type="number" min="0.001" step="1" :max="cancelForm.line?.active_quantity" class="form-control mb-2" x-model="cancelForm.quantity">
        <template x-if="cancelForm.line?.sent">
            <div><label class="form-label small">Reason (printed on the kitchen slip)</label><input class="form-control mb-3" x-model="cancelForm.reason" placeholder="e.g. customer changed mind"></div>
        </template>
        <button class="btn btn-danger w-100 mt-2" @click="confirmCancelLine()">Cancel item</button>
    </div>

    {{-- Cancel order --}}
    <div class="pos-modal" x-show="modal === 'cancelOrder'" style="width: 420px">
        <div class="d-flex align-items-center mb-3"><h5 class="mb-0 me-auto">Cancel order</h5><button class="btn-close" @click="modal = null"></button></div>
        <p class="small text-secondary">Items already in the kitchen get a cancellation slip. This is recorded with your name.</p>
        <input class="form-control mb-3" x-model="orderCancelReason" placeholder="Reason">
        <button class="btn btn-danger w-100" @click="confirmCancelOrder()">Cancel order</button>
    </div>

    {{-- Move / merge --}}
    <div class="pos-modal" x-show="modal === 'move' || modal === 'merge'" style="width: 640px">
        <div class="d-flex align-items-center mb-3"><h5 class="mb-0 me-auto" x-text="modal === 'move' ? 'Move to table' : 'Merge which order into this one?'"></h5><button class="btn-close" @click="modal = null"></button></div>
        <template x-for="area in floor.areas" :key="area.id">
            <div class="mb-3">
                <div class="small text-secondary fw-semibold mb-1" x-text="area.name"></div>
                <div class="d-flex flex-wrap gap-2">
                    <template x-for="t in area.tables.filter(t => modal === 'move' ? !t.order_id : (t.order_id && t.order_id !== order?.id))" :key="t.id">
                        <button class="pos-table small-table" :class="t.status" @click="modal === 'move' ? moveTo(t) : mergeFrom(t)" x-text="t.name"></button>
                    </template>
                </div>
            </div>
        </template>
        <template x-if="modal === 'merge'">
            <div class="d-flex flex-wrap gap-2">
                <template x-for="o in floor.orders.filter(o => o.id !== order?.id)" :key="o.id">
                    <button class="btn btn-outline-secondary btn-sm" @click="mergeFrom(o)" x-text="o.label"></button>
                </template>
            </div>
        </template>
    </div>

    {{-- Customer --}}
    <div class="pos-modal" x-show="modal === 'customer'" style="width: 460px">
        <div class="d-flex align-items-center mb-3"><h5 class="mb-0 me-auto">Customer &amp; guests</h5><button class="btn-close" @click="modal = null"></button></div>
        <div class="row g-2">
            <div class="col-6"><label class="form-label small">Phone</label><input class="form-control" x-model="details.customer_phone" inputmode="tel"></div>
            <div class="col-6"><label class="form-label small">Name</label><input class="form-control" x-model="details.customer_name"></div>
            <div class="col-12" x-show="orderType === 'delivery'"><label class="form-label small">Address</label><input class="form-control" x-model="details.customer_address"></div>
            <div class="col-4" x-show="orderType === 'dine_in'"><label class="form-label small">Guests</label><input type="number" min="1" class="form-control" x-model.number="details.pax"></div>
            <div class="col-12"><label class="form-label small">Order note</label><input class="form-control" x-model="details.notes" placeholder="Printed on KOTs"></div>
        </div>
        <button class="btn btn-primary w-100 mt-3" @click="saveDetails()">Done</button>
    </div>
</div>
</body>
</html>
