<x-layouts.app help="menu" title="Categories">
    <x-page-header title="Categories" subtitle="Groups of items, in the order they appear on the billing screen" />
    @php $canManage = auth()->user()->can('menu.manage'); @endphp

    <div class="row g-3" x-data="{ edit: null }">
        <div class="col-lg-8">
            <div class="card">
                @if ($categories->isEmpty())
                    <x-empty-state icon="bi-folder2" title="No categories yet" text="Start with categories like Starters, Main Course, Breads, Beverages." />
                @else
                    <table class="table align-middle mb-0">
                        <thead><tr><th>Name</th><th>Parent</th><th class="text-end">Items</th><th></th></tr></thead>
                        <tbody>
                        @foreach ($categories as $category)
                            <tr class="{{ $category->is_active ? '' : 'text-secondary' }}">
                                <td class="fw-semibold">
                                    <a href="{{ route('menu.items.index', ['category' => $category->id]) }}" class="text-reset">{{ $category->name }}</a>
                                    @unless ($category->is_active)<span class="badge text-bg-secondary">Hidden</span>@endunless
                                </td>
                                <td>{{ $category->parent?->name ?? '—' }}</td>
                                <td class="text-end">{{ $itemCounts[$category->id] ?? 0 }}</td>
                                <td class="text-end text-nowrap">
                                    @if ($canManage)
                                        <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#categoryModal"
                                            @click="edit = {{ Js::from($category->only('id', 'name', 'parent_id', 'is_active')) }}"><i class="bi bi-pencil"></i></button>
                                        <x-delete-button :action="route('menu.categories.destroy', $category)" confirm="Delete {{ $category->name }}?" />
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </div>
        @if ($canManage)
            <div class="col-lg-4">
                <form method="POST" action="{{ route('menu.categories.store') }}" class="card">
                    @csrf
                    <div class="card-header bg-white fw-semibold">Add category</div>
                    <div class="card-body">
                        <x-form.input name="name" label="Name" placeholder="e.g. Starters" required />
                        <x-form.select name="parent_id" label="Parent category" :options="$parents" placeholder="None (top level)" help="Optional, e.g. Mocktails under Beverages." />
                        <button class="btn btn-primary w-100"><i class="bi bi-plus-lg"></i> Add</button>
                    </div>
                </form>
            </div>

            <div class="modal fade" id="categoryModal" tabindex="-1">
                <div class="modal-dialog">
                    <template x-if="edit">
                        <form method="POST" :action="'{{ url('menu/categories') }}/' + edit.id" class="modal-content">
                            @csrf @method('PUT')
                            <div class="modal-header"><h5 class="modal-title">Edit category</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                            <div class="modal-body">
                                <div class="mb-3"><label class="form-label">Name</label><input name="name" class="form-control" x-model="edit.name" required></div>
                                <div class="mb-3"><label class="form-label">Parent category</label>
                                    <select name="parent_id" class="form-select" x-model="edit.parent_id">
                                        <option value="">None (top level)</option>
                                        @foreach ($parents as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                                    </select>
                                </div>
                                <input type="hidden" name="is_active" value="0">
                                <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="cat_active" :checked="edit.is_active"><label class="form-check-label" for="cat_active">Show on billing screen</label></div>
                            </div>
                            <div class="modal-footer"><button class="btn btn-primary">Save</button></div>
                        </form>
                    </template>
                </div>
            </div>
        @endif
    </div>
</x-layouts.app>
