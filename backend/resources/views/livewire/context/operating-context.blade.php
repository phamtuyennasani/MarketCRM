<div class="flex flex-wrap items-center gap-x-6 gap-y-2" dusk="operating-context" wire:poll.visible.30s>
    <div><span class="text-zinc-500 dark:text-zinc-400">Kỳ ca</span><span class="ms-2 font-medium">{{ $period?->label ?? 'Chưa có kỳ được chọn' }}</span></div>
    <div><span class="text-zinc-500 dark:text-zinc-400">Ca tại điểm</span>
        @if($shift)<a href="{{ route('crm.shifts.show', $shift->id) }}" wire:navigate class="ms-2 font-medium underline underline-offset-4">{{ $shift->status === 'COUNTING' ? 'Đang kiểm kê' : 'Đang mở' }}</a>
        @else<span class="ms-2 font-medium">Chưa mở</span>@endif
    </div>
    <div><span class="text-zinc-500 dark:text-zinc-400">Chế độ</span><span class="ms-2 font-medium">{{ $shift ? ($shift->operating_mode === 'STOCK_ONLY' ? 'Chỉ kho' : 'Kho và tiền') : 'Chưa chọn' }}</span></div>
</div>
