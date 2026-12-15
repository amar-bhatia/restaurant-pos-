<x-layouts.app help="staff" :title="$role->exists ? 'Edit role' : 'Add role'">
    <x-page-header :title="$role->exists ? 'Edit role' : 'Add role'" :subtitle="$role->exists ? $role->name : null" />

    @php $selected = old('permissions', $role->permissions ?? []); $me = auth()->user(); @endphp
    <form method="POST" action="{{ $role->exists ? route('setup.roles.update', $role) : route('setup.roles.store') }}" class="card" style="max-width: 820px">
        @csrf @if ($role->exists) @method('PUT') @endif
        <div class="card-body">
            <x-form.input name="name" label="Role name" :value="$role->name" placeholder="e.g. Supervisor" required style="max-width: 320px" />

            <label class="form-label">Permissions</label>
            @error('permissions')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
            <div class="row g-3">
                @foreach ($groups as $group => $permissions)
                    <div class="col-md-6" x-data="{ checked: {{ Js::from(array_values(array_intersect(array_keys($permissions), $selected))) }}, all: {{ Js::from(array_keys($permissions)) }} }">
                        <div class="border rounded p-3 h-100">
                            <div class="d-flex align-items-center mb-2">
                                <span class="fw-semibold me-auto">{{ $group }}</span>
                                <button type="button" class="btn btn-link btn-sm p-0" @click="checked = checked.length === all.length ? [] : [...all]" x-text="checked.length === all.length ? 'Clear' : 'All'"></button>
                            </div>
                            @foreach ($permissions as $key => $label)
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $key }}" id="p_{{ $key }}" x-model="checked"
                                        @disabled(! $me->hasPermission($key))>
                                    <label class="form-check-label small" for="p_{{ $key }}">{{ $label }}</label>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="form-text mt-2">You can only give permissions you have yourself.</div>
        </div>
        <div class="card-footer bg-white d-flex gap-2">
            <button class="btn btn-primary"><i class="bi bi-check-lg"></i> Save</button>
            <a href="{{ route('setup.roles.index') }}" class="btn btn-light">Cancel</a>
        </div>
    </form>
</x-layouts.app>
