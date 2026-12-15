@props(['name', 'label' => null, 'options' => [], 'value' => null, 'placeholder' => null, 'help' => null])
@php $dot = str_replace(['[', ']'], ['.', ''], $name); $selected = old($dot, $value); @endphp
<div {{ $attributes->only('class')->merge(['class' => 'mb-3']) }}>
    @if ($label)<label for="{{ $name }}" class="form-label">{{ $label }}</label>@endif
    <select name="{{ $name }}" id="{{ $name }}"
        {{ $attributes->except('class')->merge(['class' => 'form-select'.($errors->has($dot) ? ' is-invalid' : '')]) }}>
        @if ($placeholder !== null)<option value="">{{ $placeholder }}</option>@endif
        @foreach ($options as $key => $text)
            <option value="{{ $key }}" @selected((string) $selected === (string) $key)>{{ $text }}</option>
        @endforeach
    </select>
    @error($dot)<div class="invalid-feedback">{{ $message }}</div>@enderror
    @if ($help)<div class="form-text">{{ $help }}</div>@endif
</div>
