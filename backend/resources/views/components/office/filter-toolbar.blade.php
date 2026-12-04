@props(['label' => 'Bộ lọc', 'count' => null])
<section {{ $attributes->class(['office-filter-toolbar']) }} aria-label="{{ $label }}">
    <div class="office-filter-fields">{{ $slot }}</div>
    @isset($actions)<div class="office-filter-actions">{{ $actions }}</div>@endisset
    @if($count !== null)<p class="office-filter-count" aria-live="polite">{{ $count }}</p>@endif
</section>
