<x-layouts.app help="dayend" title="Day-end report">
    <x-page-header title="Day-end report" :subtitle="$day->business_date->format('l, d M Y')">
        <button onclick="window.print()" class="btn btn-sm btn-outline-secondary d-print-none"><i class="bi bi-printer"></i> Print</button>
        <a href="{{ route('billing.day.index') }}" class="btn btn-sm btn-light d-print-none">Back</a>
    </x-page-header>

    <div class="card" style="max-width: 640px">
        <div class="card-body small">
            <table class="table table-sm">
                <tr><td>Opened</td><td class="text-end">{{ $day->opened_at->format('d M Y, h:i A') }}</td></tr>
                <tr><td>Closed</td><td class="text-end">{{ $day->closed_at?->format('d M Y, h:i A') ?? 'Still open' }}</td></tr>
                <tr><td>Orders settled</td><td class="text-end">{{ $summary['orders'] }}</td></tr>
                <tr><td>Orders cancelled</td><td class="text-end">{{ $summary['cancelled_orders'] }}</td></tr>
            </table>
            <h6 class="mt-3">Sales</h6>
            <table class="table table-sm">
                <tr><td>Gross sales</td><td class="text-end">₹{{ number_format($summary['gross_sales'], 2) }}</td></tr>
                <tr><td>Discounts</td><td class="text-end">− ₹{{ number_format($summary['discounts'], 2) }}</td></tr>
                <tr><td>Service charge</td><td class="text-end">₹{{ number_format($summary['service_charge'], 2) }}</td></tr>
                @foreach ($summary['taxes'] as $name => $amount)<tr><td>{{ $name }}</td><td class="text-end">₹{{ number_format($amount, 2) }}</td></tr>@endforeach
                <tr><td>Round off</td><td class="text-end">{{ rupees($summary['round_off']) }}</td></tr>
                <tr class="fw-bold"><td>Net sales</td><td class="text-end">₹{{ number_format($summary['net_sales'], 2) }}</td></tr>
            </table>
            <h6 class="mt-3">By order type</h6>
            <table class="table table-sm">
                @foreach ($summary['by_order_type'] as $type => $row)<tr><td>{{ $type }} ({{ $row['orders'] }})</td><td class="text-end">₹{{ number_format($row['amount'], 2) }}</td></tr>@endforeach
            </table>
            <h6 class="mt-3">By payment</h6>
            <table class="table table-sm">
                @foreach ($summary['by_payment'] as $method => $amount)<tr><td>{{ \Modules\Billing\Enums\PaymentMethod::from($method)->label() }}</td><td class="text-end">₹{{ number_format($amount, 2) }}</td></tr>@endforeach
            </table>
            <h6 class="mt-3">Cash</h6>
            <table class="table table-sm mb-0">
                <tr><td>Opening cash</td><td class="text-end">₹{{ number_format($summary['opening_cash'], 2) }}</td></tr>
                <tr><td>Cash sales</td><td class="text-end">₹{{ number_format($summary['cash_sales'], 2) }}</td></tr>
                <tr><td>Cash in</td><td class="text-end">₹{{ number_format($summary['cash_in'], 2) }}</td></tr>
                <tr><td>Cash out &amp; expenses</td><td class="text-end">− ₹{{ number_format($summary['cash_out'], 2) }}</td></tr>
                <tr class="fw-semibold"><td>Expected in drawer</td><td class="text-end">₹{{ number_format($summary['expected_cash'], 2) }}</td></tr>
                @isset($summary['counted_cash'])
                    <tr><td>Counted</td><td class="text-end">₹{{ number_format($summary['counted_cash'], 2) }}</td></tr>
                    <tr class="{{ abs($summary['cash_difference']) < 0.01 ? 'text-success' : 'text-danger' }} fw-semibold"><td>Difference</td><td class="text-end">{{ rupees($summary['cash_difference']) }}</td></tr>
                @endisset
            </table>
            @if (! empty($summary['note']))<p class="mt-3 mb-0"><strong>Note:</strong> {{ $summary['note'] }}</p>@endif
        </div>
    </div>
</x-layouts.app>
