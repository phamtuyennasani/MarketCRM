<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

<title>
    {{ filled($title ?? null) ? $title.' - '.config('app.name', 'Laravel') : config('app.name', 'Laravel') }}
</title>

<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">

@fonts

<meta name="crm-presentation" content="{{ $presentation ?? 'legacy' }}">
<script type="application/json" data-crm-presentation-routes>@json(\App\Support\Crm\Presentation::officePaths())</script>
@if(($presentation ?? 'legacy') === 'office')
    @vite(['resources/css/office.css', 'resources/js/office.js'])
@else
    @vite(['resources/css/app.css', 'resources/js/app.js'])
@endif
@fluxAppearance
