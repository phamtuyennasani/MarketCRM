@props(['label', 'busy' => false])
<div class="office-table-block" x-data="{
    wide: false,
    observer: null,
    init() {
        this.observer = new ResizeObserver(() => { this.wide = this.$refs.region.scrollWidth > this.$refs.region.clientWidth + 1; });
        this.observer.observe(this.$refs.region);
        this.observer.observe(this.$refs.table);
    },
    destroy() { this.observer?.disconnect(); }
}">
    <p class="office-table-hint" x-show="wide" x-cloak>Cuộn ngang để xem đầy đủ bảng.</p>
    <div x-ref="region" class="office-table-region" role="region" aria-label="{{ $label }}" tabindex="0" @if($busy) aria-busy="true" @endif>
    <table x-ref="table" {{ $attributes->class(['office-table']) }}>
        <caption class="sr-only">{{ $label }}</caption>
        @isset($head)<thead>{{ $head }}</thead>@endisset
        <tbody>{{ $slot }}</tbody>
        @isset($foot)<tfoot>{{ $foot }}</tfoot>@endisset
    </table>
    </div>
</div>
