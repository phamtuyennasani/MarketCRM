<div class="min-w-0 w-full space-y-6" dusk="cash-handover-show">
    <header class="crm-page-header"><div class="min-w-0 space-y-2"><h1 class="text-2xl font-semibold">Bàn giao {{ $entry['code'] }}</h1><p>{{ \App\Livewire\Reports\Payments\ReportDisplay::label($entry['status']) }} · Phân bổ gửi và số thực nhận là các chứng từ riêng.</p></div></header>
    @if(isset($entry['counted_amount']))
    <p dusk="cash-handover-counted">Số thực đếm đã chốt: {{ \App\Support\Display\MoneyFormatter::currency($entry['counted_amount']) }}</p><a class="crm-document-reference underline" href="{{ route('crm.cash-counts.show',$entry['source_cash_count_id']) }}" wire:navigate>Biên bản kiểm đếm nguồn</a>
    @endif
    <div class="flex flex-wrap gap-3">
    @foreach(['save'=>'Sửa phân bổ nháp','send'=>'Đối chiếu và gửi phân bổ'] as $verb=>$label)
        @if($entry['permissions'][$verb])
        <flux:button class="crm-wrap-button" :href="route('crm.cash-handovers.form',[$entry['id'],$verb])" wire:navigate>{{ $label }}</flux:button>
        @endif
    @endforeach
    </div>
    <section class="space-y-4"><h2 class="text-lg font-semibold">Các phần giao nhận</h2>
    @forelse($entry['lines'] as $line)
    <article class="crm-section space-y-3" dusk="cash-handover-line"><h3 class="font-semibold">Phần {{ $line['line_no'] }} · {{ \App\Livewire\Reports\Payments\ReportDisplay::label($line['destination_type']) }} · {{ \App\Livewire\Reports\Payments\ReportDisplay::label($line['status']) }}</h3>
        @if($line['parent_line_id'])
        <p class="text-sm">Chứng từ giao tiếp từ phần người cũ còn giữ; không cộng lần hai vào tổng phân bổ ban đầu.</p>
        @endif
        <dl class="grid gap-3 sm:grid-cols-3"><div><dt>Người giao</dt><dd>@include('livewire.cash.actor',['id'=>$line['giver_id']])</dd></div><div><dt>Người nhận / giữ</dt><dd>@include('livewire.cash.actor',['id'=>$line['recipient_id']])</dd></div><div><dt>Dự kiến giao</dt><dd>{{ \App\Support\Display\MoneyFormatter::currency($line['amount_sent']) }}</dd></div><div><dt>Thực nhận</dt><dd dusk="cash-handover-line-accepted">{{ \App\Support\Display\MoneyFormatter::currency($line['accepted_amount']) }}</dd></div><div><dt>Đã giải trình trách nhiệm</dt><dd>{{ \App\Support\Display\MoneyFormatter::currency($line['documented_amount']) }}</dd></div><div><dt>Còn trách nhiệm</dt><dd dusk="cash-handover-line-outstanding">{{ \App\Support\Display\MoneyFormatter::currency($line['outstanding_amount']) }}</dd></div></dl>
        <div class="flex flex-wrap gap-3">
        @foreach(['receive'=>'Tôi xác nhận thực nhận','dispute'=>'Báo thiếu / tranh chấp','release'=>'Giao tiếp phần còn giữ','resolve'=>'Xử lý trách nhiệm'] as $verb=>$label)
            @if($line['permissions'][$verb])
            <flux:button class="crm-wrap-button" :href="route('crm.cash-handovers.line',[$line['id'],$verb])" wire:navigate>{{ $label }}</flux:button>
            @endif
        @endforeach
        </div>
    </article>
    @empty
    <p>Chưa có phân bổ được gửi.</p>
    @endforelse
    </section>
    <section class="space-y-3"><h2 class="text-lg font-semibold">Các lần thực nhận</h2>
    @forelse($entry['receipts'] as $receipt)
    <article class="crm-section space-y-2"><h3 class="font-medium">{{ $receipt['code'] }} · {{ \App\Support\Display\MoneyFormatter::currency($receipt['accepted_amount']) }}</h3><p>{{ \App\Livewire\Reports\Payments\ReportDisplay::time($receipt['confirmed_at']) }}</p><p>Người tự xác nhận: @include('livewire.cash.actor',['id'=>$receipt['confirmed_by']])</p><p>{{ $receipt['evidence_note'] }}</p>
        @if($receipt['cash_source_id'])
        <p>Nguồn tiền thực nhận: {{ $receipt['source_use']===null?'Chưa sử dụng':'Đã sử dụng một lần: '.\App\Livewire\Reports\Payments\ReportDisplay::label($receipt['source_use']['purpose']) }}. Dùng toàn bộ một lần để mở hoặc cấp quỹ.</p>
        @if($entry['permissions']['full_view'])
        <a class="crm-document-reference underline" href="{{ route('crm.cash-sources.index',['site_id'=>$entry['site_id']]) }}" wire:navigate>Đối chiếu nguồn và lần sử dụng</a>
        @endif
        @else
        <p>Tiền quản lý thực nhận; chứng từ này không là nguồn mở/cấp quỹ tại sạp.</p>
        @endif
    </article>
    @empty
    <p>Chưa ghi nhận lần nhận tiền thực tế.</p>
    @endforelse
    </section>
    <section class="space-y-3"><h2 class="text-lg font-semibold">Báo thiếu và xử lý trách nhiệm</h2>
    @forelse($entry['resolutions'] as $resolution)
    <article class="crm-section space-y-2"><h3 class="font-medium">{{ $resolution['code'] }} · {{ $resolution['resolution_kind']==='DISPUTE_ACK'?'Báo thiếu / tranh chấp':'Quyết định trách nhiệm' }}</h3><p>{{ \App\Support\Display\MoneyFormatter::currency($resolution['amount']) }} · {{ $resolution['reason'] }}</p><p>{{ $resolution['evidence_note'] }}</p><p>Người ghi nhận: @include('livewire.cash.actor',['id'=>$resolution['actor_id']])</p><p>Người chịu trách nhiệm: @include('livewire.cash.actor',['id'=>$resolution['responsible_user_id']])</p><p class="text-sm">Giấy tờ này không ghi nhận tiền đã nhận hoặc tạo nguồn quỹ.</p></article>
    @empty
    <p>Chưa có chứng từ báo thiếu hoặc xử lý trách nhiệm.</p>
    @endforelse
    </section>
    {{ $history->links() }}
</div>
