@props(['tone' => 'neutral'])
<span {{ $attributes->class(['office-status']) }} data-tone="{{ $tone }}">{{ $slot }}</span>
