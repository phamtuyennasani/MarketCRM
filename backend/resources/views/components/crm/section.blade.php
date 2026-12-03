@props(['title' => null, 'description' => null])

<section {{ $attributes->class('crm-section') }}>
    @if($title || isset($actions))
        <div class="crm-section-heading">
            <div>
                @if($title)<h2>{{ $title }}</h2>@endif
                @if($description)<p class="crm-section-description">{{ $description }}</p>@endif
            </div>
            @isset($actions)<div class="crm-page-actions">{{ $actions }}</div>@endisset
        </div>
    @endif
    {{ $slot }}
</section>
