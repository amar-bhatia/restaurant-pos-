@props(['name', 'label', 'checked' => false, 'help' => null, 'value' => '1'])
@php $dot = str_replace(['[', ']'], ['.', ''], $name); $isChecked = old() ? (bool) old($dot) : $checked; $id = $attributes->get('id', str_replace(['[', ']', '.'], '_', $name)); @endphp
<div {{ $attributes->only('class')->merge(['class' => 'form-check form-switch mb-3']) }}>
    <input type="hidden" name="{{ $name }}" value="0">
    <input class="form-check-input" type="checkbox" role="switch" name="{{ $name }}" id="{{ $id }}" value="{{ $value }}" @checked($isChecked)>
    <label class="form-check-label" for="{{ $id }}">{{ $label }}</label>
    @if ($help)<div class="form-text mt-0">{{ $help }}</div>@endif
</div>
