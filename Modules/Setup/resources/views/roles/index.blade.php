<x-layouts.app help="staff" title="Roles">
    <x-page-header title="Roles" subtitle="What each kind of staff member is allowed to do">
        <a href="{{ route('setup.staff.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-people"></i> Staff</a>
        <a href="{{ route('setup.roles.create') }}" class="btn btn-sm btn-primary"><i class="bi bi-plus-lg"></i> Add role</a>
    </x-page-header>

    <div class="card" style="max-width: 760px">
        <table class="table align-middle mb-0">
            <thead><tr><th>Role</th><th>Access</th><th class="text-end">Staff</th><th></th></tr></thead>
            <tbody>
            @foreach ($roles as $role)
                @php $full = in_array('*', $role->permissions ?? [], true); @endphp
                <tr>
                    <td class="fw-semibold">{{ $role->name }} @if ($role->is_system)<span class="badge text-bg-light border">Built in</span>@endif</td>
                    <td class="small">{{ $full ? 'Everything' : count($role->permissions ?? []).' permissions' }}</td>
                    <td class="text-end">{{ $staffCounts[$role->id] ?? 0 }}</td>
                    <td class="text-end text-nowrap">
                        @unless ($full)
                            <a href="{{ route('setup.roles.edit', $role) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil"></i></a>
                        @endunless
                        @unless ($role->is_system)
                            <x-delete-button :action="route('setup.roles.destroy', $role)" confirm="Delete the role {{ $role->name }}?" />
                        @endunless
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</x-layouts.app>
