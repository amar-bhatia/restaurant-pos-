<?php

namespace Modules\Setup\Http\Controllers;

use App\Core\Support\CurrentContext;
use App\Core\Validation\UniqueName;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Setup\Models\DiningTable;

class TableController extends Controller
{
    /** Add one table, or a numbered run of them (prefix "T", 1 to 12 → T1…T12). */
    public function store(Request $request, CurrentContext $context): RedirectResponse
    {
        $data = $request->validate([
            'area_id' => ['required', Rule::exists('areas', 'id')->where('outlet_id', $context->outletId)->whereNull('deleted_at')],
            'prefix' => ['nullable', 'string', 'max:10'],
            'from' => ['required', 'integer', 'min:0', 'max:999'],
            'to' => ['required', 'integer', 'gte:from', 'max:999'],
            'capacity' => ['required', 'integer', 'min:1', 'max:50'],
        ]);

        abort_if($data['to'] - $data['from'] > 200, 422, 'Add at most 200 tables at a time.');

        $names = collect(range($data['from'], $data['to']))->map(fn ($n) => ($data['prefix'] ?? '').$n);
        $taken = DiningTable::forOutlet()->whereIn('name', $names)->pluck('name');

        if ($taken->isNotEmpty()) {
            throw ValidationException::withMessages(['from' => 'These tables already exist: '.$taken->join(', ')]);
        }

        $sort = (DiningTable::forOutlet()->where('area_id', $data['area_id'])->max('sort_order') ?? 0);

        DB::transaction(function () use ($names, $data, &$sort) {
            foreach ($names as $name) {
                DiningTable::create(['area_id' => $data['area_id'], 'name' => $name, 'capacity' => $data['capacity'], 'sort_order' => ++$sort]);
            }
        });

        return back()->with('success', $names->count() === 1 ? "Table {$names->first()} added." : "{$names->count()} tables added.");
    }

    public function update(Request $request, DiningTable $table, CurrentContext $context): RedirectResponse
    {
        abort_unless($table->outlet_id === $context->outletId, 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:30', (new UniqueName('dining_tables'))->perOutlet()->ignore($table->id)],
            'area_id' => ['required', Rule::exists('areas', 'id')->where('outlet_id', $context->outletId)->whereNull('deleted_at')],
            'capacity' => ['required', 'integer', 'min:1', 'max:50'],
            'is_active' => ['boolean'],
        ]);

        $table->update($data);

        return back()->with('success', "Table {$table->name} updated.");
    }

    public function destroy(DiningTable $table, CurrentContext $context): RedirectResponse
    {
        abort_unless($table->outlet_id === $context->outletId, 404);
        $table->delete();

        return back()->with('success', "Table {$table->name} deleted.");
    }
}
