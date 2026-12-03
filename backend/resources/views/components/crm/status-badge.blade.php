@props(['tone' => 'neutral'])

<span {{ $attributes->class('crm-badge') }} data-tone="{{ $tone }}">{{ $slot }}</span>
