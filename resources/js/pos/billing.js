/**
 * Billing screen (Alpine component).
 *
 * The cart of not-yet-sent items lives in the browser so adding items is instant. Prices shown here are
 * a preview: every action sends only item ids / quantities, and the server prices and saves the order.
 * Live totals come from /pos/quote, which uses the same calculator as the real bill.
 */
export default function posScreen({ catalog, floor, config, routes, openOrderId }) {
    return {
        catalog, floor, config, routes,
        view: 'floor',                 // floor | order
        tab: 'menu',                   // phone screen: menu | order
        orderType: config.default_order_type,
        areaFilter: null,
        order: null,                   // saved order from the server
        draft: null,                   // {table_id, table_name, area_id} for a not-yet-saved order
        newLines: [],
        details: { pax: null, customer_name: '', customer_phone: '', customer_address: '', notes: '' },
        draftDiscount: { type: null, value: 0, reason: '' },
        totals: null,
        search: '',
        category: null,
        busy: false,
        toasts: [],
        modal: null,                   // item | settle | discount | cancelLine | cancelOrder | move | merge | customer
        itemModal: null,
        settle: null,
        discountForm: { type: 'percent', value: '', reason: '' },
        cancelForm: { line: null, quantity: 1, reason: '' },
        orderCancelReason: '',
        quoteTimer: null,
        now: Date.now(),

        init() {
            this.category = this.catalog.categories[0]?.id ?? null;
            if (openOrderId) this.loadOrder(openOrderId);
            setInterval(() => { if (this.view === 'floor' && !this.busy) this.refreshFloor(); }, 10000);
            setInterval(() => { this.now = Date.now(); }, 30000);
            window.addEventListener('keydown', (e) => this.onKey(e));
        },

        // ---------- helpers ----------
        money(n) {
            const v = Number(n ?? 0);
            return (v < 0 ? '−' : '') + '₹' + Math.abs(v).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        },
        qty(n) { return Number(n).toString(); },
        elapsed(since) {
            if (!since) return '';
            const mins = Math.max(0, Math.round((this.now - new Date(since).getTime()) / 60000));
            return mins < 60 ? `${mins}m` : `${Math.floor(mins / 60)}h ${mins % 60}m`;
        },
        toast(message, type = 'danger') {
            const id = Date.now() + Math.random();
            this.toasts.push({ id, message, type });
            setTimeout(() => { this.toasts = this.toasts.filter((t) => t.id !== id); }, 4000);
        },
        can(permission) { return !!this.config.can[permission]; },

        async api(method, url, body) {
            const response = await fetch(url, {
                method,
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                },
                body: body ? JSON.stringify(body) : undefined,
            });
            const data = await response.json().catch(() => ({}));
            if (!response.ok) {
                const message = data.errors ? Object.values(data.errors)[0][0] : (data.message || 'Something went wrong. Try again.');
                throw new Error(message);
            }
            return data;
        },
        async run(fn) {
            if (this.busy) return;
            this.busy = true;
            try { return await fn(); } catch (e) { this.toast(e.message); } finally { this.busy = false; }
        },
        url(name, id, extra = '') { return this.routes[name].replace('__ORDER__', id).replace('__LINE__', extra); },

        // ---------- menu ----------
        get categories() { return this.catalog.categories; },
        get visibleItems() {
            const term = this.search.trim().toLowerCase();
            if (term) {
                return this.catalog.items
                    .filter((i) => i.name.toLowerCase().includes(term) || (i.short_code || '').toLowerCase().startsWith(term))
                    .sort((a, b) => ((b.short_code || '').toLowerCase() === term) - ((a.short_code || '').toLowerCase() === term))
                    .slice(0, 60);
            }
            const children = this.catalog.categories.filter((c) => c.parent_id === this.category).map((c) => c.id);
            return this.catalog.items.filter((i) => i.category_id === this.category || children.includes(i.category_id));
        },
        currentAreaId() { return this.order?.area_id ?? this.draft?.area_id ?? null; },
        currentType() { return this.order?.order_type ?? this.orderType; },
        priceFor(item, variationId = null) {
            const area = this.currentAreaId(), type = this.currentType();
            const match = item.prices
                .filter((p) => (p.variation_id ?? null) === (variationId ?? null)
                    && (!p.area_id || p.area_id === area) && (!p.order_type || p.order_type === type))
                .sort((a, b) => ((b.area_id ? 4 : 0) + (b.order_type ? 2 : 0)) - ((a.area_id ? 4 : 0) + (a.order_type ? 2 : 0)))[0];
            if (match) return match.price;
            if (variationId) return item.variations.find((v) => v.id === variationId)?.price ?? item.price;
            return item.price;
        },
        displayPrice(item) {
            return item.variations.length ? Math.min(...item.variations.map((v) => this.priceFor(item, v.id))) : this.priceFor(item);
        },

        // ---------- floor ----------
        get areas() { return this.floor.areas.filter((a) => !this.areaFilter || a.id === this.areaFilter); },
        async refreshFloor() {
            try { this.floor = await this.api('GET', this.routes.floor); } catch (e) { /* offline blip: keep last view */ }
        },
        showFloor() {
            this.view = 'floor';
            this.order = null; this.draft = null; this.newLines = []; this.totals = null; this.search = '';
            this.refreshFloor();
        },
        openTable(table, area) {
            if (table.order_id) return this.loadOrder(table.order_id);
            this.startDraft('dine_in', { table_id: table.id, table_name: table.name, area_id: area.id });
        },
        startDraft(type, draft = {}) {
            this.orderType = type;
            this.order = null;
            this.draft = { table_id: null, table_name: null, area_id: null, ...draft };
            this.newLines = [];
            this.details = { pax: null, customer_name: '', customer_phone: '', customer_address: '', notes: '' };
            this.draftDiscount = { type: null, value: 0, reason: '' };
            this.totals = null;
            this.view = 'order';
            this.tab = 'menu';
            this.$nextTick(() => this.$refs.search?.focus());
        },
        async loadOrder(id) {
            await this.run(async () => {
                this.setOrder(await this.api('GET', this.url('show', id)));
                this.newLines = [];
                this.view = 'order';
                this.tab = 'order';
            });
        },
        setOrder(order) {
            this.order = order;
            this.draft = null;
            this.orderType = order.order_type;
            this.totals = order.totals;
            this.details = {
                pax: order.pax, customer_name: order.customer_name ?? '', customer_phone: order.customer_phone ?? '',
                customer_address: order.customer_address ?? '', notes: order.notes ?? '',
            };
        },

        // ---------- cart ----------
        tapItem(item) {
            if (item.out_of_stock) return this.toast(`${item.name} is out of stock.`, 'warning');
            if (this.order && this.order.status !== 'open') return this.toast('Reopen the bill to add items.', 'warning');
            if (item.variations.length || item.addon_group_ids.length) {
                this.itemModal = { item, variation_id: item.variations[0]?.id ?? null, addon_ids: [], quantity: 1, note: '' };
                this.modal = 'item';
                return;
            }
            this.addLine({ item, variation_id: null, addon_ids: [], quantity: 1, note: '' });
        },
        addonGroups(item) { return item.addon_group_ids.map((id) => this.catalog.addon_groups[id]).filter(Boolean); },
        toggleAddon(group, addon) {
            const ids = this.itemModal.addon_ids;
            if (ids.includes(addon.id)) { this.itemModal.addon_ids = ids.filter((i) => i !== addon.id); return; }
            const chosen = group.addons.filter((a) => ids.includes(a.id)).length;
            if (group.max && chosen >= group.max) return this.toast(`Pick at most ${group.max} from ${group.name}.`, 'warning');
            ids.push(addon.id);
        },
        confirmItem() {
            const m = this.itemModal;
            for (const group of this.addonGroups(m.item)) {
                const chosen = group.addons.filter((a) => m.addon_ids.includes(a.id)).length;
                if (group.min && chosen < group.min) return this.toast(`Pick at least ${group.min} from ${group.name}.`, 'warning');
            }
            this.addLine(m);
            this.modal = null;
        },
        addLine({ item, variation_id, addon_ids, quantity, note }) {
            const key = [item.id, variation_id, [...addon_ids].sort().join(','), note || ''].join('|');
            const existing = this.newLines.find((l) => l.key === key);
            if (existing) { existing.quantity += Number(quantity); this.refreshQuote(); return; }

            const variation = item.variations.find((v) => v.id === variation_id);
            const addons = addon_ids.map((id) => Object.values(this.catalog.addon_groups).flatMap((g) => g.addons).find((a) => a.id === id)).filter(Boolean);
            this.newLines.push({
                key, item_id: item.id, variation_id, addon_ids: [...addon_ids], note: note || '',
                name: variation ? `${item.name} (${variation.name})` : item.name,
                addons: addons.map((a) => a.name),
                food_type: item.food_type,
                quantity: Number(quantity),
                unit_price: this.priceFor(item, variation_id) + addons.reduce((s, a) => s + a.price, 0),
            });
            this.refreshQuote();
        },
        changeQty(line, delta) {
            line.quantity = Math.round((line.quantity + delta) * 1000) / 1000;
            if (line.quantity <= 0) this.newLines = this.newLines.filter((l) => l !== line);
            this.refreshQuote();
        },
        setNote(line) {
            const note = window.prompt('Note for the kitchen', line.note || '');
            if (note === null) return;
            line.note = note.trim();
            line.key = [line.item_id, line.variation_id, [...line.addon_ids].sort().join(','), line.note].join('|');
        },
        payloadLines() {
            return this.newLines.map((l) => ({ item_id: l.item_id, variation_id: l.variation_id, quantity: l.quantity, addon_ids: l.addon_ids, note: l.note || null }));
        },
        get sentLines() { return this.order?.lines ?? []; },
        get hasItems() { return this.newLines.length > 0 || this.sentLines.some((l) => l.active_quantity > 0); },
        refreshQuote() {
            clearTimeout(this.quoteTimer);
            this.quoteTimer = setTimeout(async () => {
                if (!this.newLines.length) { this.totals = this.order?.totals ?? null; return; }
                try {
                    this.totals = await this.api('POST', this.routes.quote, {
                        order_id: this.order?.id ?? null, order_type: this.currentType(), area_id: this.currentAreaId(),
                        lines: this.payloadLines(), discount: this.order ? null : this.draftDiscount,
                    });
                } catch (e) { this.toast(e.message); }
            }, 150);
        },

        // ---------- actions ----------
        async save(action, payments = null) {
            if (!this.hasItems) return this.toast('Add some items first.', 'warning');
            return this.run(async () => {
                const body = { ...this.details, lines: this.payloadLines() };
                let result;
                if (!this.order) {
                    result = await this.api('POST', this.routes.store, {
                        ...body, order_type: this.orderType, table_id: this.draft?.table_id, action,
                        payments, discount: this.draftDiscount.type ? this.draftDiscount : null,
                    });
                } else if (action === 'kot' || action === 'save') {
                    result = await this.api('POST', this.url('kot', this.order.id), { ...body, action });
                } else {
                    result = await this.api('POST', this.url(action, this.order.id), { ...body, payments });
                }
                this.afterSave(result, action);
            });
        },
        afterSave(result, action) {
            this.newLines = [];
            this.setOrder(result.order);
            this.handlePrint(result);
            if (action === 'kot') {
                this.toast(`KOT sent for ${result.order.label}.`, 'success');
                if (result.order.order_type === 'dine_in') this.showFloor();
            } else if (action === 'bill') {
                this.toast(`Bill ${result.order.bill_no} printed.`, 'success');
            } else if (action === 'settle') {
                this.modal = null;
                this.toast(`${result.order.label} settled.`, 'success');
                result.order.order_type === 'dine_in' ? this.showFloor() : this.startDraft(result.order.order_type);
            }
        },
        // Tickets no network printer took (or no printer is set up): open them in the browser to print.
        handlePrint(result) {
            (result.print_errors || []).forEach((m) => this.toast(m, 'warning'));
            if (result.print_url) window.open(result.print_url, 'print', 'width=420,height=640');
        },
        openSettle() {
            if (!this.can('billing.settle')) return this.toast('You are not allowed to settle bills.', 'warning');
            if (!this.hasItems) return this.toast('Add some items first.', 'warning');
            const balance = this.totals?.balance ?? this.totals?.grand_total ?? 0;
            this.settle = { payments: [{ method: 'cash', amount: balance, tendered: null, reference: '' }] };
            this.modal = 'settle';
        },
        get settleBalance() { return Number(this.totals?.balance ?? this.totals?.grand_total ?? 0); },
        get settlePaid() { return this.settle ? this.settle.payments.reduce((s, p) => s + Number(p.amount || 0), 0) : 0; },
        addPayment(method) {
            const remaining = Math.max(0, Math.round((this.settleBalance - this.settlePaid) * 100) / 100);
            this.settle.payments.push({ method, amount: remaining, tendered: null, reference: '' });
        },
        change(p) { return p.method === 'cash' && p.tendered ? Math.max(0, Number(p.tendered) - Number(p.amount)) : 0; },
        confirmSettle() {
            const payments = this.settle.payments.filter((p) => Number(p.amount) > 0)
                .map((p) => ({ method: p.method, amount: Number(p.amount), tendered: p.tendered ? Number(p.tendered) : null, reference: p.reference || null }));
            this.save('settle', payments);
        },

        openDiscount() {
            if (!this.can('billing.discount')) return this.toast('You are not allowed to give discounts.', 'warning');
            const d = this.order?.discount ?? this.draftDiscount;
            this.discountForm = { type: d.type || 'percent', value: d.value || '', reason: d.reason || '' };
            this.modal = 'discount';
        },
        async applyDiscount(remove = false) {
            const form = remove ? { type: null, value: 0, reason: '' } : { ...this.discountForm, value: Number(this.discountForm.value || 0) };
            if (!this.order) {
                this.draftDiscount = form;
                this.modal = null;
                this.refreshQuote();
                return;
            }
            await this.run(async () => {
                const result = await this.api('POST', this.url('discount', this.order.id), form);
                this.setOrder(result.order);
                this.modal = null;
                this.refreshQuote();
            });
        },

        askCancelLine(line) {
            this.cancelForm = { line, quantity: line.active_quantity, reason: '' };
            this.modal = 'cancelLine';
        },
        async confirmCancelLine() {
            await this.run(async () => {
                const f = this.cancelForm;
                const result = await this.api('POST', this.url('cancelLine', this.order.id, f.line.id), { quantity: Number(f.quantity), reason: f.reason });
                this.handlePrint(result);
                this.setOrder(result.order);
                this.modal = null;
                this.refreshQuote();
            });
        },
        async toggleComplimentary(line) {
            await this.run(async () => {
                const result = await this.api('POST', this.url('complimentary', this.order.id, line.id), { complimentary: !line.is_complimentary });
                this.setOrder(result.order);
                this.refreshQuote();
            });
        },
        async confirmCancelOrder() {
            if (!this.order) { this.showFloor(); this.modal = null; return; }
            await this.run(async () => {
                this.handlePrint(await this.api('POST', this.url('cancel', this.order.id), { reason: this.orderCancelReason }));
                this.modal = null;
                this.toast('Order cancelled.', 'success');
                this.showFloor();
            });
        },
        async simple(action, message) {
            await this.run(async () => {
                const result = await this.api('POST', this.url(action, this.order.id), {});
                this.setOrder(result.order);
                this.handlePrint(result);
                this.toast(message, 'success');
            });
        },
        async moveTo(table) {
            await this.run(async () => {
                const result = await this.api('POST', this.url('move', this.order.id), { table_id: table.id });
                this.setOrder(result.order);
                this.modal = null;
                this.toast(`Moved to table ${table.name}.`, 'success');
            });
        },
        async mergeFrom(tableOrOrder) {
            await this.run(async () => {
                const result = await this.api('POST', this.url('merge', this.order.id), { source_order_id: tableOrOrder.order_id ?? tableOrOrder.id });
                this.setOrder(result.order);
                this.modal = null;
                this.toast('Orders merged.', 'success');
            });
        },
        async saveDetails() {
            if (this.order) {
                await this.run(async () => { this.setOrder((await this.api('POST', this.url('details', this.order.id), this.details)).order); });
            }
            this.modal = null;
        },
        async toggleStock(item) {
            if (!this.can('menu.availability')) return;
            await this.run(async () => {
                const result = await this.api('POST', this.routes.availability.replace('__ITEM__', item.id));
                item.out_of_stock = result.out_of_stock;
                this.toast(`${item.name} marked ${item.out_of_stock ? 'out of stock' : 'available'}.`, 'success');
            });
        },

        // ---------- keyboard ----------
        onKey(e) {
            if (e.key === 'Escape') { if (this.modal) { this.modal = null; } else if (this.view === 'order') { this.showFloor(); } return; }
            if (this.modal) { if (e.key === 'Enter' && this.modal === 'item' && e.target.tagName !== 'TEXTAREA') { e.preventDefault(); this.confirmItem(); } return; }
            const keys = { F2: () => this.save('kot'), F3: () => this.save('bill'), F4: () => this.openSettle(), F6: () => this.showFloor(),
                F7: () => this.startDraft('pickup'), F8: () => this.startDraft('delivery') };
            if (keys[e.key]) { e.preventDefault(); if (this.view === 'order' || ['F6', 'F7', 'F8'].includes(e.key)) keys[e.key](); return; }
            if (e.key === '/' && this.view === 'order' && document.activeElement !== this.$refs.search) { e.preventDefault(); this.$refs.search?.focus(); }
        },
        searchEnter() {
            const first = this.visibleItems[0];
            if (first) { this.tapItem(first); this.search = ''; }
        },
    };
}
