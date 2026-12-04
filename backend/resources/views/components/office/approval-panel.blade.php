@props(['title' => 'Quyết định', 'description' => null])
<aside {{ $attributes->class(['office-approval-panel']) }} aria-label="{{ $title }}">
    <h2>{{ $title }}</h2>
    @if($description)<p class="office-muted">{{ $description }}</p>@endif
    {{ $slot }}
    @isset($actions)<div class="office-approval-actions">{{ $actions }}</div>@endisset
</aside>
