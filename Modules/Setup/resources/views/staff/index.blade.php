<x-layouts.app help="staff" title="Staff">
    <x-page-header title="Staff" subtitle="People who can sign in to {{ $currentTenant?->name }}">
        <a href="{{ route('setup.roles.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-shield-check"></i> Roles</a>
        <a href="{{ route('setup.staff.create') }}" class="btn btn-sm btn-primary"><i class="bi bi-plus-lg"></i> Add staff</a>
    </x-page-header>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead><tr><th>Name</th><th>Username</th><th>Role</th><th>Works at</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @foreach ($staff as $person)
                    <tr class="{{ $person->is_active ? '' : 'text-secondary' }}">
                        <td>
                            <span class="fw-semibold">{{ $person->name }}</span>
                            @if ($person->is(auth()->user()))<span class="badge text-bg-light border">You</span>@endif
                            @if ($person->phone)<div class="small text-secondary">{{ $person->phone }}</div>@endif
                        </td>
                        <td><code>{{ $person->username }}</code></td>
                        <td><span class="badge text-bg-info">{{ $person->role?->name ?? 'No role' }}</span></td>
                        <td class="small">{{ $person->outlet_id ? ($outlets[$person->outlet_id] ?? '—') : 'All outlets' }}</td>
                        <td><span class="badge {{ $person->is_active ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $person->is_active ? 'Active' : 'Deactivated' }}</span></td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('setup.staff.edit', $person) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil"></i></a>
                            @unless ($person->is(auth()->user()))
                                <x-delete-button :action="route('setup.staff.destroy', $person)" confirm="Remove {{ $person->name }}? They can no longer sign in. Their past orders are kept." />
                            @endunless
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
</x-layouts.app>
