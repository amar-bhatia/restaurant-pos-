@props(['name', 'label' => null, 'type' => 'text', 'value' => null, 'help' => null, 'prefix' => null])
@php $id = $attributes->get('id', str_replace(['[', ']', '.'], '_', $name)); $dot = str_replace(['[', ']'], ['.', ''], $name); @endphp
<div {{ $attributes->only('class')->merge(['class' => 'mb-3']) }}>
    @if ($label)
        <label for="{{ $id }}" class="form-label">{{ $label }}</label>
    @endif
    <div class="{{ $prefix ? 'input-group' : '' }}">
        @if ($prefix)<span class="input-group-text">{{ $prefix }}</span>@endif
        <input type="{{ $type }}" name="{{ $name }}" id="{{ $id }}" value="{{ old($dot, $value) }}"
            {{ $attributes->except('class')->merge(['class' => 'form-control'.($errors->has($dot) ? ' is-invalid' : '')]) }}>
        @error($dot)<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    @if ($help)<div class="form-text">{{ $help }}</div>@endif
</div>
