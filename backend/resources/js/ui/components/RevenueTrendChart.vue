<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, useId } from 'vue';
import { revenueAxis, type RevenuePoint } from '../revenue-trend';

const props = defineProps<{ items: readonly RevenuePoint[]; label?: string }>();
const viewport = ref<HTMLElement>();
const width = ref(720);
const height = 224, baseline = 180, left = 48, right = 20;
const gradientId = `revenue-area-${useId()}`;
const tooltip = ref('');
const amount = new Intl.NumberFormat('vi-VN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const currency = new Intl.NumberFormat('vi-VN');
const axis = computed(() => revenueAxis(props.items.map(item => item.value)));
const tickFormat = new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 2 });
const labelInterval = computed(() => Math.max(1, Math.ceil(props.items.length / Math.max(2, Math.floor((width.value - 120) / 100)))));
const points = computed(() => props.items.map((item, index) => ({
    ...item,
    x: props.items.length === 1 ? (left + width.value - right) / 2 : 76 + index * (width.value - 120) / Math.max(1, props.items.length - 1),
    y: baseline - item.value / axis.value.max * 160,
    text: amount.format(item.value),
    description: item.description ?? `Ca ngày ${item.label}: ${currency.format(item.value * 1_000_000)}đ`,
    showLabel: index % labelInterval.value === 0 || index === props.items.length - 1,
})));
const line = computed(() => points.value.map((point,index) => `${index ? 'L' : 'M'} ${point.x},${point.y}`).join(' '));
const area = computed(() => {
    const first = points.value[0], last = points.value.at(-1);
    return first && last ? `M ${first.x},${baseline} ${points.value.map(point => `L ${point.x},${point.y}`).join(' ')} L ${last.x},${baseline} Z` : '';
});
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
        <div v-show="tooltip" class="crm-revenue-chart__tooltip" role="status">{{ tooltip }}</div>
        <div class="crm-revenue-chart__scroll">
            <svg class="crm-revenue-chart__svg" :viewBox="`0 0 ${width} ${height}`" role="img" :aria-label="label ?? 'Xu hướng doanh thu theo ngày ca'">
                <defs><linearGradient :id="gradientId" x1="0" x2="0" y1="0" y2="1"><stop offset="0%" stop-color="#0f5132" stop-opacity=".22" /><stop offset="100%" stop-color="#0f5132" stop-opacity=".01" /></linearGradient></defs>
                <g v-for="tick in axis.ticks" :key="tick">
                    <line :x1="left" :x2="width - right" :y1="baseline - tick / axis.max * 160" :y2="baseline - tick / axis.max * 160" :stroke="tick ? '#bfcbc2' : '#66746a'" :stroke-dasharray="tick ? '3 3' : undefined" :stroke-width="tick ? 1 : 1.2" />
                    <text x="40" :y="baseline - tick / axis.max * 160 + 4" text-anchor="end" class="crm-revenue-chart__label">{{ tickFormat.format(tick) }}</text>
                </g>
                <path :d="area" :fill="`url(#${gradientId})`" />
                <path :d="line" fill="none" stroke="#0f5132" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" />
                <g v-for="(point,index) in points" :key="point.label">
                    <circle class="crm-revenue-chart__point" :cx="point.x" :cy="point.y" :r="index === points.length - 1 ? 5.5 : 4.5" :fill="index === points.length - 1 ? '#0f5132' : '#fff'" :stroke="index === points.length - 1 ? '#fff' : '#0f5132'" stroke-width="2.5" tabindex="0" :aria-label="point.description" @mouseenter="tooltip = point.description" @mouseleave="tooltip = ''" @focus="tooltip = point.description" @blur="tooltip = ''" />
                    <text v-if="point.showLabel" :x="point.x" :y="point.y - 12" text-anchor="middle" class="crm-revenue-chart__label crm-revenue-chart__value" :class="{ 'is-current': index === points.length - 1 }">{{ point.text }}</text>
                    <text v-if="point.showLabel" :x="point.x" y="200" text-anchor="middle" class="crm-revenue-chart__label" :class="{ 'is-current': index === points.length - 1 }">{{ point.label }}</text>
                </g>
            </svg>
        </div>
    </div>
</template>
