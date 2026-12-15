<x-layouts.app help="menu" title="Add-ons">
    @php $canManage = auth()->user()->can('menu.manage'); @endphp
    <x-page-header title="Add-ons" subtitle="Extras customers can pick with an item: toppings, dips, extra cheese…">
        @if ($canManage)
            <a href="{{ route('menu.addon-groups.create') }}" class="btn btn-sm btn-primary"><i class="bi bi-plus-lg"></i> Add group</a>
        @endif
    </x-page-header>

    <div class="row g-3">
        @forelse ($groups as $group)
            <div class="col-md-6 col-xl-4">
                <div class="card h-100">
                    <div class="card-header bg-white d-flex align-items-center gap-2">
                        <div class="me-auto">
                            <div class="fw-semibold">{{ $group->name }}</div>
                            <div class="small text-secondary">{{ $group->selectionHint() }} · used by {{ $usage[$group->id] ?? 0 }} items</div>
                        </div>
                        @if ($canManage)
                            <a href="{{ route('menu.addon-groups.edit', $group) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil"></i></a>
                            <x-delete-button :action="route('menu.addon-groups.destroy', $group)" confirm="Delete {{ $group->name }}? It will be removed from all items." />
                        @endif
                    </div>
                    <ul class="list-group list-group-flush small">
                        @foreach ($group->addons as $addon)
                            <li class="list-group-item d-flex align-items-center gap-2 {{ $addon->is_active ? '' : 'text-secondary' }}">
                                <x-food-mark :type="$addon->food_type" />
                                <span class="me-auto">{{ $addon->name }}</span>
                                <span>{{ (float) $addon->price ? '₹'.number_format($addon->price, 2) : 'Free' }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @empty
            <div class="col-12"><div class="card"><x-empty-state icon="bi-plus-square" title="No add-on groups yet" text="For example: Extra Toppings (cheese, olives, jalapeños) or Choose Your Dip." /></div></div>
        @endforelse
    </div>
</x-layouts.app>
