<?php

namespace Modules\Setup\Http\Controllers;

use App\Core\Support\CurrentContext;
use App\Core\Validation\UniqueName;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Modules\Setup\Models\Area;

class AreaController extends Controller
{
    public function index(): View
    {
        $areas = Area::forOutlet()->with('tables')->orderBy('sort_order')->orderBy('name')->get();

        return view('setup::areas.index', compact('areas'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['sort_order'] = (Area::forOutlet()->max('sort_order') ?? 0) + 1;

        Area::create($data);

        return back()->with('success', "Area \"{$data['name']}\" added.");
    }

    public function update(Request $request, Area $area): RedirectResponse
    {
        $this->authorizeOutlet($area);
        $area->update($this->validated($request, $area));

        return back()->with('success', 'Area updated.');
    }

    public function destroy(Area $area): RedirectResponse
    {
        $this->authorizeOutlet($area);

        DB::transaction(function () use ($area) {
            $area->tables->each->delete();
            $area->delete();
        });

        return back()->with('success', "Area \"{$area->name}\" and its tables deleted.");
    }

    protected function validated(Request $request, ?Area $area = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:60', (new UniqueName('areas'))->perOutlet()->ignore($area?->id)],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }

    protected function authorizeOutlet(Area $area): void
    {
        abort_unless($area->outlet_id === app(CurrentContext::class)->outletId, 404);
    }
}
