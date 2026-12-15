<x-layouts.app help="orders" title="Orders">
    <x-page-header title="Orders" :subtitle="$day ? 'Business day '.$day->business_date->format('D, d M Y').($day->isOpen() ? ' (open)' : '') : 'No orders yet'">
        <a href="{{ route('pos.index') }}" class="btn btn-sm btn-primary"><i class="bi bi-display"></i> Billing screen</a>
    </x-page-header>

    <form class="d-flex flex-wrap gap-2 mb-3">
        <input type="date" name="date" value="{{ request('date', $day?->business_date->toDateString()) }}" class="form-control form-control-sm" style="max-width: 170px" onchange="this.form.submit()">
        <select name="status" class="form-select form-select-sm" style="max-width: 160px" onchange="this.form.submit()">
            <option value="">All statuses</option>
            @foreach ($statuses as $value => $label)
                <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <input name="q" value="{{ request('q') }}" class="form-control form-control-sm" style="max-width: 240px" placeholder="Bill no, order no, customer">
        <button class="btn btn-sm btn-light border"><i class="bi bi-search"></i></button>
    </form>

    <div class="card">
        @if ($orders->isEmpty())
            <x-empty-state icon="bi-receipt" title="No orders" text="Orders taken on the billing screen show up here." />
        @else
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead><tr><th>Order</th><th>Bill</th><th>Type</th><th>Customer</th><th>Status</th><th>Paid by</th><th class="text-end">Total</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($orders as $order)
                        <tr class="{{ $order->status->value === 'cancelled' ? 'text-secondary' : '' }}">
                            <td class="fw-semibold">#{{ $order->order_no }}</td>
                            <td>{{ $order->bill_no ?? '—' }}</td>
                            <td>{{ $order->label() }}</td>
                            <td class="small">{{ trim($order->customer_name.' '.$order->customer_phone) ?: '—' }}</td>
                            <td>
                                <span @class(['badge', 'text-bg-primary' => $order->status->value === 'open', 'text-bg-success' => $order->status->value === 'settled',
                                    'text-bg-info' => $order->status->value === 'billed', 'text-bg-secondary' => $order->status->value === 'cancelled'])>{{ $order->status->label() }}</span>
                            </td>
                            <td class="small">{{ $order->payments->map(fn ($p) => $p->method->label())->unique()->join(', ') ?: '—' }}</td>
                            <td class="text-end">₹{{ number_format($order->grand_total, 2) }}</td>
                            <td class="text-end text-nowrap">
                                @if ($order->status->isRunning())
                                    <a href="{{ route('pos.index', ['order' => $order->id]) }}" class="btn btn-sm btn-outline-primary">Open</a>
                                @endif
                                <a href="{{ route('billing.orders.show', $order) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-eye"></i></a>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="fw-semibold">
                            <td colspan="6">Settled: {{ $orders->where('status', \Modules\Billing\Enums\OrderStatus::Settled)->count() }} orders</td>
                            <td class="text-end">₹{{ number_format($orders->where('status', \Modules\Billing\Enums\OrderStatus::Settled)->sum('grand_total'), 2) }}</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        @endif
    </div>
</x-layouts.app>
