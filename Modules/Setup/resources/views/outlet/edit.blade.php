<x-layouts.app help="setup" title="Outlet details">
    <x-page-header title="Outlet details" subtitle="Shown on bills and used for GST" />

    <form method="POST" action="{{ route('setup.outlet.update') }}">
        @csrf @method('PUT')
    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card mb-3">
                <div class="card-header bg-white fw-semibold">Business details</div>
                <div class="card-body row">
                    <x-form.input class="col-md-8" name="name" label="Outlet name" :value="$outlet->name" required />
                    <x-form.input class="col-md-4" name="code" label="Outlet code" :value="$outlet->code" help="Used in bill numbers" required />
                    <x-form.input class="col-12" name="address" label="Address" :value="$outlet->address" />
                    <x-form.input class="col-md-5" name="city" label="City" :value="$outlet->city" />
                    <x-form.select class="col-md-4" name="state_code" label="State" :options="config('pos.gst_states')" :value="$outlet->state_code" placeholder="Select state" />
                    <x-form.input class="col-md-3" name="pincode" label="PIN code" :value="$outlet->pincode" inputmode="numeric" />
                    <x-form.input class="col-md-4" name="phone" label="Phone" :value="$outlet->phone" />
                    <x-form.input class="col-md-4" name="gstin" label="GSTIN" :value="$outlet->gstin" maxlength="15" style="text-transform: uppercase" />
                    <x-form.input class="col-md-4" name="fssai" label="FSSAI licence no." :value="$outlet->fssai" inputmode="numeric" maxlength="14" />
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card mb-3">
                <div class="card-header bg-white fw-semibold">Billing</div>
                <div class="card-body">
                    <x-form.select name="settings[default_order_type]" label="Default order type" :options="\App\Core\Enums\OrderType::options()" :value="$outlet->setting('default_order_type')" />
                    <div class="row">
                        <x-form.input class="col-6" name="settings[bill_prefix]" label="Bill number prefix" :value="$outlet->setting('bill_prefix')" placeholder="e.g. BDR/" help="Numbers restart every April" />
                        <x-form.input class="col-6" name="settings[max_discount_percent]" type="number" step="0.01" min="0" max="100" label="Discount limit" prefix="%" :value="$outlet->setting('max_discount_percent')" help="For staff without higher discount rights" />
                    </div>
                    <x-form.check name="settings[prices_include_tax]" label="Menu prices include GST" :checked="$outlet->setting('prices_include_tax')" help="Off: tax is added on top of item prices." />
                    <x-form.select name="settings[round_off]" label="Round off bill total" :options="['nearest' => 'To the nearest rupee', 'none' => 'No rounding']" :value="$outlet->setting('round_off')" />
                    <x-form.input name="settings[service_charge_percent]" type="number" step="0.01" min="0" max="30" label="Service charge" prefix="%" :value="$outlet->setting('service_charge_percent')" />
                    <label class="form-label">Apply service charge on</label>
                    <div class="mb-3">
                        <input type="hidden" name="settings[service_charge_order_types]" value="">
                        @foreach (\App\Core\Enums\OrderType::options() as $value => $label)
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="checkbox" name="settings[service_charge_order_types][]" value="{{ $value }}" id="sc_{{ $value }}"
                                    @checked(in_array($value, old('settings.service_charge_order_types', $outlet->setting('service_charge_order_types')) ?: []))>
                                <label class="form-check-label" for="sc_{{ $value }}">{{ $label }}</label>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
            <div class="card mb-3">
                <div class="card-header bg-white fw-semibold">Bill print</div>
                <div class="card-body">
                    <x-form.textarea name="settings[bill_header]" label="Header text" :value="$outlet->setting('bill_header')" rows="2" />
                    <x-form.textarea name="settings[bill_footer]" label="Footer text" :value="$outlet->setting('bill_footer')" rows="2" />
                    <x-form.check name="settings[show_fssai_on_bill]" label="Print FSSAI number on bills" :checked="$outlet->setting('show_fssai_on_bill')" />
                </div>
            </div>
        </div>
    </div>
    <button class="btn btn-primary"><i class="bi bi-check-lg"></i> Save</button>
    </form>
</x-layouts.app>
