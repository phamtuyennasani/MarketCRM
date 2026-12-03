@props(['label' => null])

<div {{ $attributes->class('crm-table-scroll') }} @if($label) role="region" aria-label="{{ $label }}" tabindex="0" @endif>
    <table class="crm-table">{{ $slot }}</table>
</div>
