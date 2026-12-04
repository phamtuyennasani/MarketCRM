@props(['title', 'description' => null, 'icon' => 'inbox'])
<div {{ $attributes->class(['office-empty']) }} role="status">
    <flux:icon :name="$icon" class="office-empty-icon" aria-hidden="true" />
    <h2>{{ $title }}</h2>
    @if($description)<p>{{ $description }}</p>@endif
    {{ $slot }}
</div>
