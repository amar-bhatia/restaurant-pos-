<?php

namespace Modules\Setup\Http\Controllers;

use App\Core\Validation\UniqueName;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Menu\Models\Item;
use Modules\Setup\Models\Station;

class StationController extends Controller
{
    public function index(): View
    {
        $stations = Station::orderBy('sort_order')->orderBy('name')->get();
        $itemCounts = Item::query()->selectRaw('station_id, count(*) as total')->groupBy('station_id')->pluck('total', 'station_id');

        return view('setup::stations.index', compact('stations', 'itemCounts'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        Station::create($data + ['sort_order' => (Station::max('sort_order') ?? 0) + 1]);

        return back()->with('success', "Station \"{$data['name']}\" added.");
    }

    public function update(Request $request, Station $station): RedirectResponse
    {
        $station->update($this->validated($request, $station));

        return back()->with('success', 'Station renamed.');
    }

    public function destroy(Station $station): RedirectResponse
    {
        if (Item::where('station_id', $station->id)->exists()) {
            return back()->with('error', "Move the items of \"{$station->name}\" to another station before deleting it.");
        }

        $station->delete();

        return back()->with('success', "Station \"{$station->name}\" deleted.");
    }

    protected function validated(Request $request, ?Station $station = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:60', (new UniqueName('stations'))->ignore($station?->id)],
        ]);
    }
}
