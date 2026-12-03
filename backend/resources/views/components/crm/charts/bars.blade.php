@props(['items', 'label', 'horizontal' => false])
@php($chart = \App\Modules\Reporting\Resources\DashboardCharts::bars($items))
<div class="crm-chart" role="group" aria-label="{{ $label }}">
    @if($chart['empty'] && !$horizontal)
        <div class="crm-chart-empty">
            <flux:icon.chart-bar class="mb-3 size-8 text-zinc-400" />
            <p class="font-medium text-zinc-700 dark:text-zinc-200">{{ $items === [] ? 'Chưa có dữ liệu theo kỳ' : 'Doanh thu ròng bằng 0' }}</p>
            <p class="mt-1 text-sm text-zinc-500">{{ $items === [] ? 'Biểu đồ sẽ hiển thị khi có kỳ ca trong phạm vi đã chọn.' : 'Các kỳ đã chọn đều có doanh thu ròng bằng 0. Mở số liệu chi tiết để xem bán hàng và điều chỉnh.' }}</p>
        </div>
    @elseif($horizontal)
        <div class="crm-site-bars">
            @forelse($chart['items'] as $bar)
                <div class="crm-site-bar" wire:key="site-chart-{{ $bar['id'] }}">
                    <div class="mb-2 flex items-start justify-between gap-4 text-sm">
                        <span class="min-w-0 font-medium">{{ $bar['label'] }}</span>
                        <span class="shrink-0 tabular-nums {{ $bar['negative'] ? 'text-rose-700 dark:text-rose-400' : '' }}">{{ $bar['formatted'] }} đ</span>
                    </div>
                    <div class="crm-site-track" aria-hidden="true">
                        @if(!$chart['empty'])
                            <span class="crm-site-zero" style="left: {{ 100 - $chart['zero'] }}%"></span>
                            <span @class(['crm-site-fill', 'is-negative' => $bar['negative']]) style="left: {{ 100 - $bar['top'] - $bar['size'] }}%; width: {{ $bar['size'] }}%"></span>
                        @endif
                    </div>
                </div>
            @empty
                <p class="py-6 text-sm text-zinc-500">Chưa có điểm bán trong phạm vi báo cáo.</p>
            @endforelse
        </div>
    @else
        <div class="crm-chart-scroll">
            <div class="crm-column-chart" style="--chart-count: {{ count($chart['items']) }}">
                <div class="crm-chart-axis" aria-hidden="true">
                    @foreach($chart['ticks'] as $tick)
                        <span style="top: {{ $tick['position'] }}%">{{ $tick['label'] }}</span>
                    @endforeach
                </div>
                <div class="crm-chart-plot">
                    <div class="crm-chart-grid" aria-hidden="true">
                        @foreach($chart['ticks'] as $tick)<span style="top: {{ $tick['position'] }}%"></span>@endforeach
                        <span class="crm-chart-zero" style="top: {{ $chart['zero'] }}%"></span>
                    </div>
                    @foreach($chart['items'] as $bar)
                        <div class="crm-chart-column" wire:key="period-chart-{{ $bar['id'] }}" tabindex="0" aria-label="{{ $bar['label'] }}: {{ $bar['formatted'] }} đồng">
                            <div class="crm-chart-tooltip" aria-hidden="true"><strong>{{ $bar['label'] }}</strong><span>{{ $bar['formatted'] }} đ</span></div>
                            <div class="crm-chart-column-plot" aria-hidden="true">
                                <span @class(['crm-column-fill', 'is-negative' => $bar['negative']]) style="top: {{ $bar['top'] }}%; height: {{ $bar['size'] }}%"></span>
                            </div>
                            <div class="crm-chart-caption" aria-hidden="true"><span title="{{ $bar['label'] }}">{{ $bar['label'] }}</span><strong>{{ \App\Modules\Reporting\Resources\DashboardCharts::compact((float) $bar['value']) }}</strong></div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endif
</div>
