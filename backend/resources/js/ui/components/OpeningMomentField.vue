<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import { VueDatePicker, type ModelValue } from '@vuepic/vue-datepicker';
import { vi } from 'date-fns/locale';
import { openingAsDate, openingDate, openingLocal, openingMoment } from '../opening-stock';
const props = defineProps<{ id: string; label: string; modelValue: string; invalid?: boolean; disabled?: boolean; optional?: boolean }>();
const emit = defineEmits<{ 'update:modelValue': [value: string] }>();
const trigger = ref<HTMLButtonElement>(), opened = ref(false);
const date = computed(() => { try { openingMoment(props.modelValue); return openingAsDate(props.modelValue); } catch { return null; } });
const formatted = computed(() => date.value ? openingDate(props.modelValue) : props.modelValue ? 'Ngày giờ không hợp lệ' : '');
function update(value: ModelValue) { if (value instanceof Date && !Number.isNaN(value.getTime())) emit('update:modelValue', openingLocal(value)); }
function closed() { opened.value = false; nextTick(() => trigger.value?.focus({ preventScroll: true })); }
</script>
<template><div class="os-moment"><VueDatePicker :model-value="date" :disabled="disabled" :locale="vi" :time-config="{ enableTimePicker: true }" :auto-apply="true" :teleport="true" :arrow-navigation="true" :week-start="1" :formats="{ input: 'dd/MM/yyyy HH:mm', month: 'LLLL' }" :input-attrs="{ clearable: false }" :ui="{ menu: 'crm-date-menu' }" :floating="{ placement: 'bottom-start', strategy: 'fixed', offset: 8 }" :config="{ escClose: true, monthChangeOnScroll: false, closeOnScroll: true }" :aria-labels="{ menu: label, input: label, nextMonth: 'Tháng sau', prevMonth: 'Tháng trước' }" @update:model-value="update" @open="opened = true" @closed="closed"><template #trigger><button :id="id" ref="trigger" type="button" class="purchase-date-trigger" :disabled="disabled" :aria-label="`${label}: ${formatted || 'Chưa chọn'}`" :aria-invalid="invalid || !!modelValue && !date || undefined" :aria-expanded="opened" aria-haspopup="dialog"><span>{{ formatted || 'Chọn ngày và giờ' }}</span><span class="material-symbols-outlined" aria-hidden="true">calendar_today</span></button></template></VueDatePicker><button v-if="optional && modelValue && !disabled" type="button" class="os-date-clear" :aria-label="`Xóa ${label.toLowerCase()}`" @click="emit('update:modelValue', '')">×</button></div></template>
