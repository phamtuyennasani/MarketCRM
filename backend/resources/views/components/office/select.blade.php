@props(['id', 'label', 'error' => null, 'hint' => null])
@php
    $describedBy = trim(($attributes->get('aria-describedby') ?? '').' '.($error ? $id.'-error' : ($hint ? $id.'-hint' : '')));
    $controlAttributes = $attributes->except(['aria-invalid', 'aria-describedby'])->class(['office-select'])->merge([
        'aria-invalid' => $error ? 'true' : $attributes->get('aria-invalid'),
        'aria-describedby' => $describedBy !== '' ? $describedBy : null,
    ]);
@endphp
<x-office.form-field :for="$id" :label="$label" :error="$error" :hint="$hint">
    <select {{ $controlAttributes }} id="{{ $id }}">{{ $slot }}</select>
</x-office.form-field>
