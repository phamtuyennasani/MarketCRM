@php
    $summary = $report['summary'];
    $stock = $summary['stock'] ?? [];
    $hasStock = $report['scope']['stock_included'];
    $costs = $summary['costs'] ?? [];
    $format = fn ($value, $decimals = 0) => \App\Modules\Reporting\Resources\DashboardCharts::number($value, $decimals);
    $timeline = array_slice($report['charts']['periods'] ?? [], -8);
    $siteBars = $sites->whereIn('id', $report['scope']['site_ids'])->map(fn ($site) => [
        'id' => $site->id, 'label' => $site->code.' · '.$site->name,
        'value' => $report['charts']['sites'][$site->id] ?? '0',
    ])->values()->all();
    $stockParts = [
        ['label' => 'Có thể bán', 'value' => $stock['sellable_qty'] ?? '0.000', 'color' => 'available'],
        ['label' => 'Tạm giữ', 'value' => $stock['hold_qty'] ?? '0.000', 'color' => 'held'],
        ['label' => 'Đang vận chuyển', 'value' => $stock['transit_qty'] ?? '0.000', 'color' => 'transit'],
    ];
    $stockTotal = (float) ($stock['system_stock_qty'] ?? 0);
    $canDrawStock = $stockTotal > 0 && collect($stockParts)->every(fn ($part) => (float) $part['value'] >= 0);
    $stockOffset = 0;
