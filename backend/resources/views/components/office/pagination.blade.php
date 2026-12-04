@props(['page', 'lastPage', 'total', 'label' => 'kết quả', 'pageName' => 'page'])
<nav {{ $attributes->class(['office-pagination']) }} aria-label="Phân trang">
    <p>{{ $total }} {{ $label }} <span class="office-muted">— Trang {{ $page }}/{{ max(1, $lastPage) }}</span></p>
    <div>
        <flux:button size="sm" wire:click="previousPage('{{ $pageName }}')" :disabled="$page <= 1" aria-label="Trang trước" icon="chevron-left" />
        <flux:button size="sm" wire:click="nextPage('{{ $pageName }}')" :disabled="$page >= $lastPage" aria-label="Trang sau" icon="chevron-right" />
    </div>
</nav>
