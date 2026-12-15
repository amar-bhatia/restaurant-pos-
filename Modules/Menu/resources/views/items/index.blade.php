<x-layouts.app help="menu" title="Menu items">
    @php $canManage = auth()->user()->can('menu.manage'); @endphp
    <x-page-header title="Menu items" :subtitle="$items->total().' items'">
        @if ($canManage)
            <a href="{{ route('menu.items.create', ['category' => request('category')]) }}" class="btn btn-sm btn-primary"><i class="bi bi-plus-lg"></i> Add item</a>
        @endif
    </x-page-header>

    <div class="row g-3">
        <div class="col-lg-3">
            <div class="list-group small">
                <a href="{{ route('menu.items.index', request()->except('category', 'page')) }}" class="list-group-item list-group-item-action d-flex {{ request('category') ? '' : 'active' }}">
                    <span class="me-auto">All categories</span><span>{{ $counts->sum() }}</span>
                </a>
                @foreach ($categories as $category)
                    <a href="{{ route('menu.items.index', ['category' => $category->id] + request()->except('category', 'page')) }}"
                       class="list-group-item list-group-item-action d-flex {{ request('category') === $category->id ? 'active' : '' }}">
                        <span class="me-auto {{ $category->parent_id ? 'ps-3' : '' }}">{{ $category->name }}</span><span>{{ $counts[$category->id] ?? 0 }}</span>
                    </a>
                @endforeach
            </div>
            @if ($categories->isEmpty())
                <div class="small text-secondary mt-2">No categories yet. <a href="{{ route('menu.categories.index') }}">Add one</a> first.</div>
            @endif
        </div>
        <div class="col-lg-9">
            <form class="d-flex flex-wrap gap-2 mb-2">
                @if (request('category'))<input type="hidden" name="category" value="{{ request('category') }}">@endif
                <input name="q" value="{{ request('q') }}" class="form-control form-control-sm" style="max-width: 260px" placeholder="Search name or short code">
                <select name="food_type" class="form-select form-select-sm" style="max-width: 140px" onchange="this.form.submit()">
                    <option value="">All types</option>
                    @foreach (\App\Core\Enums\FoodType::options() as $v => $l)<option value="{{ $v }}" @selected(request('food_type') === $v)>{{ $l }}</option>@endforeach
                </select>
                <select name="status" class="form-select form-select-sm" style="max-width: 140px" onchange="this.form.submit()">
                    <option value="">Any status</option>
                    <option value="active" @selected(request('status') === 'active')>Active</option>
                    <option value="inactive" @selected(request('status') === 'inactive')>Inactive</option>
                </select>
                <button class="btn btn-sm btn-light border"><i class="bi bi-search"></i></button>
            </form>

            <div class="card">
                @if ($items->isEmpty())
                    <x-empty-state icon="bi-journal-text" title="No items found" text="Add items one by one, or import your whole menu from Excel.">
                        @if ($canManage)
                            <a href="{{ route('menu.import.show') }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-file-earmark-spreadsheet"></i> Import from Excel</a>
                        @endif
                    </x-empty-state>
                @else
                    <table class="table table-hover align-middle mb-0">
                        <thead><tr><th>Item</th><th>Code</th><th>Category</th><th class="text-end">Price</th><th>Tax</th><th>Station</th><th>Status</th><th></th></tr></thead>
                        <tbody>
                        @foreach ($items as $item)
                            <tr class="{{ $item->is_active ? '' : 'text-secondary' }}">
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <x-food-mark :type="$item->food_type" />
                                        <span class="fw-semibold">{{ $item->name }}</span>
                                    </div>
                                    @if ($item->variations->isNotEmpty())
                                        <div class="small text-secondary ms-4">{{ $item->variations->map(fn ($v) => $v->name.' ₹'.number_format($v->price, 0))->join(' · ') }}</div>
                                    @endif
                                </td>
                                <td><code>{{ $item->short_code }}</code></td>
                                <td>{{ $item->category?->name }}</td>
                                <td class="text-end text-nowrap">{{ $item->variations->isNotEmpty() ? 'from ' : '' }}₹{{ number_format($item->price, 2) }}</td>
                                <td class="small">{{ $item->taxGroup?->name ?? '—' }}</td>
                                <td class="small">{{ $item->station?->name ?? '—' }}</td>
                                <td>
                                    @if ($canManage)
                                        <form method="POST" action="{{ route('menu.items.toggle', $item) }}">@csrf @method('PATCH')
                                            <div class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" onchange="this.form.submit()" @checked($item->is_active) title="Active"></div>
                                        </form>
                                    @else
                                        <span class="badge {{ $item->is_active ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $item->is_active ? 'Active' : 'Off' }}</span>
                                    @endif
                                </td>
                                <td class="text-end text-nowrap">
                                    @if ($canManage)
                                        <a href="{{ route('menu.items.edit', $item) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil"></i></a>
                                        <x-delete-button :action="route('menu.items.destroy', $item)" confirm="Delete {{ $item->name }}?" />
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
            <div class="mt-3">{{ $items->links('pagination::bootstrap-5') }}</div>
        </div>
    </div>
</x-layouts.app>
