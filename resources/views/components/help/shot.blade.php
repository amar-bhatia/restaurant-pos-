@props(['name', 'caption', 'phone' => false])
{{-- Screenshots live in public/manual-img/ and are regenerated with `npm run docs`. --}}
<figure class="help-shot {{ $phone ? 'phone' : '' }}">
    <img src="{{ asset('manual-img/'.$name.'.png') }}" alt="{{ $caption }}" loading="lazy">
    <figcaption>{{ $caption }}</figcaption>
</figure>
