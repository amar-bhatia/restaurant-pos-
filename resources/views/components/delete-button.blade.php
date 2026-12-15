@props(['action', 'confirm' => 'Delete this?', 'label' => null])
<form method="POST" action="{{ $action }}" data-confirm="{{ $confirm }}" class="d-inline">
    @csrf @method('DELETE')
    <button {{ $attributes->merge(['class' => 'btn btn-sm btn-outline-danger', 'type' => 'submit', 'title' => 'Delete']) }}>
        <i class="bi bi-trash"></i>@if ($label) {{ $label }}@endif
    </button>
</form>
