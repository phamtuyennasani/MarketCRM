@props(['precision' => 0])
@php($model = $attributes->wire('model'))
<flux:input
    x-data="crmMoneyInput($wire, {{ \Illuminate\Support\Js::from($model->value()) }}, {{ $precision }}, {{ $model->hasModifier('live') ? 'true' : 'false' }})"
    x-model="display"
    x-effect="sync()"
    x-on:beforeinput="beforeInput($event)"
    x-on:input="update($event)"
    x-on:compositionend="update($event)"
    x-on:paste="paste($event)"
    data-crm-money-input
    :name="$model->value()"
    type="text"
    :inputmode="$precision > 0 ? 'decimal' : 'numeric'"
    {{ $attributes->whereDoesntStartWith('wire:model')->except(['inputmode', 'type'])->class('tabular-nums')->merge([
        'wire:key' => 'crm-money-'.$model->value(),
        'placeholder' => $precision > 0 ? 'VD: 15.000,5' : 'VD: 1.000.000',
    ]) }}
/>
