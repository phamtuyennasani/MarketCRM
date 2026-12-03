@props(['title', 'description' => null])

<header {{ $attributes->class('crm-page-header') }}>
    <div class="min-w-0">
        @isset($context)<div class="mb-2 text-sm text-zinc-500">{{ $context }}</div>@endisset
        <h1>{{ $title }}</h1>
        @if($description)<p class="crm-page-description">{{ $description }}</p>@endif
        {{ $slot }}
    </div>
    @isset($actions)<div class="crm-page-actions">{{ $actions }}</div>@endisset
</header>
