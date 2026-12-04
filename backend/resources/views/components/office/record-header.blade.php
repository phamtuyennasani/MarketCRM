@props(['title', 'reference' => null, 'description' => null])
<header {{ $attributes->class(['office-record-header']) }}>
    @isset($back)<div class="office-breadcrumb">{{ $back }}</div>@endisset
    <div class="office-record-heading"><div><h1>{{ $title }}</h1>@if($reference)<p class="office-reference">{{ $reference }}</p>@endif</div>@isset($status){{ $status }}@endisset</div>
    @if($description)<p class="office-muted">{{ $description }}</p>@endif
    @isset($actions)<div class="office-page-actions">{{ $actions }}</div>@endisset
    {{ $slot }}
</header>
