@foreach(['segments'=>'Phân bổ theo khách/người hưởng','entries'=>'Các lần ghi sổ nợ','intents'=>'Các khoản đang dành','payouts'=>'Các lần chi thực tế','children'=>'Phân bổ tiếp từ người đang giữ','receipts'=>'Các lần thực nhận','resolutions'=>'Tranh chấp và quyết định trách nhiệm','source_uses'=>'Nguồn đã dùng mở/cấp quỹ','activity_receipts'=>'Thực nhận phát sinh trong khoảng','activity_resolutions'=>'Quyết định phát sinh trong khoảng'] as $group => $heading)
    @if(($row[$group] ?? []) !== [])
        <details class="crm-report-nested crm-document-reference" dusk="financial-nested-{{ $group }}"><summary class="cursor-pointer text-sm font-medium">{{ $heading }} · {{ count($row[$group]) }}</summary>
            <div class="mt-3 divide-y divide-zinc-200 dark:divide-zinc-800">
                @foreach($row[$group] as $detail)
                    <div class="space-y-2 py-3 text-sm">
                        <p class="font-medium">{{ isset($detail['kind']) ? \App\Livewire\Reports\Payments\ReportDisplay::label($detail['kind']) : '' }}{{ isset($detail['destination_type']) ? \App\Livewire\Reports\Payments\ReportDisplay::label($detail['destination_type']) : '' }}{{ isset($detail['resolution_kind']) ? \App\Livewire\Reports\Payments\ReportDisplay::label($detail['resolution_kind']) : '' }}{{ isset($detail['purpose']) ? \App\Livewire\Reports\Payments\ReportDisplay::label($detail['purpose']) : '' }}</p>
                        @if(isset($detail['customer_name']))
                            <p>Khách: {{ $detail['customer_name'] }}</p>
                        @elseif(isset($detail['customer_id']))
                            <p>Khách được phân bổ: <span class="break-all font-mono text-xs">{{ $detail['customer_id'] }}</span></p>
                        @endif
                        @foreach(['giver'=>'Người giao','recipient'=>'Người nhận','receiver'=>'Người thực nhận','actor'=>'Người xử lý','responsible_user'=>'Người chịu trách nhiệm'] as $party => $partyLabel)
                            @if(isset($detail[$party.'_name']))
                                <p>{{ $partyLabel }}: {{ $detail[$party.'_name'] }}</p>
                            @elseif(isset($detail[$party.'_id']))
                                <p>{{ $partyLabel }}: <span class="break-all font-mono text-xs">{{ $detail[$party.'_id'] }}</span></p>
                            @endif
                        @endforeach
                        <dl class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            @foreach(\App\Livewire\Reports\Payments\ReportDisplay::metrics($detail) as $metric)
                                <div><dt class="text-xs text-zinc-500">{{ $metric['label'] }}</dt><dd class="font-mono crm-document-reference">{{ $metric['value'] }}</dd></div>
                            @endforeach
                        </dl>
                        <p class="text-xs text-zinc-500">
                            @if(isset($detail['sequence']))
                                Lần ghi {{ $detail['sequence'] }} ·
                            @endif
                            {{ \App\Livewire\Reports\Payments\ReportDisplay::time($detail['posted_at'] ?? $detail['confirmed_at'] ?? $detail['decided_at'] ?? $detail['finalized_at'] ?? $detail['created_at'] ?? null) }}
                            @if(isset($detail['status']))
                                · {{ \App\Livewire\Reports\Payments\ReportDisplay::label($detail['status']) }}
                            @endif
                        </p>
                        @if(isset($detail['cash_session_id']))
                            <p class="text-xs text-zinc-500">Quỹ đích: <span class="break-all font-mono">{{ $detail['cash_session_id'] }}</span></p>
                        @endif
                    </div>
                @endforeach
            </div>
        </details>
    @endif
@endforeach
