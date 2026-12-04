@if(\App\Support\Crm\Presentation::office())
<x-layouts::office :title="$title ?? null">{{ $slot }}</x-layouts::office>
@else
<x-layouts::app.sidebar :title="$title ?? null">
    <flux:main class="crm-main" id="crm-main-content" tabindex="-1">
        {{ $slot }}
    </flux:main>
</x-layouts::app.sidebar>
@endif
