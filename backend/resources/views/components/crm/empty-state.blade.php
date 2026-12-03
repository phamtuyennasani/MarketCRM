@props(['title', 'description' => null, 'icon' => 'inbox'])

<div {{ $attributes->class('crm-empty') }}>
    @if($icon)<div class="crm-empty-icon" aria-hidden="true"><flux:icon :icon="$icon" variant="outline" class="size-6" /></div>@endif
    <h2>{{ $title }}</h2>
    @if($description)<p>{{ $description }}</p>@endif
    {{ $slot }}
</div>
