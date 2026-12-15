<?php

namespace Modules\Setup\Http\Controllers;

use App\Core\Support\CurrentContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Setup\Models\Printer;
use Modules\Setup\Models\Station;

class PrinterController extends Controller
{
    public function index(): View
    {
        return view('setup::printers.index', [
            'printers' => Printer::forOutlet()->orderBy('name')->get(),
            'stations' => Station::orderBy('sort_order')->pluck('name', 'id'),
        ]);
    }

    public function create(): View
    {
        return $this->form(new Printer(['connection' => 'network', 'port' => 9100, 'paper_width' => 80, 'copies' => 1, 'is_active' => true]));
    }

    public function store(Request $request): RedirectResponse
    {
        Printer::create($this->validated($request));

        return redirect()->route('setup.printers.index')->with('success', 'Printer added.');
    }

    public function edit(Printer $printer): View
    {
        $this->ensureOwn($printer);

        return $this->form($printer);
    }

    public function update(Request $request, Printer $printer): RedirectResponse
    {
        $this->ensureOwn($printer);
        $printer->update($this->validated($request, $printer));

        return redirect()->route('setup.printers.index')->with('success', 'Printer saved.');
    }

    public function destroy(Printer $printer): RedirectResponse
    {
        $this->ensureOwn($printer);
        $printer->delete();

        return back()->with('success', "Printer \"{$printer->name}\" removed.");
    }

    protected function form(Printer $printer): View
    {

        return view('setup::printers.form', [
            'printer' => $printer,
            'stations' => Station::orderBy('sort_order')->pluck('name', 'id'),
        ]);
    }

    protected function validated(Request $request, ?Printer $printer = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'connection' => ['required', Rule::in(array_keys(Printer::CONNECTIONS))],
            'address' => ['required', 'string', 'max:255', Rule::when($request->input('connection') === 'network', 'ip')],
            'port' => ['required_if:connection,network', 'nullable', 'integer', 'between:1,65535'],
            'paper_width' => ['required', Rule::in([58, 80])],
            'prints_bills' => ['boolean'],
            'station_ids' => ['array'],
            'station_ids.*' => [Rule::exists('stations', 'id')->where('tenant_id', $request->user()->tenant_id)],
            'copies' => ['required', 'integer', 'between:1,5'],
            'is_active' => ['boolean'],
        ], ['address.ip' => 'Enter the printer\'s IP address, e.g. 192.168.1.50.']);

        $data['station_ids'] = array_values($data['station_ids'] ?? []);
        $data['port'] ??= 9100;

        return $data;
    }

    protected function ensureOwn(Printer $printer): void
    {
        abort_unless($printer->outlet_id === app(CurrentContext::class)->outletId, 404);
    }
}
