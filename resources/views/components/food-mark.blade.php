@props(['type'])
@php $value = $type instanceof \App\Core\Enums\FoodType ? $type : \App\Core\Enums\FoodType::tryFrom((string) $type) ?? \App\Core\Enums\FoodType::Veg; @endphp
<span class="food-mark {{ $value->value }}" title="{{ $value->label() }}"></span>
