<x-layouts.app help="menu" title="Import / export menu">
    <x-page-header title="Import / export menu" subtitle="Bring your menu over from Excel or another POS in one go">
        <a href="{{ route('menu.export') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-download"></i> Export current menu</a>
    </x-page-header>

    @php
        $notes = [
            'category' => 'Required. Created if new.',
            'item_name' => 'Required.',
            'price' => 'Required. Price of the item, or of the variation on that row.',
            'variation' => 'Half, Full, Regular… One row per variation.',
            'food_type' => 'Veg, Non Veg or Egg. Default Veg.',
            'tax' => 'A tax group name ("GST 5%") or a rate ("5").',
            'short_code' => 'Existing items are matched by short code, else by category + name.',
            'station' => 'Kitchen station. Created if new.',
            'active' => 'Yes / No. Default Yes.',
        ];
    @endphp

    <div class="row g-3">
        <div class="col-lg-6">
            <form method="POST" action="{{ route('menu.import.preview') }}" enctype="multipart/form-data" class="card">
                @csrf
                <div class="card-header bg-white fw-semibold">Upload your menu</div>
                <div class="card-body">
                    <x-form.input name="file" type="file" label="Excel or CSV file" accept=".xlsx,.xls,.csv" required />
                    <p class="small text-secondary">Nothing is saved yet. You'll see a preview of what will be added and changed first.</p>
                    <button class="btn btn-primary"><i class="bi bi-upload"></i> Upload & preview</button>
                </div>
            </form>
        </div>
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header bg-white fw-semibold">File format</div>
                <div class="card-body small">
                    <p>One row per item. For items with variations, add one row per variation and repeat the item name.
                        <a href="{{ route('menu.import.template') }}"><i class="bi bi-file-earmark-excel"></i> Download template</a></p>
                    <table class="table table-sm mb-2">
                        <tbody>
                        @foreach ($columns as $key => $label)
                            <tr>
                                <td class="fw-semibold text-nowrap">{{ $label }}</td>
                                <td class="text-secondary">{{ $notes[$key] ?? 'Optional.' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    <div class="text-secondary">Common column names from other systems (Item Name, Rate, Item Code, Veg/Non Veg, GST…) are recognised automatically.</div>
                </div>
            </div>
        </div>
    </div>
</x-layouts.app>
