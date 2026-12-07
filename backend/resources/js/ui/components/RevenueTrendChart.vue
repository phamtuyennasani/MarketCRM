<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { revenueAxis, type RevenueSeries } from '../revenue-trend';

const props = defineProps<{ series: readonly RevenueSeries[]; label?: string }>();
const hiddenSeries = defineModel<string[]>('hiddenSeries', { default: () => [] });
const isVisible = (id: string) => !hiddenSeries.value.includes(id);
function toggleSeries(id: string) {
    hiddenSeries.value = isVisible(id) ? [...hiddenSeries.value, id] : hiddenSeries.value.filter(value => value !== id);
    tooltip.value = '';
}
const viewport = ref<HTMLElement>();
const width = ref(720);
const height = 224, baseline = 180, left = 48, right = 20;
const tooltip = ref('');
const amount = new Intl.NumberFormat('vi-VN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const currency = new Intl.NumberFormat('vi-VN');
const axis = computed(() => revenueAxis(props.series.filter(series => isVisible(series.id)).flatMap(series => series.items.map(item => item.value))));
const tickFormat = new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 2 });
const lines = computed(() => props.series.map((series, seriesIndex) => {
    const interval = Math.max(1, Math.ceil(series.items.length / Math.max(2, Math.floor((width.value - 120) / 100))));
    const points = series.items.map((item,index) => ({
        ...item,
        x: series.items.length === 1 ? (left + width.value - right) / 2 : 76 + index * (width.value - 120) / Math.max(1, series.items.length - 1),
        y: baseline - item.value / axis.value.max * 160,
        text: amount.format(item.value),
        description: `${series.label} · ${item.description ?? `Ca ngày ${item.label}: ${currency.format(item.value * 1_000_000)}đ`}`,
        showLabel: index === series.items.length - 1 || index % interval === 0 && series.items.length - 1 - index >= interval,
    }));
    return {
        ...series, points, total: series.id === 'total',
        dash: series.id !== 'total' && seriesIndex % 2 === 0 ? '5 3' : undefined,
        path: points.map((point,index) => `${index ? 'L' : 'M'} ${point.x},${point.y}`).join(' '),
    };
}).sort((a,b) => Number(a.total) - Number(b.total)));
const totalPoints = computed(() => (lines.value.find(line => line.total) ?? lines.value[0])?.points ?? []);
const visibleLines = computed(() => lines.value.filter(line => isVisible(line.id)));
let observer: ResizeObserver | undefined;
onMounted(() => {
    const element = viewport.value;
    if (!element) return;
    const resize = () => { width.value = Math.max(640, Math.round(element.getBoundingClientRect().width)); };
    resize();
    observer = new ResizeObserver(resize);
    observer.observe(element);
});
onUnmounted(() => observer?.disconnect());
</script>

<template>
    <div ref="viewport" class="crm-revenue-chart">
        <div class="crm-revenue-chart__legend" role="group" aria-label="Ẩn hoặc hiện các đường doanh thu">
            <button v-for="item in series" :key="item.id" type="button" :aria-pressed="isVisible(item.id)" :aria-label="`${isVisible(item.id) ? 'Ẩn' : 'Hiện'} đường ${item.label}`" :class="{ 'is-total': item.id === 'total', 'is-hidden': !isVisible(item.id) }" @click="toggleSeries(item.id)"><i :style="{ backgroundColor: item.color }" aria-hidden="true"></i><span>{{ item.label }}</span></button>
        </div>
        <div v-show="tooltip" class="crm-revenue-chart__tooltip" role="status">{{ tooltip }}</div>
        <div class="crm-revenue-chart__scroll">
            <svg class="crm-revenue-chart__svg" :viewBox="`0 0 ${width} ${height}`" role="img" :aria-label="label ?? 'Xu hướng doanh thu theo ngày ca'">
                <g v-for="tick in axis.ticks" :key="tick">
                    <line :x1="left" :x2="width - right" :y1="baseline - tick / axis.max * 160" :y2="baseline - tick / axis.max * 160" :stroke="tick ? '#bfcbc2' : '#66746a'" :stroke-dasharray="tick ? '3 3' : undefined" :stroke-width="tick ? 1 : 1.2" />
                    <text x="40" :y="baseline - tick / axis.max * 160 + 4" text-anchor="end" class="crm-revenue-chart__label">{{ tickFormat.format(tick) }}</text>
                </g>
                <g v-for="line in visibleLines" :key="line.id" :aria-label="line.label">
                    <path :d="line.path" fill="none" :stroke="line.color" :stroke-width="line.total ? 3 : 1.8" :stroke-dasharray="line.dash" stroke-linecap="round" stroke-linejoin="round" />
                    <circle v-for="point in line.points" :key="point.label" class="crm-revenue-chart__point" :cx="point.x" :cy="point.y" :r="line.total ? 4.5 : 3" fill="#fff" :stroke="line.color" :stroke-width="line.total ? 2.5 : 1.8" :tabindex="point.showLabel ? 0 : -1" :aria-label="point.description" @mouseenter="tooltip = point.description" @mouseleave="tooltip = ''" @focus="tooltip = point.description" @blur="tooltip = ''" />
                </g>
                <g v-for="(point,index) in totalPoints" :key="point.label">
                    <text v-if="point.showLabel && isVisible('total')" :x="point.x" :y="point.y - 12" text-anchor="middle" class="crm-revenue-chart__label crm-revenue-chart__value" :class="{ 'is-current': index === totalPoints.length - 1 }">{{ point.text }}</text>
                    <text v-if="point.showLabel" :x="point.x" y="200" text-anchor="middle" class="crm-revenue-chart__label" :class="{ 'is-current': index === totalPoints.length - 1 }">{{ point.label }}</text>
                </g>
            </svg>
        </div>
        <p v-if="!totalPoints.length" class="crm-revenue-chart__empty" role="status">Chưa có dữ liệu doanh thu.</p>
        <p v-else-if="!visibleLines.length" class="crm-revenue-chart__empty" role="status">Đã ẩn tất cả đường. Bấm chú giải để hiện lại.</p>
    </div>
</template>
