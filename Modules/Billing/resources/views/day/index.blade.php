<x-layouts.app help="dayend" title="Day end & cash">
    <x-page-header title="Day end & cash" :subtitle="$day ? 'Business day '.$day->business_date->format('D, d M Y').' · opened '.$day->opened_at->format('h:i A') : 'No day open. It opens with the first order.'" />

    @if ($summary)
        <div class="row g-3 mb-3">
            @foreach ([['Net sales', '₹'.number_format($summary['net_sales'], 2), 'bi-currency-rupee'], ['Orders', $summary['orders'], 'bi-receipt'], ['Running', $summary['running_orders'], 'bi-hourglass-split'], ['Expected cash', '₹'.number_format($summary['expected_cash'], 2), 'bi-cash-stack']] as [$label, $value, $icon])
                <div class="col-6 col-lg-3">
                    <div class="card"><div class="card-body d-flex align-items-center gap-3">
                        <i class="bi {{ $icon }} fs-3 text-primary"></i>
                        <div><div class="fs-5 fw-semibold lh-1">{{ $value }}</div><div class="small text-secondary">{{ $label }}</div></div>
                    </div></div>
                </div>
            @endforeach
        </div>
    @endif

    <div class="row g-3">
        <div class="col-lg-7">
            @if ($summary)
                <div class="card mb-3">
                    <div class="card-header bg-white fw-semibold">Today so far</div>
                    <div class="card-body row small">
                        <div class="col-md-6">
                            <table class="table table-sm mb-3">
                                <tr><td>Gross sales</td><td class="text-end">₹{{ number_format($summary['gross_sales'], 2) }}</td></tr>
                                <tr><td>Discounts</td><td class="text-end">− ₹{{ number_format($summary['discounts'], 2) }}</td></tr>
                                <tr><td>Service charge</td><td class="text-end">₹{{ number_format($summary['service_charge'], 2) }}</td></tr>
                                @foreach ($summary['taxes'] as $name => $amount)<tr><td>{{ $name }}</td><td class="text-end">₹{{ number_format($amount, 2) }}</td></tr>@endforeach
                                <tr><td>Round off</td><td class="text-end">{{ rupees($summary['round_off']) }}</td></tr>
                                <tr class="fw-semibold"><td>Net sales</td><td class="text-end">₹{{ number_format($summary['net_sales'], 2) }}</td></tr>
                            </table>
                        </div>
                        <div class="col-md-6">
                            <table class="table table-sm mb-3">
                                @forelse ($summary['by_payment'] as $method => $amount)
                                    <tr><td>{{ \Modules\Billing\Enums\PaymentMethod::from($method)->label() }}</td><td class="text-end">₹{{ number_format($amount, 2) }}</td></tr>
                                @empty
                                    <tr><td class="text-secondary">No payments yet</td></tr>
                                @endforelse
                            </table>
                            <table class="table table-sm mb-0">
                                <tr><td>Opening cash</td><td class="text-end">₹{{ number_format($summary['opening_cash'], 2) }}</td></tr>
                                <tr><td>+ Cash sales</td><td class="text-end">₹{{ number_format($summary['cash_sales'], 2) }}</td></tr>
                                <tr><td>+ Cash in</td><td class="text-end">₹{{ number_format($summary['cash_in'], 2) }}</td></tr>
                                <tr><td>− Cash out &amp; expenses</td><td class="text-end">₹{{ number_format($summary['cash_out'], 2) }}</td></tr>
                                <tr class="fw-semibold"><td>Cash in drawer</td><td class="text-end">₹{{ number_format($summary['expected_cash'], 2) }}</td></tr>
                            </table>
                        </div>
                    </div>
                </div>
            @endif

            <div class="card mb-3">
                <div class="card-header bg-white fw-semibold">Cash in / out</div>
                <div class="card-body">
                    <div class="row g-2 mb-3">
                        <form method="POST" action="{{ route('billing.day.opening-cash') }}" class="col-md-5 d-flex gap-2">
                            @csrf
                            <input type="number" step="0.01" min="0" name="opening_cash" value="{{ $day?->opening_cash }}" class="form-control form-control-sm" placeholder="Opening cash">
                            <button class="btn btn-sm btn-outline-primary text-nowrap">Set opening</button>
                        </form>
                    </div>
                    @can('cash.inout')
                        <form method="POST" action="{{ route('billing.day.cash') }}" class="row g-2 align-items-end mb-3">
                            @csrf
                            <div class="col-md-3"><select name="type" class="form-select form-select-sm">@foreach (\Modules\Billing\Models\CashEntry::TYPES as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></div>
                            <div class="col-md-3"><input type="number" step="0.01" min="0" name="amount" class="form-control form-control-sm @error('amount') is-invalid @enderror" placeholder="Amount" required></div>
                            <div class="col-md-4"><input name="reason" class="form-control form-control-sm @error('reason') is-invalid @enderror" placeholder="Reason, e.g. milk, change float" required></div>
                            <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Add</button></div>
                        </form>
                    @endcan
                    <table class="table table-sm small mb-0">
                        @forelse ($cashEntries as $entry)
                            <tr>
                                <td>{{ $entry->created_at->format('h:i A') }}</td>
                                <td>{{ \Modules\Billing\Models\CashEntry::TYPES[$entry->type] }}</td>
                                <td>{{ $entry->reason }}</td>
                                <td class="text-end {{ $entry->type === 'in' ? 'text-success' : 'text-danger' }}">{{ $entry->type === 'in' ? '+' : '−' }} ₹{{ number_format($entry->amount, 2) }}</td>
                            </tr>
                        @empty
                            <tr><td class="text-secondary">No cash entries today.</td></tr>
                        @endforelse
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            @if ($day)
                <div class="card mb-3">
                    <div class="card-header bg-white fw-semibold">Day end</div>
                    <div class="card-body">
                        @if ($running->isNotEmpty())
                            <div class="alert alert-warning small">
                                Settle or cancel these first:
                                @foreach ($running as $o)
                                    <a href="{{ route('pos.index', ['order' => $o->id]) }}" class="badge text-bg-warning text-decoration-none">{{ $o->label() }}</a>
                                @endforeach
                            </div>
                        @endif
                        @can('cash.day_end')
                            <form method="POST" action="{{ route('billing.day.close') }}" x-data="{ counts: {}, get total() { return Object.entries(this.counts).reduce((s, [v, c]) => s + v * (c || 0), 0) } }"
                                  data-confirm="Close the day? This cannot be undone.">
                                @csrf
                                <label class="form-label small fw-semibold">Count the cash in the drawer</label>
                                <div class="row g-2 mb-2">
                                    @foreach ($denominations as $note)
                                        <div class="col-4">
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text" style="width: 58px">₹{{ $note }}</span>
                                                <input type="number" min="0" name="denominations[{{ $note }}]" class="form-control" x-model.number="counts[{{ $note }}]" placeholder="0">
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                                <div class="d-flex fw-semibold mb-1"><span class="me-auto">Counted</span><span x-text="'₹' + total.toLocaleString('en-IN', { minimumFractionDigits: 2 })"></span></div>
                                <div class="d-flex small mb-3" :class="Math.abs(total - {{ $summary['expected_cash'] }}) < 0.01 ? 'text-success' : 'text-danger'">
                                    <span class="me-auto">Difference from expected</span><span x-text="((total - {{ $summary['expected_cash'] }}) < 0 ? '−' : '') + '₹' + Math.abs(total - {{ $summary['expected_cash'] }}).toFixed(2)"></span>
                                </div>
                                <textarea name="note" class="form-control form-control-sm mb-3" rows="2" placeholder="Note (optional)"></textarea>
                                <button class="btn btn-danger w-100" @disabled($running->isNotEmpty())><i class="bi bi-moon-stars"></i> Close the day</button>
                            </form>
                        @else
                            <p class="small text-secondary mb-0">Only managers can run the day end.</p>
                        @endcan
                    </div>
                </div>
            @endif

            <div class="card">
                <div class="card-header bg-white fw-semibold">Past days</div>
                <ul class="list-group list-group-flush small">
                    @forelse ($recent as $past)
                        <a href="{{ route('billing.day.report', $past) }}" class="list-group-item list-group-item-action d-flex">
                            <span class="me-auto">{{ $past->business_date->format('D, d M Y') }}</span>
                            <span>₹{{ number_format($past->summary['net_sales'] ?? 0, 2) }}</span>
                        </a>
                    @empty
                        <li class="list-group-item text-secondary">No closed days yet.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
</x-layouts.app>
