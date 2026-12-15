<x-layouts.app help="menu" :title="$group->exists ? 'Edit add-on group' : 'Add add-on group'">
    <x-page-header :title="$group->exists ? 'Edit add-on group' : 'Add add-on group'" />

    <form method="POST" action="{{ $group->exists ? route('menu.addon-groups.update', $group) : route('menu.addon-groups.store') }}"
          class="card" style="max-width: 760px"
          x-data="{ rows: {{ Js::from($rows ?: [['id' => '', 'name' => '', 'price' => '0', 'food_type' => 'veg', 'is_active' => true]]) }} }">
        @csrf @if ($group->exists) @method('PUT') @endif
        <div class="card-body">
            <div class="row">
                <x-form.input class="col-md-6" name="name" label="Group name" :value="$group->name" placeholder="e.g. Extra Toppings" required />
                <x-form.input class="col-md-3" name="min_select" type="number" min="0" label="Minimum to pick" :value="$group->min_select" />
                <x-form.input class="col-md-3" name="max_select" type="number" min="0" label="Maximum to pick" :value="$group->max_select" help="0 = no limit" />
            </div>

            <label class="form-label">Add-ons</label>
            <template x-for="(row, i) in rows" :key="i">
                <div class="d-flex gap-2 mb-2 align-items-center">
                    <input type="hidden" :name="`addons[${i}][id]`" :value="row.id">
                    <select class="form-select" style="max-width: 120px" :name="`addons[${i}][food_type]`" x-model="row.food_type">
                        @foreach (\App\Core\Enums\FoodType::options() as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
                    </select>
                    <input class="form-control" :name="`addons[${i}][name]`" x-model="row.name" placeholder="e.g. Extra Cheese" required>
                    <div class="input-group" style="max-width: 160px"><span class="input-group-text">₹</span>
                        <input type="number" step="0.01" min="0" class="form-control" :name="`addons[${i}][price]`" x-model="row.price" required></div>
                    <input type="hidden" :name="`addons[${i}][is_active]`" :value="row.is_active ? 1 : 0">
                    <div class="form-check form-switch mb-0" title="Available"><input class="form-check-input" type="checkbox" x-model="row.is_active"></div>
                    <button type="button" class="btn btn-outline-danger" @click="rows.splice(i, 1)"><i class="bi bi-x-lg"></i></button>
                </div>
            </template>
            <button type="button" class="btn btn-sm btn-outline-primary" @click="rows.push({ id: '', name: '', price: '0', food_type: 'veg', is_active: true })"><i class="bi bi-plus-lg"></i> Add add-on</button>
            @if ($errors->has('addons') || $errors->has('addons.*'))
                <div class="text-danger small mt-2">{{ $errors->first('addons') ?: $errors->first('addons.*') }}</div>
            @endif
        </div>
        <div class="card-footer bg-white d-flex gap-2">
            <button class="btn btn-primary"><i class="bi bi-check-lg"></i> Save</button>
            <a href="{{ route('menu.addon-groups.index') }}" class="btn btn-light">Cancel</a>
        </div>
    </form>
</x-layouts.app>
