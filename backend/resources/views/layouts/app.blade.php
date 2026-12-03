<x-layouts::app.sidebar :title="$title ?? null">
    <flux:main class="crm-main" id="crm-main-content" tabindex="-1">
        {{ $slot }}
    </flux:main>
</x-layouts::app.sidebar>
