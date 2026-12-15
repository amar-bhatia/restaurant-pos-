@props(['type' => 'tip'])
<div class="help-note {{ $type }}">
    <i class="bi {{ $type === 'warning' ? 'bi-exclamation-triangle' : 'bi-lightbulb' }}"></i>
    <div>{{ $slot }}</div>
</div>
