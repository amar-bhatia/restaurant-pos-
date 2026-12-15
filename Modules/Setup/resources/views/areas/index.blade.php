<x-layouts.app help="setup" title="Areas & tables">
    <x-page-header title="Areas & tables" subtitle="Sections of {{ $currentOutlet?->name }} and the tables in each">
        <form method="POST" action="{{ route('setup.areas.store') }}" class="d-flex gap-2">
            @csrf
            <input name="name" class="form-control form-control-sm @error('name') is-invalid @enderror" placeholder="New area, e.g. AC Hall" required>
            <button class="btn btn-sm btn-primary text-nowrap"><i class="bi bi-plus-lg"></i> Add area</button>
        </form>
    </x-page-header>
    @error('name')<div class="text-danger small mb-2">{{ $message }}</div>@enderror

    <div x-data="{ edit: null }">
        @forelse ($areas as $area)
            <div class="card mb-3">
                <div class="card-header bg-white d-flex align-items-center gap-2" x-data="{ renaming: false }">
                    <template x-if="!renaming">
                        <div class="d-flex align-items-center gap-2 me-auto">
                            <span class="fw-semibold">{{ $area->name }}</span>
                            <span class="badge text-bg-light border">{{ $area->tables->count() }} tables</span>
                            @unless ($area->is_active)<span class="badge text-bg-secondary">Inactive</span>@endunless
                        </div>
                    </template>
                    <template x-if="renaming">
                        <form method="POST" action="{{ route('setup.areas.update', $area) }}" class="d-flex gap-2 me-auto">
                            @csrf @method('PUT')
                            <input name="name" value="{{ $area->name }}" class="form-control form-control-sm" required>
                            <input type="hidden" name="is_active" value="0">
                            <div class="form-check form-switch align-self-center text-nowrap">
                                <input class="form-check-input" type="checkbox" name="is_active" value="1" id="act_{{ $area->id }}" @checked($area->is_active)>
                                <label class="form-check-label small" for="act_{{ $area->id }}">Active</label>
                            </div>
                            <button class="btn btn-sm btn-primary">Save</button>
                            <button type="button" class="btn btn-sm btn-light" @click="renaming = false">Cancel</button>
                        </form>
                    </template>
                    <button class="btn btn-sm btn-outline-secondary" @click="renaming = true" x-show="!renaming" title="Rename"><i class="bi bi-pencil"></i></button>
                    <button class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#add-{{ $area->id }}"><i class="bi bi-plus-lg"></i> Tables</button>
                    <x-delete-button :action="route('setup.areas.destroy', $area)" confirm="Delete {{ $area->name }} and all its tables?" />
                </div>
                <div class="collapse {{ old('area_id') === $area->id ? 'show' : '' }}" id="add-{{ $area->id }}">
                    <form method="POST" action="{{ route('setup.tables.store') }}" class="card-body border-bottom bg-light row g-2 align-items-end">
                        @csrf
                        <input type="hidden" name="area_id" value="{{ $area->id }}">
                        <div class="col-auto"><label class="form-label small mb-1">Prefix</label><input name="prefix" value="{{ old('prefix', 'T') }}" class="form-control form-control-sm" style="width: 80px"></div>
                        <div class="col-auto"><label class="form-label small mb-1">From no.</label><input type="number" name="from" value="{{ old('from', ($area->tables->count() + 1)) }}" class="form-control form-control-sm" style="width: 90px" required></div>
                        <div class="col-auto"><label class="form-label small mb-1">To no.</label><input type="number" name="to" value="{{ old('to', $area->tables->count() + 10) }}" class="form-control form-control-sm" style="width: 90px" required></div>
                        <div class="col-auto"><label class="form-label small mb-1">Seats</label><input type="number" name="capacity" value="{{ old('capacity', 4) }}" class="form-control form-control-sm" style="width: 80px" required></div>
                        <div class="col-auto"><button class="btn btn-sm btn-primary">Add tables</button></div>
                        @if (old('area_id') === $area->id)
                            @error('from')<div class="col-12 text-danger small">{{ $message }}</div>@enderror
                        @endif
                        <div class="col-12 form-text mt-1">Prefix "T", from 1 to 10 creates T1 … T10. For a single table, use the same number in both.</div>
                    </form>
                </div>
                <div class="card-body d-flex flex-wrap gap-2">
                    @forelse ($area->tables as $table)
                        <button type="button" class="dining-table {{ $table->is_active ? '' : 'opacity-50' }}" @click="edit = {{ Js::from($table->only('id', 'name', 'capacity', 'area_id', 'is_active')) }}" data-bs-toggle="modal" data-bs-target="#tableModal">
                            <span class="fw-semibold">{{ $table->name }}</span>
                            <span class="small text-secondary"><i class="bi bi-people"></i> {{ $table->capacity }}</span>
                        </button>
                    @empty
                        <span class="text-secondary small">No tables yet.</span>
                    @endforelse
                </div>
            </div>
        @empty
            <div class="card"><x-empty-state icon="bi-grid-3x3-gap" title="No areas yet" text="Create an area such as Main Hall, AC, Garden or Rooftop, then add its tables." /></div>
        @endforelse

        <div class="modal fade" id="tableModal" tabindex="-1">
            <div class="modal-dialog modal-sm">
                <template x-if="edit">
                    <div class="modal-content">
                        <form method="POST" :action="'{{ url('setup/tables') }}/' + edit.id">
                            @csrf @method('PUT')
                            <div class="modal-header"><h5 class="modal-title">Table <span x-text="edit.name"></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                            <div class="modal-body">
                                <div class="mb-3"><label class="form-label">Name</label><input name="name" class="form-control" x-model="edit.name" required></div>
                                <div class="mb-3"><label class="form-label">Seats</label><input type="number" name="capacity" class="form-control" x-model="edit.capacity" min="1" required></div>
                                <div class="mb-3"><label class="form-label">Area</label>
                                    <select name="area_id" class="form-select" x-model="edit.area_id">
                                        @foreach ($areas as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach
                                    </select>
                                </div>
                                <input type="hidden" name="is_active" value="0">
                                <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="tbl_active" :checked="edit.is_active"><label class="form-check-label" for="tbl_active">Active</label></div>
                            </div>
                            <div class="modal-footer justify-content-between">
                                <button type="submit" form="deleteTable" class="btn btn-outline-danger btn-sm"><i class="bi bi-trash"></i> Delete</button>
                                <button class="btn btn-primary">Save</button>
                            </div>
                        </form>
                        <form method="POST" id="deleteTable" :action="'{{ url('setup/tables') }}/' + edit.id" data-confirm="Delete this table?">@csrf @method('DELETE')</form>
                    </div>
                </template>
            </div>
        </div>
    </div>
</x-layouts.app>
