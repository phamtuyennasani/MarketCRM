@props(['label' => 'Lịch sử chứng từ'])
<ol {{ $attributes->class(['office-timeline']) }} aria-label="{{ $label }}">{{ $slot }}</ol>
