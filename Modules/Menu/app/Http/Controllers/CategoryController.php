<?php

namespace Modules\Menu\Http\Controllers;

use App\Core\Validation\UniqueName;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Menu\Models\Category;
use Modules\Menu\Models\Item;

class CategoryController extends Controller
{
    public function index(): View
    {
        $categories = Category::with('parent')->orderBy('sort_order')->orderBy('name')->get();
        $itemCounts = Item::query()->selectRaw('category_id, count(*) as total')->groupBy('category_id')->pluck('total', 'category_id');

        return view('menu::categories.index', [
            'categories' => $categories,
            'itemCounts' => $itemCounts,
            'parents' => $categories->whereNull('parent_id')->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        Category::create($data + ['sort_order' => (Category::max('sort_order') ?? 0) + 1]);

        return back()->with('success', "Category \"{$data['name']}\" added.");
    }

    public function update(Request $request, Category $category): RedirectResponse
    {
        $category->update($this->validated($request, $category));

        return back()->with('success', 'Category saved.');
    }

    public function destroy(Category $category): RedirectResponse
    {
        if (Item::where('category_id', $category->id)->exists()) {
            return back()->with('error', "\"{$category->name}\" still has items. Move or delete them first.");
        }
        if (Category::where('parent_id', $category->id)->exists()) {
            return back()->with('error', "\"{$category->name}\" has sub-categories. Move them first.");
        }

        $category->delete();

        return back()->with('success', 'Category deleted.');
    }

    /** Drag-to-reorder from the list. */
    public function reorder(Request $request): RedirectResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['string']])['ids'];

        foreach (Category::whereIn('id', $ids)->get() as $category) {
            $category->update(['sort_order' => array_search($category->id, $ids, true)]);
        }

        return back();
    }

    protected function validated(Request $request, ?Category $category = null): array
    {
        $tenantId = $request->user()->tenant_id;

        return $request->validate([
            'name' => ['required', 'string', 'max:80', (new UniqueName('menu_categories'))->ignore($category?->id)],
            'parent_id' => ['nullable', Rule::exists('menu_categories', 'id')->where('tenant_id', $tenantId)->whereNull('parent_id')->whereNull('deleted_at'),
                Rule::notIn(array_filter([$category?->id]))],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }
}
