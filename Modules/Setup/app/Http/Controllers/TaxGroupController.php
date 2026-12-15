<?php

namespace Modules\Setup\Http\Controllers;

use App\Core\Validation\UniqueName;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Menu\Models\Item;
use Modules\Setup\Models\TaxGroup;

class TaxGroupController extends Controller
{
    public function index(): View
    {
        return view('setup::tax-groups.index', [
            'groups' => TaxGroup::orderBy('sort_order')->orderBy('name')->get(),
            'itemCounts' => Item::query()->selectRaw('tax_group_id, count(*) as total')->groupBy('tax_group_id')->pluck('total', 'tax_group_id'),
        ]);
    }

    public function create(): View
    {
        return view('setup::tax-groups.form', ['group' => new TaxGroup(['components' => [['name' => 'CGST', 'rate' => ''], ['name' => 'SGST', 'rate' => '']]])]);
    }

    public function store(Request $request): RedirectResponse
    {
        TaxGroup::create($this->validated($request) + ['sort_order' => (TaxGroup::max('sort_order') ?? 0) + 1]);

        return redirect()->route('setup.tax-groups.index')->with('success', 'Tax group added.');
    }

    public function edit(TaxGroup $taxGroup): View
    {
        return view('setup::tax-groups.form', ['group' => $taxGroup]);
    }

    public function update(Request $request, TaxGroup $taxGroup): RedirectResponse
    {
        $taxGroup->update($this->validated($request, $taxGroup));

        return redirect()->route('setup.tax-groups.index')->with('success', 'Tax group saved.');
    }

    public function destroy(TaxGroup $taxGroup): RedirectResponse
    {
        if (Item::where('tax_group_id', $taxGroup->id)->exists()) {
            return back()->with('error', "Items still use \"{$taxGroup->name}\". Give them another tax group first.");
        }

        $taxGroup->delete();

        return back()->with('success', 'Tax group deleted.');
    }

    protected function validated(Request $request, ?TaxGroup $group = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', (new UniqueName('tax_groups'))->ignore($group?->id)],
            'components' => ['array', 'max:5'],
            'components.*.name' => ['required', 'string', 'max:20'],
            'components.*.rate' => ['required', 'numeric', 'min:0', 'max:100'],
        ], [
            'components.*.name.required' => 'Each tax needs a name (e.g. CGST).',
            'components.*.rate.required' => 'Each tax needs a rate.',
        ]);

        $data['components'] = collect($data['components'] ?? [])
            ->map(fn ($c) => ['name' => strtoupper(trim($c['name'])), 'rate' => (float) $c['rate']])
            ->values()->all();

        return $data;
    }
}
