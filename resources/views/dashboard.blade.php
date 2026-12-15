<x-layouts.app title="Dashboard">
    <x-page-header title="Welcome, {{ auth()->user()->name }}" subtitle="Get {{ $currentOutlet?->name }} ready for billing" />

    <div class="card">
        <div class="card-header bg-white fw-semibold">Setup checklist</div>
        <ul class="list-group list-group-flush">
            @foreach ($steps as [$label, $count, $route])
                <li class="list-group-item d-flex align-items-center gap-3">
                    <i class="bi {{ $count ? 'bi-check-circle-fill text-success' : 'bi-circle text-secondary' }} fs-5"></i>
                    <span class="me-auto">{{ $label }}</span>
                    <span class="text-secondary small">{{ $count }}</span>
                    @if (Route::has($route))
                        <a href="{{ route($route) }}" class="btn btn-sm btn-outline-primary">Open</a>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
</x-layouts.app>
