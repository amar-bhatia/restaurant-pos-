<x-layouts.app help="setup" :title="$printer->exists ? 'Edit printer' : 'Add printer'">
    <x-page-header :title="$printer->exists ? 'Edit printer' : 'Add printer'" />

    <form method="POST" action="{{ $printer->exists ? route('setup.printers.update', $printer) : route('setup.printers.store') }}"
          class="card" style="max-width: 640px" x-data="{ connection: '{{ old('connection', $printer->connection) }}' }">
        @csrf @if ($printer->exists) @method('PUT') @endif
        <div class="card-body row">
            <x-form.input class="col-12" name="name" label="Name" :value="$printer->name" placeholder="e.g. Counter, Kitchen, Bar" required />
            <x-form.select class="col-md-6" name="connection" label="Connection" :options="\Modules\Setup\Models\Printer::CONNECTIONS" :value="$printer->connection" x-model="connection" />
            <x-form.select class="col-md-6" name="paper_width" label="Paper width" :options="[80 => '80 mm (3 inch)', 58 => '58 mm (2 inch)']" :value="$printer->paper_width" />
            <div class="col-md-8">
                <x-form.input name="address" label="Address" :value="$printer->address"
                    help="Network: the printer's IP address (print a self-test page to find it). Windows: the printer's share name." required />
            </div>
            <div class="col-md-4" x-show="connection === 'network'">
                <x-form.input name="port" type="number" label="Port" :value="$printer->port" />
            </div>
            <x-form.input class="col-md-4" name="copies" type="number" min="1" max="5" label="Copies" :value="$printer->copies" />

            <div class="col-12"><hr class="mt-0"></div>
            <div class="col-12">
                <x-form.check name="prints_bills" label="Print bills on this printer" :checked="$printer->prints_bills" />
                <label class="form-label">Print KOTs for these stations</label>
                <div class="mb-3">
                    @forelse ($stations as $id => $name)
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="checkbox" name="station_ids[]" value="{{ $id }}" id="st_{{ $id }}" @checked(in_array($id, old('station_ids', $printer->station_ids ?? [])))>
                            <label class="form-check-label" for="st_{{ $id }}">{{ $name }}</label>
                        </div>
                    @empty
                        <div class="text-secondary small">No kitchen stations yet.</div>
                    @endforelse
                </div>
                <x-form.check name="is_active" label="Printer is in use" :checked="$printer->is_active" />
            </div>
        </div>
        <div class="card-footer bg-white d-flex gap-2">
            <button class="btn btn-primary"><i class="bi bi-check-lg"></i> Save</button>
            <a href="{{ route('setup.printers.index') }}" class="btn btn-light">Cancel</a>
        </div>
    </form>
</x-layouts.app>
