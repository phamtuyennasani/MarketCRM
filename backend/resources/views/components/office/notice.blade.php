@props(['tone' => 'info', 'title' => null])
<div {{ $attributes->class(['office-notice']) }} data-tone="{{ $tone }}" role="{{ $tone === 'danger' ? 'alert' : 'status' }}">
    @if($title)<strong>{{ $title }}</strong>@endif
    <div>{{ $slot }}</div>
    @isset($actions)<div class="office-notice-actions">{{ $actions }}</div>@endisset
</div>
