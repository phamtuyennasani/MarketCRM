<div class="min-w-0 w-full space-y-6" dusk="shift-cash-count">
    <header class="crm-page-header"><h1 class="text-2xl font-semibold">Kiểm đếm quỹ của ca</h1></header>
    @if($entry['cash_count'])
    <flux:button class="crm-wrap-button" :href="route('crm.cash-counts.show',$entry['cash_count']['id'])" wire:navigate>Mở kiểm đếm quỹ đã có</flux:button>
    @else
    <p>Chưa có lần kiểm đếm quỹ. Bắt đầu kiểm kê kho để khóa kho và quỹ cùng một mốc, sau khi đã xác minh mọi lần giao tiền còn chờ.</p>
    <flux:button class="crm-wrap-button" :href="route('crm.stock-counts.index',['site_id'=>$entry['site_id']])" wire:navigate>Mở kiểm kê và bắt đầu đếm</flux:button>
    @endif
</div>
