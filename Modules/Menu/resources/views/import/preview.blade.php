<x-layouts.app help="menu" title="Import preview">
    @php
        $creates = collect($plan['items'])->where('action', 'create')->count();
        $updates = collect($plan['items'])->where('action', 'update')->count();
        $cards = [
            ['New items', $creates, 'bi-plus-circle', 'success'],
            ['Items to update', $updates, 'bi-arrow-repeat', 'primary'],
            ['New categories', count($plan['new_categories']), 'bi-folder-plus', 'secondary'],
            ['Rows skipped', count($plan['errors']), 'bi-exclamation-triangle', 'danger'],
        ];
    @endphp
    <x-page-header title="Import preview" subtitle="{{ $fileName }}: check this before importing" />

    <div class="row g-3 mb-3">
        @foreach ($cards as [$label, $n, $icon, $color])
            <div class="col-6 col-lg-3">
                <div class="card"><div class="card-body d-flex align-items-center gap-3">
                    <i class="bi {{ $icon }} fs-3 text-{{ $color }}"></i>
                    <div><div class="fs-4 fw-semibold lh-1">{{ $n }}</div><div class="small text-secondary">{{ $label }}</div></div>
                </div></div>
            </div>
        @endforeach
    </div>

    @if ($plan['new_categories'] || $plan['new_stations'] || $plan['new_tax_groups'] || $unmapped)
        <div class="alert alert-light border small">
            @if ($plan['new_categories'])<div><strong>New categories:</strong> {{ implode(', ', $plan['new_categories']) }}</div>@endif
            @if ($plan['new_stations'])<div><strong>New kitchen stations:</strong> {{ implode(', ', $plan['new_stations']) }}</div>@endif
            @if ($plan['new_tax_groups'])<div><strong>New tax groups:</strong> {{ collect($plan['new_tax_groups'])->pluck('name')->join(', ') }}</div>@endif
            @if ($unmapped)<div class="text-secondary"><strong>Columns ignored:</strong> {{ implode(', ', $unmapped) }}</div>@endif
        </div>
    @endif

    @if ($plan['errors'])
        <div class="card border-danger mb-3">
            <div class="card-header bg-white text-danger fw-semibold">Rows that will be skipped</div>
            <ul class="list-group list-group-flush small">
                @foreach ($plan['errors'] as $error)
                    <li class="list-group-item">Row {{ $error['row'] }}: {{ $error['message'] }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card mb-3">
        <div class="table-responsive" style="max-height: 480px">
            <table class="table table-sm align-middle mb-0">
                <thead class="sticky-top bg-white"><tr><th></th><th>Item</th><th>Category</th><th>Code</th><th>Variations</th><th class="text-end">Price</th></tr></thead>
                <tbody>
                @foreach ($plan['items'] as $row)
                    <tr>
                        <td><span class="badge {{ $row['action'] === 'create' ? 'text-bg-success' : 'text-bg-primary' }}">{{ $row['action'] === 'create' ? 'New' : 'Update' }}</span></td>
                        <td><div class="d-flex align-items-center gap-2"><x-food-mark :type="$row['food_type']" /> {{ $row['name'] }}</div></td>
                        <td>{{ $row['category'] }}</td>
                        <td><code>{{ $row['short_code'] }}</code></td>
                        <td class="small">{{ collect($row['variations'])->map(fn ($v) => $v['name'].' ₹'.$v['price'])->join(' · ') }}</td>
                        <td class="text-end">₹{{ $row['price'] }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <form method="POST" action="{{ route('menu.import.commit') }}" class="d-flex gap-2">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <button class="btn btn-primary" @disabled(empty($plan['items']))><i class="bi bi-check-lg"></i> Import {{ count($plan['items']) }} items</button>
        <a href="{{ route('menu.import.show') }}" class="btn btn-light">Cancel</a>
    </form>
</x-layouts.app>
