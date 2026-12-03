<div {{ $attributes->merge(['class'=>'min-w-0 w-full space-y-6']) }}
    x-data="{ unresolved: false, initial: '', last: '', dirty: false }"
    x-init="initial = JSON.stringify($wire.form); last = $wire.result.document_id || ''"
    x-on:crm-financial-submit="unresolved = true"
    x-effect="
        const known = $wire.result.document_id || '';
        if (known) {
            unresolved = false;
            if (known !== last) { initial = JSON.stringify($wire.form); last = known; }
        } else if (!$wire.pending &amp;&amp; Object.keys($wire.confirmedInput).length === 0) {
            unresolved = false;
        }
        dirty = unresolved || $wire.pending || JSON.stringify($wire.form) !== initial;
    "
    x-bind:data-crm-dirty="dirty ? 'true' : 'false'">
    <section x-show="unresolved || $wire.pending" x-cloak class="crm-notice space-y-3" data-tone="warning" role="status" dusk="financial-command-unknown">
        <p>Chưa xác định được kết quả. Giữ nguyên nội dung và mã yêu cầu để tra lại.</p>
        <div class="flex flex-wrap gap-3"><flux:button class="crm-wrap-button" wire:click="lookupResult" wire:loading.attr="disabled" dusk="financial-command-lookup">Tra kết quả</flux:button><flux:button class="crm-wrap-button" wire:click="post" x-on:click="unresolved = true" wire:loading.attr="disabled" dusk="financial-command-retry">Thử lại cùng yêu cầu</flux:button></div>
    </section>
    <div class="space-y-6" x-bind:inert="unresolved || $wire.pending" dusk="financial-command-content">{{ $slot }}</div>
</div>
