<x-layouts.app help="setup" :title="$group->exists ? 'Edit tax group' : 'Add tax group'">
    <x-page-header :title="$group->exists ? 'Edit tax group' : 'Add tax group'" />

    <form method="POST" action="{{ $group->exists ? route('setup.tax-groups.update', $group) : route('setup.tax-groups.store') }}"
          class="card" style="max-width: 560px"
          x-data="{ rows: {{ Js::from(old('components', $group->components ?? [])) }} }">
        @csrf @if ($group->exists) @method('PUT') @endif
        <div class="card-body">
            <x-form.input name="name" label="Name" :value="$group->name" placeholder="e.g. GST 5%" required />

            <label class="form-label">Taxes</label>
            <template x-for="(row, i) in rows" :key="i">
                <div class="d-flex gap-2 mb-2">
                    <input class="form-control" :name="`components[${i}][name]`" x-model="row.name" placeholder="CGST" required>
                    <div class="input-group" style="max-width: 160px">
                        <input type="number" step="0.001" min="0" class="form-control" :name="`components[${i}][rate]`" x-model="row.rate" placeholder="2.5" required>
                        <span class="input-group-text">%</span>
                    </div>
                    <button type="button" class="btn btn-outline-danger" @click="rows.splice(i, 1)"><i class="bi bi-x-lg"></i></button>
                </div>
            </template>
            <button type="button" class="btn btn-sm btn-outline-primary" @click="rows.push({ name: '', rate: '' })"><i class="bi bi-plus-lg"></i> Add tax</button>
            <div class="form-text">Within a state, GST splits equally into CGST and SGST. Leave empty for tax-free items.</div>
            @if ($errors->has('components.*'))
                <div class="text-danger small mt-2">{{ $errors->first('components.*') }}</div>
            @endif
        </div>
        <div class="card-footer bg-white d-flex gap-2">
            <button class="btn btn-primary"><i class="bi bi-check-lg"></i> Save</button>
            <a href="{{ route('setup.tax-groups.index') }}" class="btn btn-light">Cancel</a>
        </div>
    </form>
</x-layouts.app>
