<?php

namespace Modules\Menu\Http\Controllers;

use App\Core\Enums\FoodType;
use App\Core\Validation\UniqueName;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Menu\Models\Addon;
use Modules\Menu\Models\AddonGroup;
use Modules\Menu\Models\ItemAddonGroup;

class AddonGroupController extends Controller
{
    public function index(): View
    {
        $groups = AddonGroup::with('addons')->orderBy('sort_order')->orderBy('name')->get();
        $usage = ItemAddonGroup::query()->selectRaw('addon_group_id, count(*) as total')->groupBy('addon_group_id')->pluck('total', 'addon_group_id');

        return view('menu::addon-groups.index', compact('groups', 'usage'));
    }

    public function create(): View
    {
        return view('menu::addon-groups.form', ['group' => new AddonGroup(['min_select' => 0, 'max_select' => 0]), 'rows' => old('addons', [])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->save(new AddonGroup(['sort_order' => (AddonGroup::max('sort_order') ?? 0) + 1]), $this->validated($request));

        return redirect()->route('menu.addon-groups.index')->with('success', 'Add-on group added.');
    }

    public function edit(AddonGroup $addonGroup): View
    {
        return view('menu::addon-groups.form', [
            'group' => $addonGroup,
            'rows' => old('addons', $addonGroup->addons->map(fn ($a) => [
                'id' => $a->id, 'name' => $a->name, 'price' => $a->price, 'food_type' => $a->food_type->value, 'is_active' => $a->is_active,
            ])->all()),
        ]);
    }

    public function update(Request $request, AddonGroup $addonGroup): RedirectResponse
    {
        $this->save($addonGroup, $this->validated($request, $addonGroup));

        return redirect()->route('menu.addon-groups.index')->with('success', 'Add-on group saved.');
    }

    public function destroy(AddonGroup $addonGroup): RedirectResponse
    {
        DB::transaction(function () use ($addonGroup) {
            ItemAddonGroup::where('addon_group_id', $addonGroup->id)->get()->each->delete();
            $addonGroup->addons->each->delete();
            $addonGroup->delete();
        });

        return back()->with('success', "\"{$addonGroup->name}\" deleted and removed from its items.");
    }

    protected function save(AddonGroup $group, array $data): void
    {
        DB::transaction(function () use ($group, $data) {
            $group->fill(collect($data)->only('name', 'min_select', 'max_select')->all())->save();

            $existing = $group->addons()->get()->keyBy('id');
            $kept = [];

            foreach ($data['addons'] ?? [] as $i => $row) {
                $addon = $existing->get($row['id'] ?? '') ?? new Addon(['addon_group_id' => $group->id]);
                $addon->fill([
                    'name' => $row['name'], 'price' => $row['price'], 'food_type' => $row['food_type'],
                    'is_active' => (bool) ($row['is_active'] ?? true), 'sort_order' => $i,
                ])->save();
                $kept[] = $addon->id;
            }

            $existing->except($kept)->each->delete();
        });
    }

    protected function validated(Request $request, ?AddonGroup $group = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', (new UniqueName('addon_groups'))->ignore($group?->id)],
            'min_select' => ['required', 'integer', 'min:0', 'max:50'],
            'max_select' => ['required', 'integer', 'min:0', 'max:50'],
            'addons' => ['required', 'array', 'min:1'],
            'addons.*.id' => ['nullable', 'string'],
            'addons.*.name' => ['required', 'string', 'max:80', 'distinct:ignore_case'],
            'addons.*.price' => ['required', 'numeric', 'min:0'],
            'addons.*.food_type' => ['required', Rule::enum(FoodType::class)],
            'addons.*.is_active' => ['boolean'],
        ], [
            'addons.required' => 'Add at least one add-on.',
            'addons.*.name.distinct' => 'Add-on names must be different.',
        ]);

        if ($data['max_select'] > 0 && $data['min_select'] > $data['max_select']) {
            throw ValidationException::withMessages(['min_select' => 'Minimum cannot be more than maximum.']);
        }

        $data['addons'] = array_values($data['addons']);

        return $data;
    }
}
