@props(['tone' => 'neutral'])

<div {{ $attributes->class('crm-notice')->merge(['role' => $tone === 'danger' ? 'alert' : 'status']) }} data-tone="{{ $tone }}">{{ $slot }}</div>
