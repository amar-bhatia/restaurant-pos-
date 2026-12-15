@props(['title', 'subtitle' => null])
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <div class="me-auto">
        <h1 class="h4 mb-0">{{ $title }}</h1>
        @if ($subtitle)
            <div class="text-secondary small">{{ $subtitle }}</div>
        @endif
    </div>
    {{ $slot }}
</div>
