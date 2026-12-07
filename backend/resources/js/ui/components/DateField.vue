<script setup lang="ts">
import { nextTick, ref } from 'vue';
import { VueDatePicker, type ModelValue } from '@vuepic/vue-datepicker';
import { vi } from 'date-fns/locale';

defineProps<{ id: string; label: string; modelValue: Date | null; invalid?: boolean; describedBy?: string }>();
const emit = defineEmits<{ 'update:modelValue': [value: Date] }>();
const trigger = ref<HTMLButtonElement>(), opened = ref(false);
const format = (date: Date) => new Intl.DateTimeFormat('vi-VN', { day: '2-digit', month: '2-digit', year: 'numeric' }).format(date);
function update(value: ModelValue) {
    if (value instanceof Date && !Number.isNaN(value.getTime())) emit('update:modelValue', value);
}
function closed() { opened.value = false; nextTick(() => trigger.value?.focus({ preventScroll: true })); }
</script>

<template>
    <VueDatePicker :model-value="modelValue" :locale="vi" :time-config="{ enableTimePicker: false }" :auto-apply="true" :teleport="true" :arrow-navigation="true" :week-start="1" :formats="{ input: 'dd/MM/yyyy', month: 'LLLL' }" :input-attrs="{ clearable: false }" :ui="{ menu: 'crm-date-menu' }" :floating="{ placement: 'bottom-start', strategy: 'fixed', offset: 8 }" :config="{ escClose: true, monthChangeOnScroll: false, closeOnScroll: true }" :aria-labels="{ menu: label, input: label, nextMonth: 'Tháng sau', prevMonth: 'Tháng trước', nextYear: 'Năm sau', prevYear: 'Năm trước', openMonthsOverlay: 'Chọn tháng', openYearsOverlay: 'Chọn năm', calendarIcon: 'Mở lịch' }" @update:model-value="update" @open="opened = true" @closed="closed">
        <template #trigger><button :id="id" ref="trigger" type="button" class="purchase-date-trigger" :aria-label="`${label}: ${modelValue ? format(modelValue) : 'Chưa chọn'}`" :aria-invalid="invalid || undefined" :aria-describedby="describedBy" :aria-expanded="opened" aria-haspopup="dialog"><span :class="{ 'is-placeholder': !modelValue }">{{ modelValue ? format(modelValue) : 'Chọn ' + label.toLowerCase() }}</span><span class="material-symbols-outlined" aria-hidden="true">calendar_today</span></button></template>
    </VueDatePicker>
</template>
