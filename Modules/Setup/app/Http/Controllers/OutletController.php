<?php

namespace Modules\Setup\Http\Controllers;

use App\Core\Enums\OrderType;
use App\Core\Models\Outlet;
use App\Core\Support\CurrentContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OutletController extends Controller
{
    public function edit(CurrentContext $context): View
    {
        return view('setup::outlet.edit', ['outlet' => Outlet::findOrFail($context->outletId)]);
    }

    public function update(Request $request, CurrentContext $context): RedirectResponse
    {
        $outlet = Outlet::findOrFail($context->outletId);

        $request->merge(['gstin' => $request->filled('gstin') ? strtoupper(trim($request->input('gstin'))) : null]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'alpha_num', 'max:20', Rule::unique('outlets')->where('tenant_id', $outlet->tenant_id)->ignore($outlet->id)],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:80'],
            'state_code' => ['nullable', Rule::in(array_keys(config('pos.gst_states')))],
            'pincode' => ['nullable', 'digits:6'],
            'phone' => ['nullable', 'string', 'max:20'],
            'gstin' => ['nullable', 'regex:/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][0-9A-Z]Z[0-9A-Z]$/'],
            'fssai' => ['nullable', 'digits:14'],
            'settings.bill_header' => ['nullable', 'string', 'max:500'],
            'settings.bill_footer' => ['nullable', 'string', 'max:500'],
            'settings.show_fssai_on_bill' => ['boolean'],
            'settings.prices_include_tax' => ['boolean'],
            'settings.service_charge_percent' => ['numeric', 'min:0', 'max:30'],
            'settings.service_charge_order_types' => ['array'],
            'settings.service_charge_order_types.*' => [Rule::enum(OrderType::class)],
            'settings.round_off' => [Rule::in(['none', 'nearest'])],
            'settings.default_order_type' => [Rule::enum(OrderType::class)],
            'settings.max_discount_percent' => ['numeric', 'min:0', 'max:100'],
            'settings.bill_prefix' => ['nullable', 'string', 'max:6', 'regex:/^[A-Za-z0-9\/\-]*$/'],
        ], [
            'gstin.regex' => 'Enter a valid 15-character GSTIN, e.g. 27ABCDE1234F1Z5.',
        ]);

        $data['code'] = strtoupper($data['code']);
        $data['settings']['service_charge_order_types'] = array_values(array_filter($data['settings']['service_charge_order_types'] ?? []));
        // Store real types, not form strings: billing reads these on every bill.
        foreach (['show_fssai_on_bill', 'prices_include_tax'] as $flag) {
            $data['settings'][$flag] = (bool) ($data['settings'][$flag] ?? false);
        }
        $data['settings']['service_charge_percent'] = (float) ($data['settings']['service_charge_percent'] ?? 0);
        $data['settings']['max_discount_percent'] = (float) ($data['settings']['max_discount_percent'] ?? 10);
        $data['settings'] = array_merge($outlet->settings ?? [], $data['settings']);

        $outlet->update($data);

        return back()->with('success', 'Outlet details saved.');
    }
}
