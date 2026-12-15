<?php

namespace App\Http\Controllers;

use App\Core\Models\Outlet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Staff who cover every outlet pick the one they are working on. */
class OutletSwitchController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $outlet = Outlet::findOrFail($request->input('outlet_id')); // tenant-scoped
        abort_unless($request->user()->canAccessOutlet($outlet->id), 403);

        $request->session()->put('outlet_id', $outlet->id);

        return back()->with('success', "Switched to {$outlet->name}.");
    }
}
