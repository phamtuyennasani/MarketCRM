<script setup lang="ts">
import { computed, onUnmounted, ref } from 'vue';
import UiSelect from '../components/UiSelect.vue';
import DateRangeFilter from '../components/DateRangeFilter.vue';
import RevenueTrendChart from '../components/RevenueTrendChart.vue';
import { notify } from '../state';
import { format, isSameDay } from 'date-fns';
import { siteOptions, revenueDays } from '../fixtures/dashboard';
import { revenueRangeStart, revenueView, type RevenueView } from '../revenue-trend';
import product1 from '../assets/st001-product-1.jpeg';
import product2 from '../assets/st001-product-2.jpeg';
import product3 from '../assets/st001-product-3.jpeg';
import product4 from '../assets/st001-product-4.jpeg';
const emit = defineEmits<{ destination: [label: string] }>();
const siteId = ref('all');
const dateRange = ref<[Date, Date]>([new Date(2026, 11, 4), new Date(2026, 11, 4)]);
const refreshing = ref(false);
const chartView = ref<RevenueView>('week');
const chartViews: { id: RevenueView; label: string }[] = [{ id: 'week', label: 'Tuần' }, { id: 'month', label: 'Tháng' }, { id: 'quarter', label: 'Quý' }];
const rangeLabel = computed(() => isSameDay(dateRange.value[0], dateRange.value[1])
    ? `Ca ngày ${format(dateRange.value[0], 'dd/MM/yyyy')}`
    : `Ca ngày ${format(dateRange.value[0], 'dd/MM/yyyy')} – ${format(dateRange.value[1], 'dd/MM/yyyy')}`);
