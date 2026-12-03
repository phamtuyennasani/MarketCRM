<div class="crm-operating-context" dusk="operating-context" wire:poll.visible.30s>
    <div><span class="crm-context-label">Kỳ ca</span><span class="crm-context-value">{{ $period?->label ?? 'Chưa có kỳ được chọn' }}</span></div>
    <div><span class="crm-context-label">Ca tại điểm</span><span class="crm-context-value">
        @if($shift)<a href="{{ route('crm.shifts.show', $shift->id) }}" wire:navigate>{{ $shift->status === 'COUNTING' ? 'Đang kiểm kê' : 'Đang mở' }}</a>
        @else<span>Chưa mở</span>@endif
        </span>
    </div>
    <div><span class="crm-context-label">Chế độ</span><span class="crm-context-value">{{ $shift ? ($shift->operating_mode === 'STOCK_ONLY' ? 'Chỉ kho' : 'Kho và tiền') : 'Chưa chọn' }}</span></div>
</div>
