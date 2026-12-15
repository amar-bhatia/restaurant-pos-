<x-layouts.app help="menu" :title="$item->exists ? 'Edit '.$item->name : 'Add item'">
    <x-page-header :title="$item->exists ? 'Edit item' : 'Add item'" :subtitle="$item->exists ? $item->name : null" />

    <form method="POST" action="{{ $item->exists ? route('menu.items.update', $item) : route('menu.items.store') }}"
          x-data="{
              variations: {{ Js::from($variationRows) }},
              prices: {{ Js::from($priceRows) }},
              get hasVariations() { return this.variations.length > 0 },
          }">
        @csrf @if ($item->exists) @method('PUT') @endif
        <div class="row g-3">
            <div class="col-lg-8">
                <div class="card mb-3">
                    <div class="card-header bg-white fw-semibold">Item</div>
                    <div class="card-body row">
                        <x-form.input class="col-md-8" name="name" label="Item name" :value="$item->name" required autofocus />
                        <x-form.input class="col-md-4" name="short_code" label="Short code" :value="$item->short_code" help="Type it on the billing screen to add the item" />
                        <x-form.select class="col-md-6" name="category_id" label="Category" :options="$categories" :value="$item->category_id" placeholder="Select category" required />
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Food type</label>
                            <div>
                                @foreach (\App\Core\Enums\FoodType::cases() as $type)
                                    <div class="form-check form-check-inline">
                                        <input class="form-check-input" type="radio" name="food_type" value="{{ $type->value }}" id="ft_{{ $type->value }}" @checked(old('food_type', $item->food_type?->value) === $type->value)>
                                        <label class="form-check-label d-inline-flex align-items-center gap-1" for="ft_{{ $type->value }}"><x-food-mark :type="$type" /> {{ $type->label() }}</label>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                        <div class="col-md-4" x-show="!hasVariations">
                            <x-form.input name="price" type="number" step="0.01" min="0" label="Price" prefix="₹" :value="$item->price" />
                        </div>
                        <x-form.select class="col-md-4" name="tax_group_id" label="Tax" :options="$taxGroups" :value="$item->tax_group_id" placeholder="No tax" />
                        <x-form.select class="col-md-4" name="station_id" label="Kitchen station" :options="$stations" :value="$item->station_id" placeholder="None" />
                        <x-form.textarea class="col-12" name="description" label="Description" :value="$item->description" rows="2" />
                    </div>
                </div>

                <div class="card mb-3">
                    <div class="card-header bg-white d-flex align-items-center">
                        <span class="fw-semibold me-auto">Variations</span>
                        <button type="button" class="btn btn-sm btn-outline-primary" @click="variations.push({ id: '', name: '', price: '' })"><i class="bi bi-plus-lg"></i> Add variation</button>
                    </div>
                    <div class="card-body">
                        <div class="text-secondary small" x-show="!hasVariations">No variations: the item has one price. Add variations for Half / Full, Regular / Large and so on.</div>
                        <template x-for="(v, i) in variations" :key="i">
                            <div class="d-flex gap-2 mb-2">
                                <input type="hidden" :name="`variations[${i}][id]`" :value="v.id">
                                <input class="form-control" :name="`variations[${i}][name]`" x-model="v.name" placeholder="e.g. Half" required>
                                <div class="input-group" style="max-width: 180px"><span class="input-group-text">₹</span>
                                    <input type="number" step="0.01" min="0" class="form-control" :name="`variations[${i}][price]`" x-model="v.price" required></div>
                                <button type="button" class="btn btn-outline-danger" @click="variations.splice(i, 1)"><i class="bi bi-x-lg"></i></button>
                            </div>
                        </template>
                        @if ($errors->has('variations.*'))<div class="text-danger small">{{ $errors->first('variations.*') }}</div>@endif
                    </div>
                </div>

                <div class="card mb-3">
                    <div class="card-header bg-white d-flex align-items-center">
                        <span class="fw-semibold me-auto">Special prices</span>
                        <button type="button" class="btn btn-sm btn-outline-primary" @click="prices.push({ variation: '', area_id: '', order_type: '', price: '' })"><i class="bi bi-plus-lg"></i> Add price</button>
                    </div>
                    <div class="card-body">
                        <div class="text-secondary small mb-2" x-show="prices.length === 0">A different price in an area (e.g. AC hall) or for an order type (e.g. Delivery). The most specific price wins.</div>
                        <template x-for="(p, i) in prices" :key="i">
                            <div class="row g-2 mb-2">
                                <div class="col-md-3" x-show="hasVariations">
                                    <select class="form-select" :name="`prices[${i}][variation]`" x-model="p.variation">
                                        <option value="">Item price</option>
                                        <template x-for="v in variations"><option :value="v.name" x-text="v.name" :selected="v.name === p.variation"></option></template>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <select class="form-select" :name="`prices[${i}][area_id]`" x-model="p.area_id">
                                        <option value="">Any area</option>
                                        @foreach ($areas as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <select class="form-select" :name="`prices[${i}][order_type]`" x-model="p.order_type">
                                        <option value="">Any order type</option>
                                        @foreach (\App\Core\Enums\OrderType::options() as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
                                    </select>
                                </div>
                                <div class="col">
                                    <div class="input-group"><span class="input-group-text">₹</span>
                                        <input type="number" step="0.01" min="0" class="form-control" :name="`prices[${i}][price]`" x-model="p.price" required></div>
                                </div>
                                <div class="col-auto"><button type="button" class="btn btn-outline-danger" @click="prices.splice(i, 1)"><i class="bi bi-x-lg"></i></button></div>
                            </div>
                        </template>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card mb-3">
                    <div class="card-header bg-white fw-semibold">Add-ons</div>
                    <div class="card-body">
                        @forelse ($addonGroups as $group)
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="addon_group_ids[]" value="{{ $group->id }}" id="ag_{{ $group->id }}" @checked(in_array($group->id, $selectedAddonGroups))>
                                <label class="form-check-label" for="ag_{{ $group->id }}">{{ $group->name }} <span class="text-secondary small">({{ $group->addons_count }})</span></label>
                            </div>
                        @empty
                            <div class="text-secondary small">No add-on groups yet. <a href="{{ route('menu.addon-groups.create') }}">Create one</a>.</div>
                        @endforelse
                    </div>
                </div>
                <div class="card mb-3">
                    <div class="card-header bg-white fw-semibold">More</div>
                    <div class="card-body">
                        <x-form.input name="online_name" label="Online display name" :value="$item->online_name" help="Name on online ordering, if different" />
                        <x-form.input name="hsn_code" label="HSN / SAC code" :value="$item->hsn_code" />
                        <x-form.check name="is_active" label="Active (shown on billing screen)" :checked="$item->is_active" />
                    </div>
                </div>
            </div>
        </div>

        <div class="d-flex gap-2">
            <button class="btn btn-primary"><i class="bi bi-check-lg"></i> Save</button>
            @unless ($item->exists)
                <button class="btn btn-outline-primary" name="add_another" value="1">Save & add another</button>
            @endunless
            <a href="{{ route('menu.items.index', ['category' => $item->category_id]) }}" class="btn btn-light">Cancel</a>
        </div>
    </form>
</x-layouts.app>
