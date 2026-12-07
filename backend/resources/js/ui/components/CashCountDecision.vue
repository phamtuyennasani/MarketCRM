<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import UiDialog from './UiDialog.vue';
import { cashCountRecords, decideCountReview } from '../cash-review';
import { cashCountDifference, cashCountTotal, cashMoney, cashSignedMoney, cashSnapshot, CashFieldError, type CashCountAction } from '../cash-reconciliation';
import { notify } from '../state';
const props = defineProps<{ open: boolean; code: string; action: CashCountAction; initialNote?: string }>();
const emit = defineEmits<{ close: [] }>();
const note = ref(''), snapshot = ref(''), error = ref(''), field = ref('');
const row = computed(() => cashCountRecords.value.find(item => item.code === props.code));
const title = computed(() => ({ approve: 'Duyệt kiểm quỹ', return: 'Trả phiếu để đếm lại', cancel: 'Hủy phiếu kiểm quỹ' })[props.action]);
const stale = computed(() => !!row.value && cashSnapshot(row.value) !== snapshot.value);
watch(() => [props.open, props.code, props.action], () => { if (props.open) { snapshot.value = row.value ? cashSnapshot(row.value) : ''; note.value = props.initialNote ?? ''; error.value = ''; field.value = ''; } }, { immediate: true });
async function confirm() {
    try { decideCountReview(props.code, snapshot.value, props.action, note.value); emit('close'); notify('Đã lưu quyết định kiểm quỹ trong phiên minh họa.'); }
    catch (value) { error.value = value instanceof Error ? value.message : 'Không thể quyết định phiếu.'; field.value = value instanceof CashFieldError ? value.field : 'note'; notify(error.value, 'error'); await nextTick(); document.getElementById(field.value === 'note' ? 'cash-decision-note' : 'cash-decision-close')?.focus(); }
}
</script>
<template>
    <UiDialog :open="open" :title="title" id="cash-count-decision" @close="emit('close')"><form v-if="row" class="cf-dialog-form" novalidate @submit.prevent="confirm"><p><strong>{{ row.code }} · Sạp {{ row.siteId }}</strong><br />Sổ quỹ {{ cashMoney(row.book) }} · Thực đếm {{ cashMoney(cashCountTotal(row)) }}<br />Chênh lệch <strong>{{ cashSignedMoney(cashCountDifference(row)) }}</strong></p><p v-if="stale" class="cf-red" role="status">Dữ liệu đã thay đổi. Đóng hộp thoại và kiểm tra lại chứng từ.</p><p v-if="error" id="cash-decision-error" class="ui-sr-only">{{ error }}</p><div class="cf-field"><label for="cash-decision-note">Ghi chú quyết định{{ action !== 'approve' ? ' *' : ' (tùy chọn)' }}</label><textarea id="cash-decision-note" v-model="note" class="cf-input" rows="3" maxlength="1000" :aria-invalid="field === 'note' || undefined" :aria-describedby="error ? 'cash-decision-error' : undefined" /></div><footer class="cf-actions"><button id="cash-decision-close" type="button" class="pw-button" @click="emit('close')">Đóng</button><button type="submit" class="pw-button" :class="action === 'cancel' ? 'cf-button--danger' : 'pw-button--primary'" :disabled="stale || row.status !== 'pending'">Xác nhận {{ action === 'approve' ? 'duyệt' : action === 'return' ? 'trả đếm lại' : 'hủy phiếu' }}</button></footer></form><p v-else>Không tìm thấy phiếu kiểm quỹ.</p></UiDialog>
</template>