const closingLabel = computed(() => `Cuối ca ngày ${format(dateRange.value[1], 'dd/MM/yyyy')}`);
const chart = computed(() => revenueView(revenueDays, chartView.value, dateRange.value));
const activeChartView = computed(() => chartViews.find(view => isSameDay(dateRange.value[0], revenueRangeStart(dateRange.value[1], view.id)))?.id);
function applyChartView(view: RevenueView) {
    chartView.value = view;
    dateRange.value = [revenueRangeStart(dateRange.value[1], view), dateRange.value[1]];
}
let refreshTimer: ReturnType<typeof setTimeout> | undefined;
function refresh() {
    if (refreshing.value) return;
    refreshing.value = true;
    refreshTimer = setTimeout(() => { refreshing.value = false; notify('Đã làm mới dữ liệu minh họa.'); }, 320);
}
function jumpToQueue() {
    const queue = document.getElementById('priority-queue');
    queue?.scrollIntoView({ behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth', block: 'center' });
    queue?.focus({ preventScroll: true });
}
function exportDemo() {
    const rows = [['Mẫu thiết kế ST-001 — dữ liệu minh họa'], ['Doanh thu ròng','54850000'], ['Tổng thực thu','52600000'], ['Dư nợ tại mốc','48650000'], ['Sản lượng bán (kg)','2185.500'], ['Tồn tại mốc (kg)','1797.500']];
    const csv = '\uFEFF' + rows.map(row => row.map(value => '"' + value.replaceAll('"','""') + '"').join(',')).join('\r\n');
    const url = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
    const a = document.createElement('a'); a.href = url; a.download = 'ST-001-du-lieu-minh-hoa.csv'; a.click(); URL.revokeObjectURL(url);
    notify('Đã xuất CSV dữ liệu minh họa.');
}
onUnmounted(() => clearTimeout(refreshTimer));
</script>

<template>
<main class="flex-1 p-xl flex flex-col gap-lg ui-main" id="crm-main" tabindex="-1">

<div class="flex items-start justify-between gap-lg dash-reveal">
<div class="flex flex-col gap-xs min-w-0 flex-1">
<div class="flex items-center gap-sm flex-wrap">
<h1 class="font-headline text-headline-lg text-on-surface">Tổng quan toàn chợ</h1>
</div>
<p class="font-body text-body-md text-on-surface-variant">
      Bức tranh điều hành toàn chợ trong phạm vi 6 sạp được phân quyền: doanh thu, thực thu, dư nợ, tồn kho, tiến độ chốt ca và đầu việc cần xử lý ngay.
    </p>
</div>
<div class="flex items-center gap-sm shrink-0">
<button :aria-busy="refreshing" :disabled="refreshing" @click="refresh" class="min-h-[40px] px-md py-xs bg-surface-container-lowest text-on-surface border border-outline-variant hover:bg-surface-container-low focus:outline-none focus:ring-2 focus:ring-primary/30 rounded font-label text-label-md inline-flex items-center gap-xs shrink-0 whitespace-nowrap" id="btn-refresh" type="button">
<span :class="{ 'ui-spin': refreshing }" aria-hidden="true" class="material-symbols-outlined text-title-md shrink-0">refresh</span>
<span>Làm mới</span>
</button>
<a @click.prevent="emit('destination', &quot;bar_chart Xem báo cáo&quot;)" class="min-h-[40px] px-md py-xs bg-surface-container-lowest text-primary border border-outline-variant hover:bg-surface-container-low focus:outline-none focus:ring-2 focus:ring-primary/30 rounded font-label text-label-md inline-flex items-center gap-xs shrink-0 whitespace-nowrap" href="#">
<span aria-hidden="true" class="material-symbols-outlined text-title-md shrink-0">bar_chart</span>
<span>Xem báo cáo</span>
</a>
<a @click.prevent="exportDemo" class="min-h-[40px] px-md py-xs bg-primary text-on-primary hover:bg-primary-container focus:outline-none focus:ring-2 focus:ring-primary/40 rounded font-label text-label-md inline-flex items-center gap-xs shrink-0 whitespace-nowrap" href="#">
<span aria-hidden="true" class="material-symbols-outlined text-title-md shrink-0">download</span>
<span>Xuất CSV</span>
</a>
</div>
</div>

<section aria-label="Bộ lọc cục bộ trên trang" class="crm-dashboard-filters bg-surface-container-lowest border border-outline-variant rounded-md p-md flex items-center justify-between gap-sm dash-reveal dash-delay-1">
<div class="flex items-center gap-sm flex-wrap">

<UiSelect :options="siteOptions" icon="store" id="dashboard-sap" label="Sạp" search-placeholder="Tìm sạp hoặc khu…" v-model="siteId"></UiSelect>

<DateRangeFilter v-model="dateRange" label="Khoảng ngày ca" />
<p class="crm-dashboard-scope">Phát sinh theo ngày ca · Số dư tại mốc cuối khoảng</p>
</div>
</section>

<section aria-label="Chỉ số KPI chính toàn chợ" class="flex flex-col gap-md dash-reveal dash-delay-2">
<div class="grid grid-cols-4 gap-md items-stretch">

<article class="bg-surface-container-lowest border border-outline-variant border-t-4 border-t-primary rounded-md p-lg flex flex-col justify-between gap-sm">
<div class="flex items-center justify-between gap-xs">
<span class="font-label text-label-md text-on-surface-variant">Doanh thu ròng trong khoảng</span>
<span aria-hidden="true" class="material-symbols-outlined text-title-md text-primary">trending_up</span>
</div>
<div class="flex flex-col gap-0.5">
<span class="font-mono text-[26px] leading-8 font-bold text-primary tabular-nums">54.850.000đ</span>
<span class="font-body text-body-md text-on-surface-variant tabular-nums">92 đơn hợp lệ · Bán gốc 55.000.000đ − Trả 150.000đ</span>
</div>
<a @click.prevent="emit('destination', &quot;Xem báo cáo doanh thu&quot;)" class="pt-xs border-t border-outline-variant font-label text-label-md text-primary inline-flex items-center gap-xs whitespace-nowrap" href="#">
<span>Xem báo cáo doanh thu</span>
<span aria-hidden="true" class="material-symbols-outlined text-body-md">arrow_forward</span>
</a>
</article>

<article class="bg-surface-container-lowest border border-outline-variant border-t-4 border-t-success rounded-md p-lg flex flex-col justify-between gap-sm">
<div class="flex items-center justify-between gap-xs">
<span class="font-label text-label-md text-on-surface-variant">Tổng thực thu trong khoảng</span>
<span aria-hidden="true" class="material-symbols-outlined text-title-md text-success">payments</span>
</div>
<div class="flex flex-col gap-0.5">
<span class="font-mono text-[26px] leading-8 font-bold text-success tabular-nums">52.600.000đ</span>
<span class="font-body text-body-md text-on-surface-variant tabular-nums">Thu bán 46.200.000đ + Thu nợ 6.400.000đ</span>
</div>
<a @click.prevent="emit('destination', &quot;Xem báo cáo thực thu&quot;)" class="pt-xs border-t border-outline-variant font-label text-label-md text-success inline-flex items-center gap-xs whitespace-nowrap" href="#">
<span>Xem báo cáo thực thu</span>
<span aria-hidden="true" class="material-symbols-outlined text-body-md">arrow_forward</span>
</a>
</article>

<article class="bg-surface-container-lowest border border-outline-variant border-t-4 border-t-tertiary rounded-md p-lg flex flex-col justify-between gap-sm">
<div class="flex items-center justify-between gap-xs">
<span class="font-label text-label-md text-on-surface-variant">Dư nợ phải thu tại mốc</span>
<span aria-hidden="true" class="material-symbols-outlined text-title-md text-tertiary">account_balance_wallet</span>
</div>
<div class="flex flex-col gap-0.5">
<span class="font-mono text-[26px] leading-8 font-bold text-tertiary tabular-nums">48.650.000đ</span>
<span class="font-body text-body-md text-on-surface-variant tabular-nums">18 khách sỉ đang có dư nợ · {{ closingLabel }}</span>
</div>
<a @click.prevent="emit('destination', &quot;Xem báo cáo công nợ&quot;)" class="pt-xs border-t border-outline-variant font-label text-label-md text-tertiary inline-flex items-center gap-xs whitespace-nowrap" href="#">
<span>Xem báo cáo công nợ</span>
<span aria-hidden="true" class="material-symbols-outlined text-body-md">arrow_forward</span>
</a>
</article>

<article class="bg-surface-container-lowest border border-outline-variant border-t-4 border-t-warning rounded-md p-lg flex flex-col justify-between gap-sm">
<div class="flex items-center justify-between gap-xs">
<span class="font-label text-label-md text-on-surface-variant">Lãi gộp trong khoảng</span>
<span aria-hidden="true" class="material-symbols-outlined text-title-md text-warning">price_change</span>
</div>
<div class="flex flex-col gap-0.5">
<span class="font-headline text-[24px] leading-8 font-bold text-warning">Chờ giá vốn</span>
<span class="font-body text-body-md text-on-surface-variant tabular-nums">Còn 4 lô thiếu giá vốn · Chưa đủ căn cứ tính lãi</span>
</div>
<a @click.prevent="emit('destination', &quot;Mở 4 lô thiếu giá vốn&quot;)" class="pt-xs border-t border-outline-variant font-label text-label-md text-warning inline-flex items-center gap-xs whitespace-nowrap" href="#">
<span>Mở 4 lô thiếu giá vốn</span>
<span aria-hidden="true" class="material-symbols-outlined text-body-md">arrow_forward</span>
</a>
</article>
</div>

<div class="bg-surface-container-low border border-outline-variant rounded-md px-lg py-sm grid grid-cols-5 gap-md items-center">
<div class="flex items-center justify-between gap-sm pr-md border-r border-outline-variant">
<span class="font-label text-label-sm text-on-surface-variant">Sản lượng bán</span>
<span class="font-mono text-mono-md font-semibold text-on-surface tabular-nums">2.185,500 kg</span>
</div>
<div class="flex items-center justify-between gap-sm pr-md border-r border-outline-variant">
<span class="font-label text-label-sm text-on-surface-variant">Nợ mới phát sinh</span>
<span class="font-mono text-mono-md font-semibold text-tertiary tabular-nums">8.800.000đ</span>
</div>
<div class="flex items-center justify-between gap-sm pr-md border-r border-outline-variant">
<span class="font-label text-label-sm text-on-surface-variant">Cấn nợ trả hàng</span>
<span class="font-mono text-mono-md font-semibold text-info tabular-nums">150.000đ</span>
</div>
<div class="flex items-center justify-between gap-sm pr-md border-r border-outline-variant">
<span class="font-label text-label-sm text-on-surface-variant">Chi hoàn trong khoảng</span>
<span class="font-mono text-mono-md font-semibold text-on-surface tabular-nums">20.000đ</span>
</div>
<div class="flex items-center justify-between gap-sm">
<span class="font-label text-label-sm text-on-surface-variant">Còn phải hoàn tại mốc cuối</span>
<span class="font-mono text-mono-md font-semibold text-error tabular-nums">30.000đ</span>
</div>
</div>

<div aria-label="Cảnh báo việc cần xử lý ngay" class="bg-surface-container-lowest border border-outline-variant border-l-4 border-l-warning rounded-md px-md py-sm flex items-center justify-between gap-sm">
<div class="flex items-center gap-xs flex-wrap min-w-0">
<span class="inline-flex items-center gap-xs font-label text-label-md text-on-surface whitespace-nowrap mr-xs">
<span aria-hidden="true" class="material-symbols-outlined text-title-md text-warning">priority_high</span>
<span>Cần xử lý ngay:</span>
</span>
<a @click.prevent="jumpToQueue" class="inline-flex items-center gap-xs px-sm py-1 rounded-full bg-error-container/70 text-on-error-container hover:bg-error-container font-label text-label-sm whitespace-nowrap" href="#priority-queue">
<span aria-hidden="true" class="material-symbols-outlined text-body-md">price_change</span>
<span>4 lô thiếu giá vốn (2 quá hạn)</span>
</a>
<a @click.prevent="jumpToQueue" class="inline-flex items-center gap-xs px-sm py-1 rounded-full bg-warning-container/70 text-on-warning-container hover:bg-warning-container font-label text-label-sm whitespace-nowrap" href="#priority-queue">
<span aria-hidden="true" class="material-symbols-outlined text-body-md">inventory</span>
<span>1 kiểm kê kho</span>
</a>
<a @click.prevent="jumpToQueue" class="inline-flex items-center gap-xs px-sm py-1 rounded-full bg-warning-container/70 text-on-warning-container hover:bg-warning-container font-label text-label-sm whitespace-nowrap" href="#priority-queue">
<span aria-hidden="true" class="material-symbols-outlined text-body-md">fact_check</span>
<span>1 kiểm quỹ</span>
</a>
<a @click.prevent="jumpToQueue" class="inline-flex items-center gap-xs px-sm py-1 rounded-full bg-info-container/70 text-on-info-container hover:bg-info-container font-label text-label-sm whitespace-nowrap" href="#priority-queue">
<span aria-hidden="true" class="material-symbols-outlined text-body-md">pause_circle</span>
<span>Tạm giữ 37,500 kg</span>
</a>
<a @click.prevent="jumpToQueue" class="inline-flex items-center gap-xs px-sm py-1 rounded-full bg-surface-container-low border border-outline-variant text-on-surface hover:bg-surface-container font-label text-label-sm whitespace-nowrap" href="#priority-queue">
<span aria-hidden="true" class="material-symbols-outlined text-body-md text-tertiary">currency_exchange</span>
<span>Hoàn còn 30.000đ</span>
</a>
<a @click.prevent="jumpToQueue" class="inline-flex items-center gap-xs px-sm py-1 rounded-full bg-error-container/50 text-on-error-container hover:bg-error-container/80 font-label text-label-sm whitespace-nowrap" href="#priority-queue">
<span aria-hidden="true" class="material-symbols-outlined text-body-md">swap_horiz</span>
<span>1 bàn giao chờ xử lý</span>
</a>
</div>
<a @click.prevent="jumpToQueue" class="font-label text-label-sm text-primary hover:underline inline-flex items-center gap-xs whitespace-nowrap shrink-0" href="#priority-queue">
<span>Xem hàng đợi</span>
<span aria-hidden="true" class="material-symbols-outlined text-body-md">south</span>
</a>
</div>
</section>

<section aria-label="Biểu đồ xu hướng và cơ cấu doanh thu" class="grid grid-cols-12 gap-lg items-stretch dash-reveal dash-delay-3">

<article class="col-span-8 bg-surface-container-lowest border border-outline-variant rounded-md p-lg flex flex-col justify-between gap-md">
<header class="crm-trend-heading">
<div class="flex flex-col gap-0.5">
<div class="flex items-center gap-sm">
<h2 class="font-headline text-headline-md text-on-surface">Xu hướng doanh thu · {{ chart.title }}</h2>
<span class="px-sm py-0.5 rounded-full bg-primary-container/20 text-primary font-label text-label-sm whitespace-nowrap">Triệu đồng</span>
</div>
<span class="font-body text-body-md text-on-surface-variant" aria-live="polite">{{ chart.caption }}</span>
</div>
<div class="crm-trend-tools">
<div class="crm-chart-views" role="group" aria-label="Khoảng xem biểu đồ doanh thu"><button v-for="view in chartViews" :key="view.id" type="button" :aria-pressed="activeChartView === view.id" @click="applyChartView(view.id)">{{ view.label }}</button></div>
<span class="inline-flex items-center gap-xs font-label text-label-sm text-on-surface">
<span class="w-3 h-3 rounded-full bg-primary inline-block"></span>
<span>Doanh thu ròng</span>
</span>
</div>
</header>
<Transition name="crm-chart-change" mode="out-in"><RevenueTrendChart :key="chartView" :items="chart.items" :label="`Xu hướng doanh thu · ${chart.title}. ${chart.caption}`" /></Transition>
</article>

<article class="col-span-4 bg-surface-container-lowest border border-outline-variant rounded-md p-lg flex flex-col justify-between gap-md">
<header class="flex flex-col gap-0.5">
<h2 class="font-headline text-headline-md text-on-surface">Doanh thu theo sạp trong khoảng</h2>
<span class="font-body text-body-md text-on-surface-variant">{{ rangeLabel }}</span>
</header>
<div class="flex flex-col gap-sm flex-1 justify-center">
<div class="bar-row flex flex-col gap-1">
<div class="flex items-center justify-between font-label text-label-sm">
<span class="text-on-surface">Sạp 2 · Khu A</span>
<span class="font-mono text-on-surface tabular-nums font-semibold">12.450.000đ</span>
</div>
<div class="w-full h-2.5 rounded-full bg-surface-container-low overflow-hidden">
<div class="bar-fill h-full rounded-full bg-primary" style="width: 100%"></div>
</div>
</div>
<div class="bar-row flex flex-col gap-1">
<div class="flex items-center justify-between font-label text-label-sm">
<span class="text-on-surface">Sạp 5 · Khu D</span>
<span class="font-mono text-on-surface tabular-nums font-semibold">12.200.000đ</span>
</div>
<div class="w-full h-2.5 rounded-full bg-surface-container-low overflow-hidden">
<div class="bar-fill h-full rounded-full bg-primary" style="width: 98%"></div>
</div>
</div>
<div class="bar-row flex flex-col gap-1">
<div class="flex items-center justify-between font-label text-label-sm">
<span class="text-on-surface">Sạp 4 · Khu C</span>
<span class="font-mono text-on-surface tabular-nums font-semibold">10.400.000đ</span>
</div>
<div class="w-full h-2.5 rounded-full bg-surface-container-low overflow-hidden">
<div class="bar-fill h-full rounded-full bg-secondary" style="width: 83.5%"></div>
</div>
</div>
<div class="bar-row flex flex-col gap-1">
<div class="flex items-center justify-between font-label text-label-sm">
<span class="text-on-surface">Sạp 1 · Khu A</span>
<span class="font-mono text-on-surface tabular-nums font-semibold">10.000.000đ</span>
</div>
<div class="w-full h-2.5 rounded-full bg-surface-container-low overflow-hidden">
<div class="bar-fill h-full rounded-full bg-secondary" style="width: 80.3%"></div>
</div>
</div>
<div class="bar-row flex flex-col gap-1">
<div class="flex items-center justify-between font-label text-label-sm">
<span class="text-on-surface">Sạp 3 · Khu B</span>
<span class="font-mono text-on-surface tabular-nums font-semibold">9.800.000đ</span>
</div>
<div class="w-full h-2.5 rounded-full bg-surface-container-low overflow-hidden">
<div class="bar-fill h-full rounded-full bg-info" style="width: 78.7%"></div>
</div>
</div>
<div class="bar-row flex flex-col gap-1">
<div class="flex items-center justify-between font-label text-label-sm">
<span class="text-on-surface-variant">Sạp 6 · Khu D (Nghỉ ca)</span>
<span class="font-mono text-on-surface-variant tabular-nums font-semibold">0đ</span>
</div>
<div class="w-full h-2.5 rounded-full bg-surface-container-low overflow-hidden">
<div class="bar-fill h-full rounded-full bg-outline-variant" style="width: 0%"></div>
</div>
</div>
</div>
<footer class="pt-sm border-t border-outline-variant flex items-center justify-between font-label text-label-md">
<span class="text-on-surface-variant">Tổng trong khoảng</span>
<span class="font-mono text-primary font-bold tabular-nums">54.850.000đ</span>
</footer>
</article>
</section>

<section aria-label="Cơ cấu tồn kho và tiến độ chốt ca" class="grid grid-cols-12 gap-lg items-stretch dash-reveal dash-delay-4">

<article class="col-span-5 bg-surface-container-lowest border border-outline-variant rounded-md p-lg flex flex-col justify-between gap-md">
<header class="flex items-center justify-between gap-sm">
<div class="flex flex-col gap-0.5">
<h2 class="font-headline text-headline-md text-on-surface">Cơ cấu tồn tại mốc cuối</h2>
<span class="font-body text-body-md text-on-surface-variant">{{ closingLabel }} · Tồn thực tế tại sạp</span>
</div>
<a @click.prevent="emit('destination', &quot;Chi tiết tồn&quot;)" class="font-label text-label-md text-primary inline-flex items-center gap-xs whitespace-nowrap shrink-0" href="#">
<span>Chi tiết tồn</span>
<span aria-hidden="true" class="material-symbols-outlined text-body-md">arrow_forward</span>
</a>
</header>
<div class="flex items-center gap-lg">
<div class="relative w-36 h-36 shrink-0 flex items-center justify-center">
<svg aria-label="Biểu đồ tròn cơ cấu tồn Khả dụng và Tạm giữ" class="w-36 h-36 -rotate-90" role="img" viewBox="0 0 132 132">
<circle cx="66" cy="66" fill="none" r="52" stroke="#E8F0EB" stroke-width="18"></circle>
<circle cx="66" cy="66" fill="none" r="52" stroke="#0F5132" stroke-dasharray="319.91 326.73" stroke-linecap="butt" stroke-width="18"></circle>
<circle cx="66" cy="66" fill="none" r="52" stroke="#B45309" stroke-dasharray="6.82 326.73" stroke-dashoffset="-319.91" stroke-linecap="butt" stroke-width="18"></circle>
</svg>
<div class="absolute inset-0 flex flex-col items-center justify-center text-center pointer-events-none">
<span class="font-label text-label-sm text-on-surface-variant">Tổng tồn</span>
<span class="font-mono text-mono-md font-bold text-on-surface tabular-nums">1.797,500</span>
<span class="font-label text-label-sm text-on-surface-variant">kg</span>
</div>
</div>
<div class="flex flex-col gap-sm flex-1 min-w-0">
<div class="p-sm rounded bg-surface-container-low border border-outline-variant flex items-center justify-between gap-sm">
<div class="flex items-center gap-xs min-w-0">
<span class="w-3 h-3 rounded-full bg-primary shrink-0"></span>
<div class="flex flex-col min-w-0">
<span class="font-label text-label-md text-on-surface">Khả dụng</span>
<span class="font-body text-body-md text-on-surface-variant">97,9% tổng tồn</span>
</div>
</div>
<span class="font-mono text-mono-md font-semibold text-primary tabular-nums whitespace-nowrap">1.760,000 kg</span>
</div>
<div class="p-sm rounded bg-warning-container/30 border border-outline-variant flex items-center justify-between gap-sm">
<div class="flex items-center gap-xs min-w-0">
<span class="w-3 h-3 rounded-full bg-warning shrink-0"></span>
<div class="flex flex-col min-w-0">
<span class="font-label text-label-md text-on-surface">Tạm giữ</span>
<span class="font-body text-body-md text-on-surface-variant">2 lô tại Sạp 2 &amp; Sạp 5</span>
</div>
</div>
<span class="font-mono text-mono-md font-semibold text-warning tabular-nums whitespace-nowrap">37,500 kg</span>
</div>
</div>
</div>
</article>

<article class="col-span-7 bg-surface-container-lowest border border-outline-variant rounded-md p-lg flex flex-col justify-between gap-md">
<header class="flex items-center justify-between gap-sm">
<div class="flex flex-col gap-0.5">
<h2 class="font-headline text-headline-md text-on-surface">Tiến độ chốt ca cuối khoảng</h2>
<span class="font-body text-body-md text-on-surface-variant">{{ closingLabel }} · 5 sạp phải vận hành, Sạp 6 nghỉ ca không tính vào tỷ lệ</span>
</div>
<span class="px-sm py-xs rounded-full bg-warning-container text-on-warning-container font-label text-label-md whitespace-nowrap shrink-0">Còn 3 sạp chưa chốt</span>
</header>
<div class="flex flex-col gap-sm">
<div class="flex items-baseline justify-between">
<p class="crm-period-progress"><span class="crm-period-progress__count">2 / 5</span><span>sạp đã chốt</span><span class="crm-period-progress__percentage">(40%)</span></p>
</div>

<div aria-label="2 sạp đã chốt, 1 sạp đang kiểm kê, 2 sạp đang mở" class="w-full h-5 rounded-full bg-surface-container-low overflow-hidden flex border border-outline-variant" role="img">
<div class="h-full bg-success flex items-center justify-center text-[11px] font-label text-on-success whitespace-nowrap" style="width: 40%">2 Đã chốt</div>
<div class="h-full bg-warning flex items-center justify-center text-[11px] font-label text-on-warning whitespace-nowrap" style="width: 20%">1 Kiểm kê</div>
<div class="h-full bg-secondary flex items-center justify-center text-[11px] font-label text-on-secondary whitespace-nowrap" style="width: 40%">2 Đang mở</div>
</div>

<div class="grid grid-cols-4 gap-sm pt-xs">
<div class="p-sm rounded bg-success-container/40 border border-outline-variant flex flex-col gap-0.5">
<span class="font-label text-label-sm text-success">Đã chốt (2)</span>
<span class="font-body text-body-md text-on-surface">Sạp 4, Sạp 5</span>
</div>
<div class="p-sm rounded bg-warning-container/40 border border-outline-variant flex flex-col gap-0.5">
<span class="font-label text-label-sm text-warning">Đang kiểm kê (1)</span>
<span class="font-body text-body-md text-on-surface">Sạp 3 · Chờ duyệt</span>
</div>
<div class="p-sm rounded bg-secondary-container/40 border border-outline-variant flex flex-col gap-0.5">
<span class="font-label text-label-sm text-secondary">Đang mở (2)</span>
<span class="font-body text-body-md text-on-surface">Sạp 1, Sạp 2</span>
</div>
<div class="p-sm rounded bg-surface-container-low border border-outline-variant flex flex-col gap-0.5">
<span class="font-label text-label-sm text-on-surface-variant">Nghỉ ca (1)</span>
<span class="font-body text-body-md text-on-surface-variant">Sạp 6 (Ngoài mẫu số)</span>
</div>
</div>
</div>
</article>
</section>

<section aria-label="Chi tiết 6 sạp và đầu việc cần xử lý hiện tại" class="grid grid-cols-12 gap-lg items-stretch">

<article class="col-span-7 bg-surface-container-lowest border border-outline-variant rounded-md p-lg flex flex-col justify-between gap-md">
<div class="flex flex-col gap-md">
<header class="flex items-center justify-between gap-sm">
<div class="flex flex-col gap-0.5">
<h2 class="font-headline text-headline-md text-on-surface">Hoạt động sạp trong khoảng</h2>
<span class="font-body text-body-md text-on-surface-variant">{{ rangeLabel }} · Tồn khả dụng tại mốc cuối khoảng</span>
</div>
<a @click.prevent="emit('destination', &quot;Quản lý kỳ/ca&quot;)" class="font-label text-label-md text-primary inline-flex items-center gap-xs whitespace-nowrap shrink-0" href="#">
<span>Quản lý kỳ/ca</span>
<span aria-hidden="true" class="material-symbols-outlined text-body-md">arrow_forward</span>
</a>
</header>
<div class="overflow-x-auto">
<table class="w-full text-left border-collapse">
<thead class="bg-secondary-container/45 border-b border-outline-variant text-primary">
<tr>
<th class="py-xs px-sm font-label text-label-sm whitespace-nowrap">Sạp / Phụ trách</th>
<th class="py-xs px-sm font-label text-label-sm whitespace-nowrap">Trạng thái</th>
<th class="py-xs px-sm font-label text-label-sm text-right whitespace-nowrap">DT ròng</th>
<th class="py-xs px-sm font-label text-label-sm text-right whitespace-nowrap">Thu lúc bán</th>
<th class="py-xs px-sm font-label text-label-sm text-right whitespace-nowrap">Tồn khả dụng</th>
<th class="py-xs px-sm font-label text-label-sm text-right whitespace-nowrap">Bàn giao chờ</th>
</tr>
</thead>
<tbody class="divide-y divide-outline-variant">
<tr>
<td class="py-sm px-sm whitespace-nowrap">
<div class="font-title text-title-md text-on-surface">Sạp 1 · Khu A</div>
<div class="font-body text-body-md text-on-surface-variant">Minh Tuấn</div>
</td>
<td class="py-sm px-sm whitespace-nowrap"><span class="px-sm py-0.5 rounded-full bg-secondary-container text-on-secondary-container font-label text-label-sm">Đang mở</span></td>
<td class="py-sm px-sm text-right font-mono text-mono-md text-on-surface tabular-nums whitespace-nowrap">10.000.000đ</td>
<td class="py-sm px-sm text-right font-mono text-mono-md text-success tabular-nums whitespace-nowrap">9.000.000đ</td>
<td class="py-sm px-sm text-right font-mono text-mono-sm text-on-surface tabular-nums whitespace-nowrap">382,500 kg</td>
<td class="py-sm px-sm text-right font-mono text-mono-sm text-on-surface-variant whitespace-nowrap">—</td>
</tr>
<tr>
<td class="py-sm px-sm whitespace-nowrap">
<div class="font-title text-title-md text-on-surface">Sạp 2 · Khu A</div>
<div class="font-body text-body-md text-on-surface-variant">Hoàng Nam</div>
</td>
<td class="py-sm px-sm whitespace-nowrap"><span class="px-sm py-0.5 rounded-full bg-secondary-container text-on-secondary-container font-label text-label-sm">Đang mở</span></td>
<td class="py-sm px-sm text-right font-mono text-mono-md text-on-surface tabular-nums whitespace-nowrap">12.450.000đ</td>
<td class="py-sm px-sm text-right font-mono text-mono-md text-success tabular-nums whitespace-nowrap">10.200.000đ</td>
<td class="py-sm px-sm text-right font-mono text-mono-sm text-on-surface tabular-nums whitespace-nowrap">510,000 kg</td>
<td class="py-sm px-sm text-right whitespace-nowrap">
<a @click.prevent="emit('destination', &quot;1 chờ xử lý&quot;)" class="px-xs py-0.5 rounded bg-error-container text-on-error-container font-label text-label-sm inline-flex items-center gap-xs whitespace-nowrap" href="#">1 chờ xử lý</a>
</td>
</tr>
<tr>
<td class="py-sm px-sm whitespace-nowrap">
<div class="font-title text-title-md text-on-surface">Sạp 3 · Khu B</div>
<div class="font-body text-body-md text-on-surface-variant">Thu Hà</div>
</td>
<td class="py-sm px-sm whitespace-nowrap"><span class="px-sm py-0.5 rounded-full bg-warning-container text-on-warning-container font-label text-label-sm">Đang kiểm kê</span></td>
<td class="py-sm px-sm text-right font-mono text-mono-md text-on-surface tabular-nums whitespace-nowrap">9.800.000đ</td>
<td class="py-sm px-sm text-right font-mono text-mono-md text-success tabular-nums whitespace-nowrap">8.100.000đ</td>
<td class="py-sm px-sm text-right font-mono text-mono-sm text-on-surface tabular-nums whitespace-nowrap">445,000 kg</td>
<td class="py-sm px-sm text-right font-mono text-mono-sm text-on-surface-variant whitespace-nowrap">—</td>
</tr>
<tr>
<td class="py-sm px-sm whitespace-nowrap">
<div class="font-title text-title-md text-on-surface">Sạp 4 · Khu C</div>
<div class="font-body text-body-md text-on-surface-variant">Quốc Bảo</div>
</td>
<td class="py-sm px-sm whitespace-nowrap"><span class="px-sm py-0.5 rounded-full bg-success-container text-on-success-container font-label text-label-sm">Đã chốt</span></td>
<td class="py-sm px-sm text-right font-mono text-mono-md text-on-surface tabular-nums whitespace-nowrap">10.400.000đ</td>
<td class="py-sm px-sm text-right font-mono text-mono-md text-success tabular-nums whitespace-nowrap">8.900.000đ</td>
<td class="py-sm px-sm text-right font-mono text-mono-sm text-on-surface tabular-nums whitespace-nowrap">422,500 kg</td>
<td class="py-sm px-sm text-right font-mono text-mono-sm text-on-surface-variant whitespace-nowrap">—</td>
</tr>
<tr>
<td class="py-sm px-sm whitespace-nowrap">
<div class="font-title text-title-md text-on-surface">Sạp 5 · Khu D</div>
<div class="font-body text-body-md text-on-surface-variant">Văn Hùng</div>
</td>
<td class="py-sm px-sm whitespace-nowrap"><span class="px-sm py-0.5 rounded-full bg-success-container text-on-success-container font-label text-label-sm">Đã chốt</span></td>
<td class="py-sm px-sm text-right font-mono text-mono-md text-on-surface tabular-nums whitespace-nowrap">12.200.000đ</td>
<td class="py-sm px-sm text-right font-mono text-mono-md text-success tabular-nums whitespace-nowrap">10.000.000đ</td>
<td class="py-sm px-sm text-right font-mono text-mono-sm text-on-surface tabular-nums whitespace-nowrap">0,000 kg</td>
<td class="py-sm px-sm text-right font-mono text-mono-sm text-on-surface-variant whitespace-nowrap">—</td>
</tr>
<tr class="bg-surface-container-low/50">
<td class="py-sm px-sm whitespace-nowrap">
<div class="font-title text-title-md text-on-surface-variant">Sạp 6 · Khu D</div>
<div class="font-body text-body-md text-on-surface-variant">Lan Anh</div>
</td>
<td class="py-sm px-sm whitespace-nowrap"><span class="px-sm py-0.5 rounded-full bg-surface-container text-on-surface-variant font-label text-label-sm">Nghỉ ca</span></td>
<td class="py-sm px-sm text-right font-mono text-mono-md text-on-surface-variant tabular-nums whitespace-nowrap">0đ</td>
<td class="py-sm px-sm text-right font-mono text-mono-md text-on-surface-variant tabular-nums whitespace-nowrap">0đ</td>
<td class="py-sm px-sm text-right font-mono text-mono-sm text-on-surface-variant tabular-nums whitespace-nowrap">0,000 kg</td>
<td class="py-sm px-sm text-right font-mono text-mono-sm text-on-surface-variant whitespace-nowrap">—</td>
</tr>
</tbody>
<tfoot>
<tr class="border-t-2 border-outline-variant bg-surface-container-low/60 font-semibold">
<td class="py-sm px-sm font-label text-label-md text-on-surface" colspan="2">Tổng cộng (6 sạp)</td>
<td class="py-sm px-sm text-right font-mono text-mono-md text-primary tabular-nums whitespace-nowrap">54.850.000đ</td>
<td class="py-sm px-sm text-right font-mono text-mono-md text-success tabular-nums whitespace-nowrap">46.200.000đ</td>
<td class="py-sm px-sm text-right font-mono text-mono-sm text-on-surface tabular-nums whitespace-nowrap">1.760,000 kg</td>
<td class="py-sm px-sm text-right font-mono text-mono-sm text-error tabular-nums whitespace-nowrap">1</td>
</tr>
</tfoot>
</table>
</div>
</div>
<footer class="pt-sm border-t border-outline-variant flex items-center justify-between gap-sm">
<span class="font-body text-body-md text-on-surface-variant">Hiển thị 1–6 / 6 sạp trong quyền</span>
<div class="flex items-center gap-xs">
<button class="min-h-[32px] px-sm rounded border border-outline-variant bg-surface-container-low text-on-surface-variant font-label text-label-sm cursor-not-allowed whitespace-nowrap shrink-0 inline-flex items-center gap-xs" disabled type="button">
<span aria-hidden="true" class="material-symbols-outlined text-body-md shrink-0">chevron_left</span>
<span>Trước</span>
</button>
<button class="min-h-[32px] px-sm rounded border border-outline-variant bg-surface-container-low text-on-surface-variant font-label text-label-sm cursor-not-allowed whitespace-nowrap shrink-0 inline-flex items-center gap-xs" disabled type="button">
<span>Sau</span>
<span aria-hidden="true" class="material-symbols-outlined text-body-md shrink-0">chevron_right</span>
</button>
</div>
</footer>
</article>

<article class="col-span-5 bg-surface-container-lowest border border-outline-variant rounded-md p-lg flex flex-col gap-md scroll-mt-6" id="priority-queue" tabindex="-1">
<header class="flex items-center justify-between gap-sm">
<div class="flex flex-col gap-0.5">
<h2 class="font-headline text-headline-md text-on-surface">Cần xử lý hiện tại</h2>
<span class="font-body text-body-md text-on-surface-variant">Trạng thái hiện tại · Không phụ thuộc khoảng ngày báo cáo</span>
</div>
<span class="px-sm py-0.5 rounded-full bg-error-container text-on-error-container font-label text-label-sm whitespace-nowrap shrink-0">6 nhóm việc</span>
</header>
<div class="flex flex-col gap-xs">
<a @click.prevent="emit('destination', &quot;Cao 4 lô thiếu giá vốn (2 quá hạn) Phạm vi toàn chợ · Cần nhập giá vốn&quot;)" class="p-sm rounded bg-error-container/35 border border-outline-variant hover:bg-surface-container-low flex items-center justify-between gap-sm" href="#">
<div class="flex items-center gap-sm min-w-0">
<span class="px-xs py-0.5 rounded bg-error text-on-error font-label text-label-sm shrink-0">Cao</span>
<div class="flex flex-col min-w-0">
<span class="font-title text-title-md text-on-surface truncate">4 lô thiếu giá vốn (2 quá hạn)</span>
<span class="font-body text-body-md text-on-surface-variant truncate">Phạm vi toàn chợ · Cần nhập giá vốn</span>
</div>
</div>
<span aria-hidden="true" class="material-symbols-outlined text-error shrink-0">arrow_forward</span>
</a>
<a @click.prevent="emit('destination', &quot;Duyệt 1 kiểm kê kho chờ duyệt Sạp 3 · Khu B (Lệch -1,000 kg Bắp cải)&quot;)" class="p-sm rounded bg-warning-container/35 border border-outline-variant hover:bg-surface-container-low flex items-center justify-between gap-sm" href="#">
<div class="flex items-center gap-sm min-w-0">
<span class="px-xs py-0.5 rounded bg-warning text-on-warning font-label text-label-sm shrink-0">Duyệt</span>
<div class="flex flex-col min-w-0">
<span class="font-title text-title-md text-on-surface truncate">1 kiểm kê kho chờ duyệt</span>
<span class="font-body text-body-md text-on-surface-variant truncate">Sạp 3 · Khu B (Lệch -1,000 kg Bắp cải)</span>
</div>
</div>
<span aria-hidden="true" class="material-symbols-outlined text-warning shrink-0">arrow_forward</span>
</a>
<a @click.prevent="emit('destination', &quot;Duyệt 1 kiểm quỹ chờ duyệt Sạp 3 · Khu B · Chờ ghi sổ đối soát&quot;)" class="p-sm rounded bg-warning-container/35 border border-outline-variant hover:bg-surface-container-low flex items-center justify-between gap-sm" href="#">
<div class="flex items-center gap-sm min-w-0">
<span class="px-xs py-0.5 rounded bg-warning text-on-warning font-label text-label-sm shrink-0">Duyệt</span>
<div class="flex flex-col min-w-0">
<span class="font-title text-title-md text-on-surface truncate">1 kiểm quỹ chờ duyệt</span>
<span class="font-body text-body-md text-on-surface-variant truncate">Sạp 3 · Khu B · Chờ ghi sổ đối soát</span>
</div>
</div>
<span aria-hidden="true" class="material-symbols-outlined text-warning shrink-0">arrow_forward</span>
</a>
<a @click.prevent="emit('destination', &quot;Kho 2 lô tạm giữ (37,500 kg) Sạp 2 &amp; Sạp 5 · Kiểm tra chất lượng/điều chỉnh&quot;)" class="p-sm rounded bg-surface-container-low border border-outline-variant hover:bg-surface-container flex items-center justify-between gap-sm" href="#">
<div class="flex items-center gap-sm min-w-0">
<span class="px-xs py-0.5 rounded bg-info-container text-on-info-container font-label text-label-sm shrink-0">Kho</span>
<div class="flex flex-col min-w-0">
<span class="font-title text-title-md text-on-surface truncate">2 lô tạm giữ (37,500 kg)</span>
<span class="font-body text-body-md text-on-surface-variant truncate">Sạp 2 &amp; Sạp 5 · Kiểm tra chất lượng/điều chỉnh</span>
</div>
</div>
<span aria-hidden="true" class="material-symbols-outlined text-on-surface-variant shrink-0">arrow_forward</span>
</a>
<a @click.prevent="emit('destination', &quot;Hoàn 1 hồ sơ hoàn còn 30.000đ Sạp 1 · Nghĩa vụ từ trước khoảng xem 50.000đ, đã chi 20.000đ&quot;)" class="p-sm rounded bg-surface-container-low border border-outline-variant hover:bg-surface-container flex items-center justify-between gap-sm" href="#">
<div class="flex items-center gap-sm min-w-0">
<span class="px-xs py-0.5 rounded bg-tertiary text-on-tertiary font-label text-label-sm shrink-0">Hoàn</span>
<div class="flex flex-col min-w-0">
<span class="font-title text-title-md text-on-surface truncate">1 hồ sơ hoàn còn 30.000đ</span>
<span class="font-body text-body-md text-on-surface-variant truncate">Sạp 1 · Nghĩa vụ từ trước khoảng xem 50.000đ, đã chi 20.000đ</span>
</div>
</div>
<span aria-hidden="true" class="material-symbols-outlined text-on-surface-variant shrink-0">arrow_forward</span>
</a>
<a @click.prevent="emit('destination', &quot;Treo 1 bàn giao chờ xử lý (500.000đ) Sạp 2 · BG-0512-03 Hoàng Nam → Thanh Tùng&quot;)" class="p-sm rounded bg-surface-container-low border border-outline-variant hover:bg-surface-container flex items-center justify-between gap-sm" href="#">
<div class="flex items-center gap-sm min-w-0">
<span class="px-xs py-0.5 rounded bg-error-container text-on-error-container font-label text-label-sm shrink-0">Treo</span>
<div class="flex flex-col min-w-0">
<span class="font-title text-title-md text-on-surface truncate">1 bàn giao chờ xử lý (500.000đ)</span>
<span class="font-body text-body-md text-on-surface-variant truncate">Sạp 2 · BG-0512-03 Hoàng Nam → Thanh Tùng</span>
</div>
</div>
<span aria-hidden="true" class="material-symbols-outlined text-on-surface-variant shrink-0">arrow_forward</span>
</a>
</div>
</article>
</section>

<section aria-label="Cấu phần thực thu, biến động dư nợ và tóm tắt phiên quỹ" class="flex flex-col gap-lg">
<div class="grid grid-cols-12 gap-lg items-stretch">

<article class="col-span-6 bg-surface-container-lowest border border-outline-variant rounded-md p-lg flex flex-col justify-between gap-md">
<header class="flex items-center justify-between gap-sm">
<div class="flex flex-col gap-0.5">
<h2 class="font-headline text-headline-md text-on-surface">Cấu phần thực thu trong khoảng</h2>
<span class="font-body text-body-md text-on-surface-variant">Phiếu thu hiệu lực cùng phạm vi · Không trộn với chi hoàn</span>
</div>
<span class="font-mono text-title-lg font-bold text-success tabular-nums">52.600.000đ</span>
</header>
<div class="flex flex-col gap-sm">
<div aria-label="Thu bán 46.200.000đ và Thu nợ 6.400.000đ" class="w-full h-6 rounded-full bg-surface-container-low overflow-hidden flex border border-outline-variant" role="img">
<div class="h-full bg-success flex items-center justify-center text-[11px] font-label text-on-success whitespace-nowrap" style="width: 87.8%">Thu bán 46.200.000đ (87,8%)</div>
<div class="h-full bg-secondary flex items-center justify-center text-[11px] font-label text-on-secondary whitespace-nowrap" style="width: 12.2%">12,2%</div>
</div>
<div class="grid grid-cols-2 gap-sm">
<div class="p-sm rounded bg-surface-container-low border border-outline-variant flex items-center justify-between">
<span class="font-label text-label-sm text-on-surface-variant">Thu lúc bán hàng</span>
<span class="font-mono text-mono-md font-semibold text-success tabular-nums">46.200.000đ</span>
</div>
<div class="p-sm rounded bg-surface-container-low border border-outline-variant flex items-center justify-between">
<span class="font-label text-label-sm text-on-surface-variant">Thu nợ khách sỉ</span>
<span class="font-mono text-mono-md font-semibold text-secondary tabular-nums">6.400.000đ</span>
</div>
</div>
</div>
<div class="p-sm rounded bg-info-container/40 border border-outline-variant flex items-center justify-between gap-sm">
<span class="font-body text-body-md text-on-surface">Chi hoàn trong khoảng: <strong class="font-mono">20.000đ</strong> (từ hồ sơ 50.000đ trước khoảng xem, còn 30.000đ)</span>
<span class="font-label text-label-sm text-info whitespace-nowrap shrink-0">Tổng thu ≠ Số dư quỹ</span>
</div>
</article>

<article class="col-span-6 bg-surface-container-lowest border border-outline-variant rounded-md p-lg flex flex-col justify-between gap-md">
<header class="flex items-center justify-between gap-sm">
<div class="flex flex-col gap-0.5">
<h2 class="font-headline text-headline-md text-on-surface">Biến động dư nợ</h2>
<span class="font-body text-body-md text-on-surface-variant">{{ rangeLabel }} · Đối soát từ đầu khoảng đến mốc cuối</span>
</div>
<span class="font-mono text-title-lg font-bold text-tertiary tabular-nums">48.650.000đ</span>
</header>
<div class="grid grid-cols-5 gap-xs items-stretch text-center">
<div class="p-sm rounded bg-surface-container-low border border-outline-variant flex flex-col justify-center gap-0.5">
<span class="font-label text-label-sm text-on-surface-variant">Dư nợ đầu khoảng</span>
<span class="font-mono text-mono-md font-semibold text-on-surface tabular-nums">46.400.000</span>
</div>
<div class="p-sm rounded bg-tertiary-container/15 border border-outline-variant flex flex-col justify-center gap-0.5">
<span class="font-label text-label-sm text-tertiary">+ Nợ mới</span>
<span class="font-mono text-mono-md font-semibold text-tertiary tabular-nums">8.800.000</span>
</div>
<div class="p-sm rounded bg-success-container/40 border border-outline-variant flex flex-col justify-center gap-0.5">
<span class="font-label text-label-sm text-success">− Thu nợ</span>
<span class="font-mono text-mono-md font-semibold text-success tabular-nums">6.400.000</span>
</div>
<div class="p-sm rounded bg-info-container/40 border border-outline-variant flex flex-col justify-center gap-0.5">
<span class="font-label text-label-sm text-info">− Cấn trả</span>
<span class="font-mono text-mono-md font-semibold text-info tabular-nums">150.000</span>
</div>
<div class="p-sm rounded bg-primary-container/15 border border-primary flex flex-col justify-center gap-0.5">
<span class="font-label text-label-sm text-primary">= Tại mốc</span>
<span class="font-mono text-mono-md font-bold text-primary tabular-nums">48.650.000</span>
</div>
</div>
<div class="p-sm rounded bg-surface-container-low border border-outline-variant font-body text-body-md text-on-surface-variant">
        Bán gốc <strong class="font-mono text-on-surface">55.000.000đ</strong> − Trả hàng cấn nợ <strong class="font-mono text-on-surface">150.000đ</strong> = Doanh thu ròng <strong class="font-mono text-primary">54.850.000đ</strong> · Nợ phát sinh tại bán gốc <strong class="font-mono text-tertiary">8.800.000đ</strong>.
      </div>
</article>
</div>

<article class="bg-surface-container-lowest border border-outline-variant rounded-md p-lg flex flex-col gap-md">
<header class="flex items-center justify-between gap-sm">
<div class="flex flex-col gap-0.5">
<h2 class="font-headline text-headline-md text-on-surface">Phiên quỹ tiền mặt tại mốc cuối</h2>
<span class="font-body text-body-md text-on-surface-variant">{{ closingLabel }} · Không cộng dồn số dư nhiều ca; chưa có phiếu kiểm ghi sổ hiển thị —</span>
</div>
<div class="flex items-center gap-md shrink-0">
<a @click.prevent="emit('destination', &quot;Báo cáo quỹ tiền mặt&quot;)" class="font-label text-label-md text-primary inline-flex items-center gap-xs whitespace-nowrap" href="#">
<span>Báo cáo quỹ tiền mặt</span>
<span aria-hidden="true" class="material-symbols-outlined text-body-md">arrow_forward</span>
</a>
<a @click.prevent="emit('destination', &quot;Báo cáo bàn giao&quot;)" class="font-label text-label-md text-secondary inline-flex items-center gap-xs whitespace-nowrap" href="#">
<span>Báo cáo bàn giao</span>
<span aria-hidden="true" class="material-symbols-outlined text-body-md">arrow_forward</span>
</a>
</div>
</header>
<div class="overflow-x-auto">
<table class="w-full text-left border-collapse">
<thead class="bg-secondary-container/45 border-b border-outline-variant text-primary">
<tr>
<th class="py-xs px-sm font-label text-label-sm whitespace-nowrap">Sạp / Ngày ca</th>
<th class="py-xs px-sm font-label text-label-sm whitespace-nowrap">Người phụ trách ca</th>
<th class="py-xs px-sm font-label text-label-sm whitespace-nowrap">Trạng thái quỹ</th>
<th class="py-xs px-sm font-label text-label-sm text-right whitespace-nowrap">Dự kiến</th>
<th class="py-xs px-sm font-label text-label-sm text-right whitespace-nowrap">Thực đếm</th>
<th class="py-xs px-sm font-label text-label-sm text-right whitespace-nowrap">Chênh lệch</th>
<th class="py-xs px-sm font-label text-label-sm text-right whitespace-nowrap">Dành chi hoàn</th>
<th class="py-xs px-sm font-label text-label-sm text-right whitespace-nowrap">Khả dụng</th>
</tr>
</thead>
<tbody class="divide-y divide-outline-variant">
<tr>
<td class="py-sm px-sm font-title text-title-md text-on-surface whitespace-nowrap">Sạp 1 · {{ format(dateRange[1], 'dd/MM') }}</td>
<td class="py-sm px-sm font-body text-body-md text-on-surface whitespace-nowrap">Minh Tuấn</td>
<td class="py-sm px-sm whitespace-nowrap"><span class="px-sm py-0.5 rounded-full bg-secondary-container text-on-secondary-container font-label text-label-sm">Đang mở ca</span></td>
<td class="py-sm px-sm text-right font-mono text-mono-md text-on-surface tabular-nums whitespace-nowrap">8.250.000đ</td>
<td class="py-sm px-sm text-right font-mono text-mono-md text-on-surface-variant whitespace-nowrap">—</td>
<td class="py-sm px-sm text-right font-mono text-mono-md text-on-surface-variant whitespace-nowrap">—</td>
<td class="py-sm px-sm text-right font-mono text-mono-md text-warning tabular-nums whitespace-nowrap">20.000đ</td>
<td class="py-sm px-sm text-right font-mono text-mono-md font-semibold text-primary tabular-nums whitespace-nowrap">8.230.000đ</td>
</tr>
<tr>
<td class="py-sm px-sm font-title text-title-md text-on-surface whitespace-nowrap">Sạp 3 · {{ format(dateRange[1], 'dd/MM') }}</td>
<td class="py-sm px-sm font-body text-body-md text-on-surface whitespace-nowrap">Thu Hà</td>
<td class="py-sm px-sm whitespace-nowrap"><span class="px-sm py-0.5 rounded-full bg-warning-container text-on-warning-container font-label text-label-sm">Đang kiểm kê (Chưa ghi sổ)</span></td>
<td class="py-sm px-sm text-right font-mono text-mono-md text-on-surface tabular-nums whitespace-nowrap">6.000.000đ</td>
<td class="py-sm px-sm text-right font-mono text-mono-md text-on-surface-variant whitespace-nowrap">—</td>
<td class="py-sm px-sm text-right font-mono text-mono-md text-on-surface-variant whitespace-nowrap">—</td>
<td class="py-sm px-sm text-right font-mono text-mono-md text-on-surface-variant whitespace-nowrap">—</td>
<td class="py-sm px-sm text-right font-mono text-mono-md text-on-surface-variant whitespace-nowrap">—</td>
</tr>
<tr>
<td class="py-sm px-sm font-title text-title-md text-on-surface whitespace-nowrap">Sạp 4 · {{ format(dateRange[1], 'dd/MM') }}</td>
<td class="py-sm px-sm font-body text-body-md text-on-surface whitespace-nowrap">Quốc Bảo</td>
<td class="py-sm px-sm whitespace-nowrap"><span class="px-sm py-0.5 rounded-full bg-success-container text-on-success-container font-label text-label-sm">Đã chốt · Đã ghi sổ</span></td>
<td class="py-sm px-sm text-right font-mono text-mono-md text-on-surface tabular-nums whitespace-nowrap">4.200.000đ</td>
<td class="py-sm px-sm text-right font-mono text-mono-md text-success tabular-nums whitespace-nowrap">4.200.000đ</td>
<td class="py-sm px-sm text-right font-mono text-mono-md text-on-surface tabular-nums whitespace-nowrap">0đ</td>
<td class="py-sm px-sm text-right font-mono text-mono-md text-on-surface-variant whitespace-nowrap">—</td>
<td class="py-sm px-sm text-right font-mono text-mono-md text-on-surface-variant whitespace-nowrap">—</td>
</tr>
</tbody>
</table>
</div>
</article>
</section>

<section aria-label="Sản lượng mặt hàng và nguồn nhập hao hụt" class="grid grid-cols-12 gap-lg items-stretch">
<article class="col-span-8 bg-surface-container-lowest border border-outline-variant rounded-md p-lg flex flex-col gap-md">
<header class="flex items-center justify-between gap-sm">
<div class="flex flex-col gap-0.5">
<h2 class="font-headline text-headline-md text-on-surface">Sản lượng bán &amp; Tồn kho theo mặt hàng</h2>
<span class="font-body text-body-md text-on-surface-variant">Bán trong khoảng: 2.185,500 kg · Tồn tại mốc cuối: 1.797,500 kg</span>
</div>
<a @click.prevent="emit('destination', &quot;Báo cáo bán hàng&quot;)" class="font-label text-label-md text-primary inline-flex items-center gap-xs whitespace-nowrap shrink-0" href="#">
<span>Báo cáo bán hàng</span>
<span aria-hidden="true" class="material-symbols-outlined text-body-md">arrow_forward</span>
</a>
</header>
<div class="grid grid-cols-2 gap-sm flex-1">
<div class="p-sm rounded bg-surface-container-low border border-outline-variant flex items-center gap-sm">
<img :src="product1" alt="Su su loại 1" class="w-10 h-10 rounded-sm object-cover shrink-0" height="40" width="40"/>
<div class="flex-1 min-w-0 flex flex-col justify-center gap-1">
<div class="flex items-center justify-between gap-xs">
<span class="font-title text-title-md text-on-surface truncate">Su su loại 1</span>
<span class="font-mono text-mono-sm font-semibold text-primary tabular-nums whitespace-nowrap">650,000 kg</span>
</div>
<div class="w-full h-1.5 rounded-full bg-surface-container overflow-hidden"><div class="h-full bg-primary rounded-full" style="width: 100%"></div></div>
<span class="font-body text-body-md text-on-surface-variant tabular-nums">Tồn tại mốc cuối: 480,000 kg</span>
</div>
</div>
<div class="p-sm rounded bg-surface-container-low border border-outline-variant flex items-center gap-sm">
<img :src="product2" alt="Cà rốt Đà Lạt" class="w-10 h-10 rounded-sm object-cover shrink-0" height="40" width="40"/>
<div class="flex-1 min-w-0 flex flex-col justify-center gap-1">
<div class="flex items-center justify-between gap-xs">
<span class="font-title text-title-md text-on-surface truncate">Cà rốt Đà Lạt</span>
<span class="font-mono text-mono-sm font-semibold text-secondary tabular-nums whitespace-nowrap">485,500 kg</span>
</div>
<div class="w-full h-1.5 rounded-full bg-surface-container overflow-hidden"><div class="h-full bg-secondary rounded-full" style="width: 74.7%"></div></div>
<span class="font-body text-body-md text-on-surface-variant tabular-nums">Tồn tại mốc cuối: 390,000 kg</span>
</div>
</div>
<div class="p-sm rounded bg-surface-container-low border border-outline-variant flex items-center gap-sm">
<img :src="product3" alt="Bắp cải trắng" class="w-10 h-10 rounded-sm object-cover shrink-0" height="40" width="40"/>
<div class="flex-1 min-w-0 flex flex-col justify-center gap-1">
<div class="flex items-center justify-between gap-xs">
<span class="font-title text-title-md text-on-surface truncate">Bắp cải trắng</span>
<span class="font-mono text-mono-sm font-semibold text-info tabular-nums whitespace-nowrap">360,000 kg</span>
</div>
<div class="w-full h-1.5 rounded-full bg-surface-container overflow-hidden"><div class="h-full bg-info rounded-full" style="width: 55.4%"></div></div>
<span class="font-body text-body-md text-on-surface-variant tabular-nums">Tồn tại mốc cuối: 310,000 kg</span>
</div>
</div>
<div class="p-sm rounded bg-surface-container-low border border-outline-variant flex items-center gap-sm">
<img :src="product4" alt="Khoai tây vàng" class="w-10 h-10 rounded-sm object-cover shrink-0" height="40" width="40"/>
<div class="flex-1 min-w-0 flex flex-col justify-center gap-1">
<div class="flex items-center justify-between gap-xs">
<span class="font-title text-title-md text-on-surface truncate">Khoai tây vàng</span>
<span class="font-mono text-mono-sm font-semibold text-tertiary tabular-nums whitespace-nowrap">290,000 kg</span>
</div>
<div class="w-full h-1.5 rounded-full bg-surface-container overflow-hidden"><div class="h-full bg-tertiary rounded-full" style="width: 44.6%"></div></div>
<span class="font-body text-body-md text-on-surface-variant tabular-nums">Tồn tại mốc cuối: 265,000 kg</span>
</div>
</div>
<div class="p-sm rounded bg-surface-container-low border border-outline-variant flex items-center gap-sm">
<div class="w-10 h-10 rounded-sm bg-success-container text-on-success-container flex items-center justify-center shrink-0">
<span aria-hidden="true" class="material-symbols-outlined text-title-md">eco</span>
</div>
<div class="flex-1 min-w-0 flex flex-col justify-center gap-1">
<div class="flex items-center justify-between gap-xs">
<span class="font-title text-title-md text-on-surface truncate">Cải thảo Đà Lạt</span>
<span class="font-mono text-mono-sm font-semibold text-success tabular-nums whitespace-nowrap">220,000 kg</span>
</div>
<div class="w-full h-1.5 rounded-full bg-surface-container overflow-hidden"><div class="h-full bg-success rounded-full" style="width: 33.8%"></div></div>
<span class="font-body text-body-md text-on-surface-variant tabular-nums">Tồn tại mốc cuối: 192,500 kg</span>
</div>
</div>
<div class="p-sm rounded bg-surface-container-low border border-outline-variant flex items-center gap-sm">
<div class="w-10 h-10 rounded-sm bg-secondary-container text-on-secondary-container flex items-center justify-center shrink-0">
<span aria-hidden="true" class="material-symbols-outlined text-title-md">nutrition</span>
</div>
<div class="flex-1 min-w-0 flex flex-col justify-center gap-1">
<div class="flex items-center justify-between gap-xs">
<span class="font-title text-title-md text-on-surface truncate">Hành tây tím</span>
<span class="font-mono text-mono-sm font-semibold text-secondary tabular-nums whitespace-nowrap">180,000 kg</span>
</div>
<div class="w-full h-1.5 rounded-full bg-surface-container overflow-hidden"><div class="h-full bg-secondary rounded-full" style="width: 27.7%"></div></div>
<span class="font-body text-body-md text-on-surface-variant tabular-nums">Tồn tại mốc cuối: 160,000 kg</span>
</div>
</div>
</div>
</article>
<article class="col-span-4 bg-surface-container-lowest border border-outline-variant rounded-md p-lg flex flex-col gap-md">
<header class="flex flex-col gap-0.5">
<h2 class="font-headline text-headline-md text-on-surface">Nhập NCC &amp; Hao hụt trong khoảng</h2>
<span class="font-body text-body-md text-on-surface-variant">Theo dõi chứng từ nhập hàng và hao hụt phát sinh trong khoảng đã chọn</span>
</header>
<div class="flex flex-col gap-sm flex-1">
<a @click.prevent="emit('destination', &quot;Nhập từ nhà cung cấp — Chưa có dữ liệu trong khoảng · Mở báo cáo nhập hàng&quot;)" class="p-md rounded bg-surface-container-low border border-outline-variant hover:bg-surface-container flex items-center justify-between gap-sm" href="#">
<div class="flex flex-col gap-0.5">
<span class="font-label text-label-sm text-on-surface-variant">Nhập từ nhà cung cấp</span>
<span class="font-mono text-title-lg font-bold text-on-surface-variant tabular-nums">—</span>
<span class="font-body text-body-md text-on-surface-variant">Chưa có dữ liệu trong khoảng · Mở báo cáo nhập hàng</span>
</div>
<span aria-hidden="true" class="material-symbols-outlined text-primary shrink-0">arrow_forward</span>
</a>
<a @click.prevent="emit('destination', &quot;Hao hụt đã ghi sổ — Chưa có dữ liệu trong khoảng · Mở báo cáo hao hụt&quot;)" class="p-md rounded bg-surface-container-low border border-outline-variant hover:bg-surface-container flex items-center justify-between gap-sm" href="#">
<div class="flex flex-col gap-0.5">
<span class="font-label text-label-sm text-on-surface-variant">Hao hụt đã ghi sổ</span>
<span class="font-mono text-title-lg font-bold text-on-surface-variant tabular-nums">—</span>
<span class="font-body text-body-md text-on-surface-variant">Chưa có dữ liệu trong khoảng · Mở báo cáo hao hụt</span>
</div>
<span aria-hidden="true" class="material-symbols-outlined text-warning shrink-0">arrow_forward</span>
</a>
</div>
</article>
</section>
</main>
</template>