@endphp
<div class="crm-dashboard space-y-6" dusk="dashboard-charts">
    @if(config('crm.schema_profile') === 'full')
        @php($financialKinds = app(\App\Livewire\Reports\Payments\ReportOptions::class)->kinds(auth()->user()))
        @if($financialKinds !== [])
            <section class="space-y-3 rounded-lg border p-4" dusk="dashboard-financial-reports"><h2 class="font-semibold">Báo cáo tiền và công nợ theo quyền</h2><div class="flex flex-wrap gap-4 text-sm">
                @foreach($financialKinds as $financialKind => $financialLabel)
                    <a class="underline underline-offset-4" href="{{ route('crm.reports.payments.show', array_search($financialKind, \App\Modules\Reporting\Financial\Data\FinancialReportKinds::SLUGS, true)) }}" wire:navigate>{{ $financialLabel }}</a>
                @endforeach
            </div></section>
        @endif
    @endif
    <dl class="crm-kpis">
        <div class="crm-kpi"><dt>Doanh thu ròng</dt><dd>{{ $format($summary['net_sales_amount']) }} <span>đ</span></dd><p>Sau đảo, trả và điều chỉnh giá</p></div>
        <div class="crm-kpi"><dt>Số đơn bán</dt><dd dusk="dashboard-orders">{{ $format($summary['orders_count']) }}</dd><p>Trong kỳ ca đã chọn</p></div>
        <div class="crm-kpi"><dt>Lượng bán ròng</dt><dd>{{ $format($summary['net_sold_qty'], 3) }} <span>kg</span></dd><p>Đã trừ lượng đảo và khách trả</p></div>
        @if($hasStock)
            <div class="crm-kpi"><dt>Tổng tồn kho</dt><dd>{{ $format($stock['system_stock_qty'], 3) }} <span>kg</span></dd><p>Tại mốc dữ liệu đã chọn</p></div>
        @else
            <div class="crm-kpi"><dt>Khách trả hàng</dt><dd>{{ $format($summary['returned_qty'], 3) }} <span>kg</span></dd><p>Trong kỳ ca đã chọn</p></div>
        @endif
    </dl>

    <div @class(['crm-dashboard-primary', 'has-stock' => $hasStock])>
        <section class="crm-dashboard-panel" aria-labelledby="dashboard-revenue-heading">
            <div class="crm-panel-heading"><div><h2 id="dashboard-revenue-heading">Doanh thu theo kỳ</h2><p>Doanh thu ròng · {{ count($report['charts']['periods'] ?? []) > 8 ? '8 kỳ gần nhất trong bộ lọc' : 'Các kỳ trong bộ lọc' }}</p></div><span class="crm-unit">Đơn vị: đồng</span></div>
            <x-crm.charts.bars :items="$timeline" label="Doanh thu ròng theo kỳ ca" />
        </section>
        @if($hasStock)
            <section class="crm-dashboard-panel" aria-labelledby="dashboard-stock-heading" dusk="dashboard-stock-chart">
                <div class="crm-panel-heading"><div><h2 id="dashboard-stock-heading">Cơ cấu tồn kho</h2><p>Khối lượng tại mốc dữ liệu đã chọn</p></div></div>
                <div class="crm-stock-breakdown">
                    <div class="crm-donut" aria-hidden="true">
                        <svg viewBox="0 0 180 180" focusable="false">
                            <circle class="crm-donut-track" cx="90" cy="90" r="70" fill="none" stroke-width="18" />
                            @if($canDrawStock)
                                @foreach($stockParts as $part)
                                    @php($share = (float) $part['value'] / $stockTotal * 100)
                                    <circle class="crm-donut-segment {{ $part['color'] }}" cx="90" cy="90" r="70" fill="none" stroke-width="18" pathLength="100" stroke-dasharray="{{ $share }} {{ 100 - $share }}" stroke-dashoffset="{{ -$stockOffset }}" transform="rotate(-90 90 90)" />
                                    @php($stockOffset += $share)
                                @endforeach
                            @endif
                        </svg>
                        <div class="crm-donut-label"><strong>{{ $format($stock['system_stock_qty'], 3) }}</strong><span>kg tổng tồn</span></div>
                    </div>
                    <dl class="crm-chart-legend">
                        @foreach($stockParts as $part)
                            <div><dt><span class="crm-legend-dot {{ $part['color'] }}" aria-hidden="true"></span>{{ $part['label'] }}</dt><dd>{{ $format($part['value'], 3) }} <span>kg</span></dd></div>
                        @endforeach
                    </dl>
                </div>
                @if($stockTotal === 0.0)<p class="crm-panel-footnote">Chưa có tồn kho trong bộ lọc đã chọn.</p>@endif
                @if((float) ($stock['unverified_excess_qty'] ?? 0) > 0)<p class="crm-panel-footnote">{{ $format($stock['unverified_excess_qty'], 3) }} kg thừa chờ đối chiếu, chưa cộng vào tổng tồn.</p>@endif
            </section>
        @endif
    </div>

    <div class="grid items-start gap-6 xl:grid-cols-2">
        <section class="crm-dashboard-panel" aria-labelledby="dashboard-sites-heading">
            <div class="crm-panel-heading"><div><h2 id="dashboard-sites-heading">Doanh thu theo điểm bán</h2><p>Cùng bộ lọc và kỳ ca với biểu đồ phía trên</p></div></div>
            <x-crm.charts.bars :items="$siteBars" label="So sánh doanh thu ròng giữa các điểm bán" :horizontal="true" />
        </section>
        <section class="crm-dashboard-panel" aria-labelledby="dashboard-costs-heading">
            <div class="crm-panel-heading"><div><h2 id="dashboard-costs-heading">Giá vốn và lãi gộp</h2><p>Theo giá nhập tại mốc đã chọn</p></div></div>
            @if($report['cost_scope']['included'])
                <dl class="crm-cost-summary">
                    @foreach(['net_cogs_amount' => 'Giá vốn bán ròng', 'gross_profit_amount' => 'Lãi gộp bán hàng', 'inventory_value_amount' => 'Giá trị tồn kho'] as $field => $label)
                        @if($field !== 'inventory_value_amount' || $hasStock)
                            <div><dt>{{ $label }}</dt><dd @class(['is-unknown' => ($costs[$field] ?? null) === null, 'is-negative' => ($costs[$field] ?? 0) < 0])>{{ $format($costs[$field] ?? null) }}@if(($costs[$field] ?? null) !== null) <span>đ</span>@endif</dd></div>
                        @endif
                    @endforeach
                </dl>
                @if(!($costs['complete'] ?? true))
                    <div class="crm-dashboard-notice" role="status"><flux:icon.exclamation-triangle class="mt-0.5 size-5 shrink-0" /><p><strong>{{ $format($costs['missing_lot_count']) }} lô chưa đủ giá nhập.</strong> Các chỉ tiêu liên quan hiển thị “Chưa xác định” cho đến khi có đủ giá.</p></div>
                @endif
            @else
                <div class="crm-dashboard-permission"><flux:icon.lock-closed class="size-6 text-zinc-400" /><p>{{ $report['cost_scope']['reason'] === 'NOT_REQUESTED' ? 'Bật “Hiện giá vốn” trong bộ lọc để xem phần này nếu đủ quyền.' : 'Cần quyền xem giá tại tất cả các điểm đã chọn để xem giá vốn và lãi gộp.' }}</p></div>
            @endif
        </section>
    </div>
    <p class="text-sm text-zinc-500">Doanh thu có thể âm khi có trả hàng hoặc điều chỉnh. Tồn kho được tính tại mốc dữ liệu, độc lập với kỳ ca bán hàng.</p>
</div>
