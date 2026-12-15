<x-layouts.app help="setup" title="Taxes">
    <x-page-header title="Taxes" subtitle="Tax groups applied to menu items">
        <a href="{{ route('setup.tax-groups.create') }}" class="btn btn-sm btn-primary"><i class="bi bi-plus-lg"></i> Add tax group</a>
    </x-page-header>

    <div class="card" style="max-width: 760px">
        <table class="table align-middle mb-0">
            <thead><tr><th>Name</th><th>Components</th><th class="text-end">Total</th><th class="text-end">Items</th><th></th></tr></thead>
            <tbody>
            @forelse ($groups as $group)
                <tr>
                    <td class="fw-semibold">{{ $group->name }}</td>
                    <td>
                        @forelse ($group->components as $c)
                            <span class="badge text-bg-light border">{{ $c['name'] }} {{ rtrim(rtrim(number_format($c['rate'], 3), '0'), '.') }}%</span>
                        @empty
                            <span class="text-secondary small">No tax</span>
                        @endforelse
                    </td>
                    <td class="text-end">{{ rtrim(rtrim(number_format($group->totalRate(), 3), '0'), '.') }}%</td>
                    <td class="text-end">{{ $itemCounts[$group->id] ?? 0 }}</td>
                    <td class="text-end text-nowrap">
                        <a href="{{ route('setup.tax-groups.edit', $group) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil"></i></a>
                        <x-delete-button :action="route('setup.tax-groups.destroy', $group)" confirm="Delete {{ $group->name }}?" />
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-secondary">No tax groups.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</x-layouts.app>
