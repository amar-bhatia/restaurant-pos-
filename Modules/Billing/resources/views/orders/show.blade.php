<x-layouts.app help="orders" :title="'Order #'.$order->order_no">
    <x-page-header :title="'Order #'.$order->order_no.($order->bill_no ? ' · Bill '.$order->bill_no : '')" :subtitle="$order->label().' · '.$order->status->label()">
        @if ($order->status->isRunning())
            <a href="{{ route('pos.index', ['order' => $order->id]) }}" class="btn btn-sm btn-primary">Open on billing screen</a>
        @endif
        @if ($order->bill_no)
            <a href="{{ route('billing.orders.print', [$order, 'bill' => 1, 'duplicate' => 1]) }}" target="_blank" class="btn btn-sm btn-outline-secondary"><i class="bi bi-printer"></i> Print bill</a>
        @endif
    </x-page-header>

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card mb-3">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Item</th><th class="text-end">Qty</th><th class="text-end">Rate</th><th class="text-end">Amount</th></tr></thead>
                    <tbody>
                    @foreach ($order->items as $line)
                        <tr class="{{ $line->activeQuantity() <= 0 ? 'text-secondary text-decoration-line-through' : '' }}">
                            <td>
                                <div class="d-flex align-items-center gap-2"><x-food-mark :type="$line->food_type" /> {{ $line->name }}</div>
                                @if ($line->addons)<div class="small text-secondary ms-4">+ {{ collect($line->addons)->pluck('name')->join(', ') }}</div>@endif
                                @if ($line->note)<div class="small text-secondary ms-4">» {{ $line->note }}</div>@endif
                                @if ((float) $line->cancelled_quantity > 0)<div class="small text-danger ms-4">{{ (float) $line->cancelled_quantity }} cancelled</div>@endif
                            </td>
                            <td class="text-end">{{ $line->activeQuantity() }}</td>
                            <td class="text-end">₹{{ number_format($line->unit_price, 2) }}</td>
                            <td class="text-end">{{ $line->is_complimentary ? 'Free' : '₹'.number_format($line->line_total, 2) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot class="small">
                        <tr><td colspan="3" class="text-end">Sub total</td><td class="text-end">₹{{ number_format($order->sub_total, 2) }}</td></tr>
                        @if ((float) $order->discount_amount > 0)
                            <tr><td colspan="3" class="text-end">Discount {{ $order->discount_reason ? '('.$order->discount_reason.')' : '' }}</td><td class="text-end">− ₹{{ number_format($order->discount_amount, 2) }}</td></tr>
                        @endif
                        @if ((float) $order->service_charge_amount > 0)
                            <tr><td colspan="3" class="text-end">Service charge</td><td class="text-end">₹{{ number_format($order->service_charge_amount, 2) }}</td></tr>
                        @endif
                        @foreach ($order->tax_breakdown ?? [] as $tax)
                            <tr><td colspan="3" class="text-end">{{ $tax['name'] }} {{ $tax['rate'] }}%</td><td class="text-end">₹{{ number_format($tax['amount'], 2) }}</td></tr>
                        @endforeach
                        @if ((float) $order->round_off != 0)
                            <tr><td colspan="3" class="text-end">Round off</td><td class="text-end">{{ rupees($order->round_off) }}</td></tr>
                        @endif
                        <tr class="fw-bold fs-6"><td colspan="3" class="text-end">Total</td><td class="text-end">₹{{ number_format($order->grand_total, 2) }}</td></tr>
                    </tfoot>
                </table>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card mb-3">
                <div class="card-header bg-white fw-semibold">Details</div>
                <ul class="list-group list-group-flush small">
                    <li class="list-group-item d-flex"><span class="me-auto text-secondary">Opened</span>{{ $order->created_at->format('d M, h:i A') }}</li>
                    @if ($order->billed_at)<li class="list-group-item d-flex"><span class="me-auto text-secondary">Billed</span>{{ $order->billed_at->format('d M, h:i A') }}</li>@endif
                    @if ($order->settled_at)<li class="list-group-item d-flex"><span class="me-auto text-secondary">Settled</span>{{ $order->settled_at->format('d M, h:i A') }}</li>@endif
                    @if ($order->captain)<li class="list-group-item d-flex"><span class="me-auto text-secondary">Captain</span>{{ $order->captain->name }}</li>@endif
                    @if ($order->customer_name || $order->customer_phone)<li class="list-group-item d-flex"><span class="me-auto text-secondary">Customer</span>{{ trim($order->customer_name.' '.$order->customer_phone) }}</li>@endif
                    @if ($order->cancel_reason)<li class="list-group-item text-danger">Cancelled: {{ $order->cancel_reason }}</li>@endif
                </ul>
            </div>
            @if ($order->payments->isNotEmpty())
                <div class="card mb-3">
                    <div class="card-header bg-white fw-semibold">Payments</div>
                    <ul class="list-group list-group-flush small">
                        @foreach ($order->payments as $payment)
                            <li class="list-group-item d-flex"><span class="me-auto">{{ $payment->method->label() }} {{ $payment->reference ? '· '.$payment->reference : '' }}</span>₹{{ number_format($payment->amount, 2) }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            <div class="card">
                <div class="card-header bg-white fw-semibold">KOTs</div>
                <ul class="list-group list-group-flush small">
                    @forelse ($order->kots as $kot)
                        <li class="list-group-item">
                            <span class="fw-semibold">#{{ $kot->kot_no }}</span> {{ $kot->station?->name ?? 'Kitchen' }}
                            @if ($kot->type === 'cancel')<span class="badge text-bg-danger">Cancellation</span>@endif
                            <span class="text-secondary">· {{ $kot->created_at->format('h:i A') }}</span>
                            <a href="{{ route('billing.orders.print', [$order, 'kots' => [$kot->id]]) }}" target="_blank" class="float-end"><i class="bi bi-printer"></i> Print</a>
                            <div class="text-secondary">{{ collect($kot->lines)->map(fn ($l) => $l['quantity'].' × '.$l['name'])->join(', ') }}</div>
                        </li>
                    @empty
                        <li class="list-group-item text-secondary">None</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
</x-layouts.app>
