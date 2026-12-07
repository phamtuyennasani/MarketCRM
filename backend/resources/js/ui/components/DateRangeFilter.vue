<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import { VueDatePicker, type ModelValue } from '@vuepic/vue-datepicker';
import { vi } from 'date-fns/locale';

const props = defineProps<{ modelValue: [Date, Date]; disabled?: boolean; label?: string }>();
const emit = defineEmits<{ 'update:modelValue': [value: [Date, Date]] }>();
const trigger = ref<HTMLButtonElement>(), opened = ref(false);
const format = (date: Date) => new Intl.DateTimeFormat('vi-VN', { day: '2-digit', month: '2-digit', year: 'numeric' }).format(date);
const label = computed(() => `${props.label ?? "Khoảng ngày"}: Từ ngày ${format(props.modelValue[0])} đến ngày ${format(props.modelValue[1])}`);
function update(value: ModelValue) {
    if (!Array.isArray(value) || value.length !== 2 || !(value[0] instanceof Date) || !(value[1] instanceof Date)) return;
    if (Number.isNaN(value[0].getTime()) || Number.isNaN(value[1].getTime()) || value[0] > value[1]) return;
    emit('update:modelValue', [value[0], value[1]]);
}
function closed() { opened.value = false; nextTick(() => trigger.value?.focus({ preventScroll: true })); }
</script>

<template>
    <div class="crm-date-range">
        <VueDatePicker
            :model-value="modelValue" :disabled="disabled" :locale="vi"
            :range="{ partialRange: false }" :time-config="{ enableTimePicker: false }"
            :multi-calendars="2" :teleport="true" :arrow-navigation="true" :week-start="1"
            :floating="{ placement: 'bottom-start', strategy: 'fixed', offset: 8 }"
            :formats="{ input: 'dd/MM/yyyy', preview: 'dd/MM/yyyy', month: 'LLLL' }"
            :input-attrs="{ clearable: false }" :ui="{ menu: 'crm-date-menu' }"
            :config="{ escClose: true, monthChangeOnScroll: false, closeOnScroll: true }"
            :action-row="{ selectBtnLabel: 'Áp dụng', cancelBtnLabel: 'Hủy', showPreview: true }"
            :aria-labels="{ menu: 'Chọn khoảng ngày', input: 'Từ ngày đến ngày', nextMonth: 'Tháng sau', prevMonth: 'Tháng trước', nextYear: 'Năm sau', prevYear: 'Năm trước', openMonthsOverlay: 'Chọn tháng', openYearsOverlay: 'Chọn năm', calendarIcon: 'Mở lịch', clearInput: 'Xóa khoảng ngày' }"
            @update:model-value="update" @open="opened = true" @closed="closed"
        >
            <template #trigger>
                <button ref="trigger" type="button" class="crm-date-range__trigger" :disabled="disabled" :aria-label="label" :aria-expanded="opened" aria-haspopup="dialog">
                    <span class="material-symbols-outlined" aria-hidden="true">date_range</span>
                    <span class="crm-date-range__field"><span>Từ ngày</span><strong>{{ format(modelValue[0]) }}</strong></span>
                    <span class="material-symbols-outlined crm-date-range__separator" aria-hidden="true">arrow_forward</span>
                    <span class="crm-date-range__field"><span>Đến ngày</span><strong>{{ format(modelValue[1]) }}</strong></span>
                    <span class="material-symbols-outlined crm-date-range__chevron" aria-hidden="true">expand_more</span>
                </button>
            </template>
        </VueDatePicker>
    </div>
</template>
