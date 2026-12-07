<script setup lang="ts">
import { computed } from 'vue';
import { format, parseISO } from 'date-fns';
import { cashComposition, type CashDay } from '../cash-composition';

const props = defineProps<{ from: string; to: string; siteId: string; days: readonly CashDay[] }>();
const view = defineModel<'summary' | 'sites'>('view', { default: 'summary' });
const cash = computed(() => cashComposition(props.days, props.from, props.to, props.siteId));
const money = new Intl.NumberFormat('vi-VN');
const percent = new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 1 });
const range = computed(() => props.from === props.to ? `Ca ngày ${format(parseISO(props.from), 'dd/MM/yyyy')}` : `Ca ngày ${format(parseISO(props.from), 'dd/MM/yyyy')} – ${format(parseISO(props.to), 'dd/MM/yyyy')}`);
const columns = [{ key: 'sales', label: 'Thu lúc bán', color: 'text-success' }, { key: 'debt', label: 'Thu nợ', color: 'text-secondary' }, { key: 'received', label: 'Tổng thực thu', color: 'text-primary' }, { key: 'refunds', label: 'Chi hoàn', color: 'text-warning' }] as const;
</script>

<template>
    <article class="bg-surface-container-lowest border border-outline-variant rounded-md p-lg flex flex-col gap-md" aria-labelledby="cash-composition-title">
        <header class="crm-debt-header">
            <div class="flex flex-col gap-0.5"><h2 id="cash-composition-title" class="font-headline text-headline-md text-on-surface">Cấu phần thực thu trong khoảng</h2><span class="font-body text-body-md text-on-surface-variant">{{ range }} · Phiếu thu hiệu lực · Không trộn với chi hoàn</span></div>
            <div class="crm-debt-tools"><span v-if="cash" class="font-mono text-title-lg font-bold text-success tabular-nums">{{ money.format(cash.total.received) }}đ</span><div class="crm-chart-views" role="group" aria-label="Cách xem cấu phần thực thu"><button type="button" :aria-pressed="view === 'summary'" @click="view = 'summary'">Tổng hợp</button><button type="button" :aria-pressed="view === 'sites'" @click="view = 'sites'">Theo sạp</button></div></div>
        </header>
        <template v-if="cash">
            <div v-if="view === 'summary'" class="flex flex-col gap-sm">
                <div v-if="cash.total.received" :aria-label="`Thu bán ${money.format(cash.total.sales)}đ và Thu nợ ${money.format(cash.total.debt)}đ`" class="w-full h-6 rounded-full bg-surface-container-low overflow-hidden flex border border-outline-variant" role="img">
                    <div v-if="cash.total.sales" class="crm-cash-segment h-full bg-success flex items-center justify-center text-[11px] font-label text-on-success whitespace-nowrap" :style="{ width: `${cash.salesPercent}%` }"><span v-if="cash.salesPercent >= 15">Thu bán {{ percent.format(cash.salesPercent) }}%</span></div>
                    <div v-if="cash.total.debt" class="crm-cash-segment h-full bg-secondary flex items-center justify-center text-[11px] font-label text-on-secondary whitespace-nowrap" :style="{ width: `${cash.debtPercent}%` }"><span v-if="cash.debtPercent >= 8">{{ percent.format(cash.debtPercent) }}%</span></div>
                </div>
                <p v-else class="font-body text-body-md text-on-surface-variant">Không phát sinh thực thu trong khoảng đã chọn.</p>
                <div class="grid grid-cols-2 gap-sm"><div class="p-sm rounded bg-surface-container-low border border-outline-variant flex items-center justify-between gap-sm"><span class="font-label text-label-sm text-on-surface-variant">Thu lúc bán hàng</span><span class="font-mono text-mono-md font-semibold text-success tabular-nums">{{ money.format(cash.total.sales) }}đ</span></div><div class="p-sm rounded bg-surface-container-low border border-outline-variant flex items-center justify-between gap-sm"><span class="font-label text-label-sm text-on-surface-variant">Thu nợ khách sỉ</span><span class="font-mono text-mono-md font-semibold text-secondary tabular-nums">{{ money.format(cash.total.debt) }}đ</span></div></div>
            </div>
            <div v-else class="crm-debt-table-scroll"><table class="crm-debt-table"><caption class="crm-debt-table__caption">{{ cash.rows.length }} sạp trong phạm vi đã chọn · {{ range }} · Đơn vị: đồng</caption><thead><tr><th scope="col">Sạp</th><th v-for="column in columns" :key="column.key" scope="col">{{ column.label }}</th></tr></thead><tbody><tr v-for="site in cash.rows" :key="site.id"><th scope="row">{{ site.label }}</th><td v-for="column in columns" :key="column.key" :class="[column.color, { 'crm-debt-table__closing': column.key === 'received' }]">{{ money.format(site[column.key]) }}</td></tr></tbody><tfoot><tr><th scope="row">Tổng cộng</th><td v-for="column in columns" :key="column.key" :class="column.color">{{ money.format(cash.total[column.key]) }}</td></tr></tfoot></table></div>
            <div class="p-sm rounded bg-info-container/40 border border-outline-variant flex items-center justify-between gap-sm"><span class="font-body text-body-md text-on-surface">Chi hoàn trong khoảng: <strong class="font-mono">{{ money.format(cash.total.refunds) }}đ</strong></span><span class="font-label text-label-sm text-info whitespace-nowrap shrink-0">Tổng thu ≠ Số dư quỹ</span></div>
        </template>
        <p v-else class="font-body text-body-md text-on-surface-variant" role="status">Chưa có dữ liệu thực thu đầy đủ cho khoảng ngày và sạp đã chọn.</p>
    </article>
</template>
