<x-layouts.app help="setup" title="Printers">
    <x-page-header title="Printers" subtitle="Thermal printers for bills and KOTs at {{ $currentOutlet?->name }}">
        <a href="{{ route('setup.printers.create') }}" class="btn btn-sm btn-primary"><i class="bi bi-plus-lg"></i> Add printer</a>
    </x-page-header>


    <div class="card">
        @if ($printers->isEmpty())
            <x-empty-state icon="bi-printer" title="No printers yet" text="Add the bill printer at the counter and a KOT printer for each kitchen station." />
        @else
            <table class="table table-hover align-middle mb-0">
                <thead><tr><th>Name</th><th>Connection</th><th>Prints</th><th>Paper</th><th></th></tr></thead>
                <tbody>
                @foreach ($printers as $printer)
                    <tr class="{{ $printer->is_active ? '' : 'text-secondary' }}">
                        <td class="fw-semibold">{{ $printer->name }} @unless ($printer->is_active)<span class="badge text-bg-secondary">Off</span>@endunless</td>
                        <td>{{ $printer->connection === 'network' ? $printer->address.':'.$printer->port : $printer->address }}</td>
                        <td>
                            @if ($printer->prints_bills)<span class="badge text-bg-primary">Bills</span>@endif
                            @foreach ($printer->station_ids ?? [] as $sid)
                                <span class="badge text-bg-light border">KOT · {{ $stations[$sid] ?? '?' }}</span>
                            @endforeach
                        </td>
                        <td>{{ $printer->paper_width }} mm</td>
                        <td class="text-end text-nowrap">
                            <form method="POST" action="{{ route('setup.printers.test', $printer) }}" class="d-inline">@csrf<button class="btn btn-sm btn-outline-primary" title="Print a test page"><i class="bi bi-printer"></i> Test</button></form>
                            <a href="{{ route('setup.printers.edit', $printer) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil"></i></a>
                            <x-delete-button :action="route('setup.printers.destroy', $printer)" confirm="Remove printer {{ $printer->name }}?" />
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
</x-layouts.app>
