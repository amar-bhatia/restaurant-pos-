@props(['icon' => 'bi-inbox', 'title', 'text' => null])
<div class="text-center text-secondary py-5">
    <i class="bi {{ $icon }} fs-1 d-block mb-2"></i>
    <div class="fw-semibold text-body">{{ $title }}</div>
    @if ($text)<div class="small">{{ $text }}</div>@endif
    <div class="mt-3">{{ $slot }}</div>
</div>
