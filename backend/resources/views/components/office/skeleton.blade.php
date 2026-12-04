@props(['rows' => 5, 'label' => 'Đang tải dữ liệu'])
<div {{ $attributes->class(['office-skeleton']) }} role="status" aria-label="{{ $label }}">
    <span class="sr-only">{{ $label }}</span>
    @for($row = 0; $row < $rows; $row++)<div aria-hidden="true"><span></span><span></span><span></span></div>@endfor
</div>
