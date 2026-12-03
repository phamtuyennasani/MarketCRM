@props(['sites', 'label' => 'Sạp'])

<flux:select :label="$label" {{ $attributes }}>
    <option value="">Tất cả sạp</option>
    @foreach ($sites as $site)
        <option value="{{ $site->id }}">{{ $site->code }} · {{ $site->name }}{{ $site->is_active ? '' : ' (lịch sử)' }}</option>
    @endforeach
</flux:select>
