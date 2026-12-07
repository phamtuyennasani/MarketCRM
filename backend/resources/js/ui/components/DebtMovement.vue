<script setup lang="ts">
import { computed } from 'vue';
import { format, parseISO } from 'date-fns';
import { debtMovement, debtMovementBySite, type DebtDay } from '../debt-movement';

const props = defineProps<{ businessDate: string; siteId: string; days: readonly DebtDay[]; isRange: boolean }>();
const movement = computed(() => debtMovement(props.days, props.businessDate, props.siteId));
const siteMovements = computed(() => debtMovementBySite(props.days, props.businessDate, props.siteId));
const view = defineModel<'summary' | 'sites'>('view', { default: 'summary' });
const dateLabel = computed(() => format(parseISO(props.businessDate), 'dd/MM/yyyy'));
const money = new Intl.NumberFormat('vi-VN');
const cells = [
    { key: 'opening', label: 'Dư nợ đầu ca', background: 'bg-surface-container-low', color: 'text-on-surface' },
    { key: 'newDebt', label: '+ Nợ mới', background: 'bg-tertiary-container/15', color: 'text-tertiary' },
    { key: 'collected', label: '− Thu nợ', background: 'bg-success-container/40', color: 'text-success' },
    { key: 'offset', label: '− Cấn trả', background: 'bg-info-container/40', color: 'text-info' },
    { key: 'closing', label: '= Dư nợ cuối ca', background: 'bg-primary-container/15', color: 'text-primary' },
] as const;
</script>

<template>
    <article class="bg-surface-container-lowest border border-outline-variant rounded-md p-lg flex flex-col justify-between gap-md" aria-labelledby="debt-movement-title">
        <header class="crm-debt-header">
            <div class="flex flex-col gap-0.5">
                <h2 id="debt-movement-title" class="font-headline text-headline-md text-on-surface">Biến động dư nợ ngày {{ dateLabel }}</h2>
                <span class="font-body text-body-md text-on-surface-variant">{{ isRange ? 'Ngày cuối khoảng đang xem' : 'Ngày đang xem' }} · Đối soát từ đầu ca đến cuối ca</span>
            </div>
            <div class="crm-debt-tools">
                <span v-if="movement" class="font-mono text-title-lg font-bold text-tertiary tabular-nums">{{ money.format(movement.closing) }}đ</span>
                <div class="crm-chart-views" role="group" aria-label="Cách xem biến động dư nợ"><button type="button" :aria-pressed="view === 'summary'" @click="view = 'summary'">Tổng hợp</button><button type="button" :aria-pressed="view === 'sites'" @click="view = 'sites'">Theo sạp</button></div>
            </div>
        </header>
        <template v-if="movement">
            <div v-if="view === 'summary'" class="grid grid-cols-5 gap-xs items-stretch text-center" aria-live="polite">
                <div v-for="cell in cells" :key="cell.key" class="p-sm rounded border flex flex-col justify-center gap-0.5" :class="[cell.background, cell.key === 'closing' ? 'border-primary' : 'border-outline-variant']"><span class="font-label text-label-sm" :class="cell.color">{{ cell.label }}</span><span class="font-mono text-mono-md font-semibold tabular-nums" :class="cell.color">{{ money.format(movement[cell.key]) }}</span></div>
            </div>
            <div v-else class="crm-debt-table-scroll">
                <table class="crm-debt-table">
                    <caption class="crm-debt-table__caption">{{ siteMovements.length }} sạp trong phạm vi đã chọn · Ngày {{ dateLabel }} · Đơn vị: đồng</caption>
                    <thead><tr><th scope="col">Sạp</th><th v-for="cell in cells" :key="cell.key" scope="col">{{ cell.label }}</th></tr></thead>
                    <tbody><tr v-for="site in siteMovements" :key="site.id"><th scope="row">{{ site.label }}</th><td v-for="cell in cells" :key="cell.key" :class="[cell.color, { 'crm-debt-table__closing': cell.key === 'closing' }]">{{ money.format(site[cell.key]) }}</td></tr></tbody>
                    <tfoot><tr><th scope="row">Tổng cộng</th><td v-for="cell in cells" :key="cell.key" :class="cell.color">{{ money.format(movement[cell.key]) }}</td></tr></tfoot>
                </table>
            </div>
            <div class="p-sm rounded bg-surface-container-low border border-outline-variant font-body text-body-md text-on-surface-variant">Bán gốc <strong class="font-mono text-on-surface">{{ money.format(movement.grossSales) }}đ</strong> − Trả hàng <strong class="font-mono text-on-surface">{{ money.format(movement.returns) }}đ</strong> = Doanh thu ròng <strong class="font-mono text-primary">{{ money.format(movement.netSales) }}đ</strong> · Nợ phát sinh tại bán gốc <strong class="font-mono text-tertiary">{{ money.format(movement.newDebt) }}đ</strong>.</div>
        </template>
        <p v-else class="font-body text-body-md text-on-surface-variant" role="status">Chưa có dữ liệu biến động dư nợ cho ngày {{ dateLabel }} trong phạm vi sạp đã chọn.</p>
    </article>
</template>
