<script setup lang="ts">
import { computed } from 'vue';
import { format, parseISO } from 'date-fns';
import { shiftProgress, type ShiftDay } from '../shift-progress';

const props = defineProps<{ businessDate: string; siteId: string; days: readonly ShiftDay[]; isRange: boolean }>();
const progress = computed(() => shiftProgress(props.days, props.businessDate, props.siteId));
const dateLabel = computed(() => format(parseISO(props.businessDate), 'dd/MM/yyyy'));
const names = (sites: readonly { label: string }[]) => sites.map(site => site.label).join(', ') || '—';
const segments = [
    { id: 'closed', label: 'Đã chốt', color: 'bg-success text-on-success' },
    { id: 'counting', label: 'Kiểm kê', color: 'bg-warning text-on-warning' },
    { id: 'open', label: 'Đang mở', color: 'bg-secondary text-on-secondary' },
] as const;
</script>

<template>
    <article class="bg-surface-container-lowest border border-outline-variant rounded-md p-lg flex flex-col justify-between gap-md" aria-labelledby="shift-progress-title">
        <header class="flex items-center justify-between gap-sm">
            <div class="flex flex-col gap-0.5">
                <h2 id="shift-progress-title" class="font-headline text-headline-md text-on-surface">Tiến độ chốt ca ngày {{ dateLabel }}</h2>
                <span class="font-body text-body-md text-on-surface-variant">{{ isRange ? 'Ngày cuối khoảng đang xem' : 'Ngày đang xem' }}<template v-if="progress.available"> · {{ progress.active }} sạp phải vận hành<template v-if="progress.groups.off.length"> · {{ names(progress.groups.off) }} nghỉ ca, không tính vào tỷ lệ</template></template></span>
            </div>
            <span v-if="progress.available && progress.active" class="px-sm py-xs rounded-full font-label text-label-md whitespace-nowrap shrink-0" :class="progress.remaining ? 'bg-warning-container text-on-warning-container' : 'bg-success-container text-success'">{{ progress.remaining ? `Còn ${progress.remaining} sạp chưa chốt` : 'Đã chốt đủ các sạp' }}</span>
        </header>
        <p v-if="!progress.available" class="font-body text-body-md text-on-surface-variant" role="status">Chưa có dữ liệu chốt ca cho ngày {{ dateLabel }} trong phạm vi sạp đã chọn.</p>
        <div v-else class="flex flex-col gap-sm" aria-live="polite">
            <p v-if="progress.active" class="crm-period-progress"><span class="crm-period-progress__count">{{ progress.groups.closed.length }} / {{ progress.active }}</span><span>sạp đã chốt</span><span class="crm-period-progress__percentage">({{ progress.percent }}%)</span></p>
            <p v-else class="font-body text-body-md text-on-surface-variant">Các sạp đã chọn nghỉ ca ngày này, không tính tỷ lệ chốt.</p>
            <div v-if="progress.active" :aria-label="`${progress.groups.closed.length} sạp đã chốt, ${progress.groups.counting.length} sạp đang kiểm kê, ${progress.groups.open.length} sạp đang mở`" class="w-full h-5 rounded-full bg-surface-container-low overflow-hidden flex border border-outline-variant" role="img">
                <template v-for="segment in segments" :key="segment.id"><div v-if="progress.groups[segment.id].length" class="h-full flex items-center justify-center text-[11px] font-label whitespace-nowrap" :class="segment.color" :style="{ width: `${progress.widths[segment.id]}%` }">{{ progress.groups[segment.id].length }} {{ segment.label }}</div></template>
            </div>
            <div class="grid grid-cols-4 gap-sm pt-xs">
                <div class="p-sm rounded bg-success-container/40 border border-outline-variant flex flex-col gap-0.5"><span class="font-label text-label-sm text-success">Đã chốt ({{ progress.groups.closed.length }})</span><span class="font-body text-body-md text-on-surface">{{ names(progress.groups.closed) }}</span></div>
                <div class="p-sm rounded bg-warning-container/40 border border-outline-variant flex flex-col gap-0.5"><span class="font-label text-label-sm text-warning">Đang kiểm kê ({{ progress.groups.counting.length }})</span><span class="font-body text-body-md text-on-surface">{{ names(progress.groups.counting) }}</span></div>
                <div class="p-sm rounded bg-secondary-container/40 border border-outline-variant flex flex-col gap-0.5"><span class="font-label text-label-sm text-secondary">Đang mở ({{ progress.groups.open.length }})</span><span class="font-body text-body-md text-on-surface">{{ names(progress.groups.open) }}</span></div>
                <div class="p-sm rounded bg-surface-container-low border border-outline-variant flex flex-col gap-0.5"><span class="font-label text-label-sm text-on-surface-variant">Nghỉ ca ({{ progress.groups.off.length }})</span><span class="font-body text-body-md text-on-surface-variant">{{ names(progress.groups.off) }}<template v-if="progress.groups.off.length"> (Ngoài mẫu số)</template></span></div>
            </div>
        </div>
    </article>
</template>
