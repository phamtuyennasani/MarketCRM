@props(['title', 'description' => null])
<section {{ $attributes->class(['office-record-section']) }}>
    <header><div><h2>{{ $title }}</h2>@if($description)<p>{{ $description }}</p>@endif</div>@isset($actions)<div>{{ $actions }}</div>@endisset</header>
    {{ $slot }}
</section>
