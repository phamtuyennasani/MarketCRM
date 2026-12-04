@props(['label', 'for', 'error' => null, 'hint' => null])
<div {{ $attributes->class(['office-form-field']) }}>
    <label for="{{ $for }}">{{ $label }}</label>
    {{ $slot }}
    @if($error)<p id="{{ $for }}-error" class="office-field-error" role="alert">{{ $error }}</p>@elseif($hint)<p id="{{ $for }}-hint" class="office-field-hint">{{ $hint }}</p>@endif
</div>
