<x-layouts.app help="setup" title="Kitchen stations">
    <x-page-header title="Kitchen stations" subtitle="Each item belongs to a station; its KOT prints at that station's printer" />

    <div class="card" style="max-width: 640px">
        <ul class="list-group list-group-flush">
            @forelse ($stations as $station)
                <li class="list-group-item d-flex align-items-center gap-2" x-data="{ editing: false }">
                    <i class="bi bi-fire text-secondary"></i>
                    <span class="me-auto" x-show="!editing">{{ $station->name }} <span class="text-secondary small">· {{ $itemCounts[$station->id] ?? 0 }} items</span></span>
                    <form method="POST" action="{{ route('setup.stations.update', $station) }}" class="d-flex gap-2 me-auto" x-show="editing" x-cloak>
                        @csrf @method('PUT')
                        <input name="name" value="{{ $station->name }}" class="form-control form-control-sm" required>
                        <button class="btn btn-sm btn-primary">Save</button>
                    </form>
                    <button class="btn btn-sm btn-outline-secondary" @click="editing = !editing"><i class="bi bi-pencil"></i></button>
                    <x-delete-button :action="route('setup.stations.destroy', $station)" confirm="Delete station {{ $station->name }}?" />
                </li>
            @empty
                <li class="list-group-item text-secondary">No stations yet.</li>
            @endforelse
        </ul>
        <form method="POST" action="{{ route('setup.stations.store') }}" class="card-footer bg-white d-flex gap-2">
            @csrf
            <input name="name" class="form-control form-control-sm @error('name') is-invalid @enderror" placeholder="e.g. Tandoor, Chinese, Desserts" required>
            <button class="btn btn-sm btn-primary text-nowrap"><i class="bi bi-plus-lg"></i> Add station</button>
        </form>
        @error('name')<div class="text-danger small px-3 pb-2">{{ $message }}</div>@enderror
    </div>
</x-layouts.app>
