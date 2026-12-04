@props(['title', 'description' => null])
<header {{ $attributes->class(['office-page-heading']) }}>
    <div class="office-page-heading__copy">
        @isset($context)<div class="office-breadcrumb">{{ $context }}</div>@endisset
        <h1>{{ $title }}</h1>
        @if($description)<p>{{ $description }}</p>@endif
    </div>
    @isset($actions)<div class="office-page-actions">{{ $actions }}</div>@endisset
    {{ $slot }}
</header>
