<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import UiSelect from '../components/UiSelect.vue';
import { purchaseRecords, purchaseReceipts, prepareReceiptReview, receiptReview, readyPurchaseSites } from '../purchase-review';
import { canReceivePurchase, duplicateDelivery, parseReceiptQuantity, quantityLabel, deliveryReference, ReceiptInputError, type ReceiptInput, type ReceiptCondition } from '../purchase-flow';
import { purchasePriceToDraft, purchasePriceToInput, purchasePriceHelp } from '../purchase-price-input';
import { notify } from '../state';
import { duplicatePurchaseReceiptLink } from '../purchase-receipt-context';

const route = useRoute(), router = useRouter();
const code = computed(() => String(route.query.code ?? ''));
const plan = computed(() => purchaseRecords.value.find(row => row.code === code.value));
const picker = ref('');
const options = computed(() => purchaseRecords.value.filter(canReceivePurchase).map(row => ({ id: row.code, label: row.code + ' · ' + row.siteLabel })));
const inputs = ref<ReceiptInput[]>([]), reference = ref(''), notes = ref(''), excessReason = ref(''), error = ref(''), errorField = ref('');
const conditions = [{ id: 'SELLABLE', label: 'SELLABLE · Bán được' }, { id: 'HOLD', label: 'HOLD · Tạm giữ' }];
const ready = computed(() => !!plan.value && readyPurchaseSites.includes(plan.value.siteId));
const allowed = computed(() => !!plan.value && canReceivePurchase(plan.value) && ready.value);
const duplicate = computed(() => duplicateDelivery(purchaseRecords.value, purchaseReceipts.value, reference.value));
const remaining = (id: string) => { const line = plan.value?.lines.find(line => line.id === id); return line ? Math.max(0, line.planned - (line.received ?? 0)) : 0; };
const excess = computed(() => inputs.value.reduce((sum, input) => { try { return sum + (input.selected ? Math.max(0, parseReceiptQuantity(input.quantity) - remaining(input.id)) : 0); } catch { return sum; } }, 0));
watch(() => plan.value?.code, () => {
    const saved = receiptReview.value?.planCode === code.value && receiptReview.value.snapshot === JSON.stringify(plan.value) ? receiptReview.value : null;
    inputs.value = (plan.value?.lines ?? []).map(line => {
        const old = saved?.lines.find(input => input.id === line.id);
        return { id: line.id, selected: saved ? !!old : remaining(line.id) > 0, quantity: old ? String(old.quantity / 1000).replace('.', ',') : String(remaining(line.id) / 1000).replace('.', ','), condition: old?.condition ?? 'SELLABLE', cost: purchasePriceToInput(old?.costPrice) };
    });
    reference.value = saved?.deliveryRef ?? ''; notes.value = saved?.notes ?? ''; excessReason.value = saved?.excessReason ?? ''; error.value = ''; errorField.value = ''; picker.value = code.value;
}, { immediate: true });
async function choosePlan(value: string) { picker.value = value; await router.replace({ name: 'ST-049', query: { code: value } }); }
async function review() {
    if (!allowed.value || duplicate.value || !plan.value) return;
    try {
        prepareReceiptReview(code.value, { deliveryRef: reference.value, notes: notes.value, excessReason: excessReason.value, lines: inputs.value.map(input => {
            if (!input.selected) return input;
            try { return { ...input, cost: purchasePriceToDraft(input.cost) }; }
            catch (value) { throw new ReceiptInputError(value instanceof Error ? value.message : 'Giá không hợp lệ.', `receive-cost-${input.id}`); }
        }) });
        await router.push({ name: 'ST-050', query: { code: code.value } });
    } catch (value) {
        error.value = value instanceof Error ? value.message : 'Không thể xem lại lần nhận.';
        const index = Number(error.value.match(/^Dòng (\d+):/)?.[1]) - 1;
        const selected = inputs.value.filter(input => input.selected);
        errorField.value = value instanceof ReceiptInputError ? value.field : /mã lần giao/i.test(error.value) ? 'receive-reference' : /giải trình/i.test(error.value) ? 'receive-excess' : selected[index] ? `receive-quantity-${selected[index]!.id}` : 'receive-selection';
        notify(error.value, 'error'); await nextTick(); document.getElementById(errorField.value)?.focus();
    }
}
</script>

<template>
    <main id="crm-main" tabindex="-1" class="flex-1 p-xl flex flex-col gap-lg ui-main purchase-workflow">
        <div class="pw-heading dash-reveal"><div><div v-if="plan" class="pw-heading-badges"><span class="pw-badge pw-badge--warning">Kế hoạch: {{ plan.code }} · {{ plan.status === 'short' ? 'Nhận một phần' : 'Chờ nhận' }}</span><span class="pw-badge" :class="ready ? 'pw-badge--success' : 'pw-badge--danger'">{{ plan.siteLabel }} · {{ ready ? 'Sẵn sàng · Không kiểm kê' : 'Đang khóa nhận hàng' }}</span></div><h1>Nhận hàng theo kế hoạch{{ plan ? ' · ' + plan.code : '' }}</h1><p>Mỗi lần giao có mã riêng và bước xem lại trước khi xác nhận. Phần còn thiếu tiếp tục chờ lần giao sau; nhận thừa cần giải trình.</p></div><RouterLink class="pw-button" :to="plan ? { name: 'ST-010', params: { code: plan.code } } : { name: 'ST-002' }"><span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>{{ plan ? 'Về Chi tiết phiếu nhập' : 'Danh sách phiếu nhập' }}</RouterLink></div>
        <section v-if="!plan" class="pw-card"><h2>{{ code ? 'Không tìm thấy phiếu nhập' : 'Chọn kế hoạch cần nhận' }}</h2><p v-if="code" class="pw-muted">Phiếu không có trong dữ liệu của phiên đang xem.</p><div class="pw-field pw-plan-picker"><label for="receive-plan">Kế hoạch chờ nhận</label><UiSelect id="receive-plan" :model-value="picker" :options="options" label="Kế hoạch cần nhận" search-placeholder="Tìm mã phiếu hoặc sạp…" @update:model-value="choosePlan" /></div></section>
        <template v-else>
            <div v-if="!allowed" class="pw-alert pw-alert--warning" role="status"><p>{{ !ready ? 'Sạp đang kiểm kê hoặc chưa sẵn sàng. Chưa thể xác nhận lần nhận này.' : 'Phiếu không còn phần chờ nhận, đã đóng thiếu hoặc là phiếu nhập trực tiếp.' }}</p></div>
            <section class="pw-card dash-reveal dash-delay-1">
                <div class="pw-meta pw-meta--four">
                    <div class="pw-field"><span>Nhà cung cấp</span><strong>{{ new Set(plan.lines.map(line => line.supplierId)).size }} NCC theo từng sản phẩm</strong></div><div class="pw-field"><span>Sạp nhận</span><strong>{{ plan.siteLabel }}</strong></div>
                    <div class="pw-field"><label for="receive-reference">Mã lần giao (chống nhận trùng) *</label><input id="receive-reference" v-model="reference" class="pw-input" type="text" maxlength="80" placeholder="Nhập mã lần giao mới" :aria-invalid="!!duplicate || errorField === 'receive-reference' || undefined" :aria-describedby="duplicate ? 'receive-duplicate' : error ? 'receive-error' : undefined" :disabled="!allowed" /></div><div class="pw-field"><span>Mã phiếu / Lô mới</span><p class="pw-muted">Cấp khi xác nhận lần nhận</p></div>
                </div>
                <div v-if="duplicate" id="receive-duplicate" class="pw-alert pw-alert--danger" role="status"><div><span class="material-symbols-outlined" aria-hidden="true">block</span><p>Mã lần giao <strong>{{ reference.toUpperCase() }}</strong> đã được ghi nhận. Không thể xác nhận trùng.</p></div><RouterLink class="pw-button" :to="duplicatePurchaseReceiptLink(duplicate, reference, purchaseReceipts)">Mở phiếu đã nhận<span class="material-symbols-outlined" aria-hidden="true">arrow_forward</span></RouterLink></div>
                <p v-else-if="deliveryReference(plan)" class="pw-muted">Lần giao tham chiếu: {{ deliveryReference(plan) }}. Mỗi chuyến đã nhận cần một mã riêng.</p>
            </section>
            <section class="pw-card dash-reveal dash-delay-2">
                <form novalidate @submit.prevent="review">
                    <header class="pw-products-heading"><h2 id="receive-selection" tabindex="-1">Chọn dòng hàng thực nhận</h2><p>Giá vốn bỏ trống = “Chờ giá” (khác 0đ).</p></header>
                    <p v-if="error" id="receive-error" class="ui-sr-only">{{ error }}</p>
                    <div class="pw-table-scroll pw-receive-scroll" role="region" aria-label="Dòng hàng thực nhận, có thể cuộn ngang" tabindex="0">
                        <table class="pw-table pw-receive-table"><thead><tr><th scope="col">Nhận</th><th scope="col">Sản phẩm &amp; NCC</th><th scope="col" class="pw-numeric">Dự kiến</th><th scope="col" class="pw-numeric">Đã nhận</th><th scope="col" class="pw-numeric">Còn chờ</th><th scope="col" class="pw-numeric">Kg thực nhận (&gt;0) *</th><th scope="col">Tình trạng</th><th scope="col" class="pw-numeric">Giá vốn (tùy chọn)</th></tr></thead>
                            <tbody><tr v-for="(line, index) in plan.lines" :key="line.id" :class="{ 'is-selected': inputs[index]?.selected }">
                                <td><input v-model="inputs[index]!.selected" class="pw-checkbox" type="checkbox" :aria-label="`Nhận ${line.productName}`" :disabled="!allowed" /></td><th scope="row"><strong>{{ line.productName }}</strong><small>{{ line.supplierName }}</small></th>
                                <td class="pw-numeric">{{ quantityLabel(line.planned) }} kg</td><td class="pw-numeric">{{ quantityLabel(line.received ?? 0) }} kg</td><td class="pw-numeric pw-green">{{ quantityLabel(remaining(line.id)) }} kg</td>
                                <td class="pw-numeric"><input :id="`receive-quantity-${line.id}`" v-model="inputs[index]!.quantity" class="pw-input pw-input--numeric" type="text" inputmode="decimal" maxlength="13" :aria-label="`Kg thực nhận ${line.productName}`" :aria-invalid="errorField === `receive-quantity-${line.id}` || undefined" :aria-describedby="error ? 'receive-error' : undefined" :disabled="!allowed || !inputs[index]?.selected" /></td>
                                <td><UiSelect :floating="true" :id="`receive-condition-${line.id}`" :model-value="inputs[index]!.condition" :options="conditions" :label="`Tình trạng ${line.productName}`" :invalid="errorField === `receive-condition-${line.id}`" :described-by="error ? 'receive-error' : undefined" :disabled="!allowed || !inputs[index]?.selected" @update:model-value="inputs[index]!.condition = $event as ReceiptCondition" /></td>
                                <td class="pw-numeric"><input :id="`receive-cost-${line.id}`" v-model="inputs[index]!.cost" :aria-invalid="errorField === `receive-cost-${line.id}` || undefined" :aria-describedby="error ? 'receive-error' : undefined" class="pw-input pw-input--numeric" type="text" inputmode="decimal" maxlength="23" :title="purchasePriceHelp" :aria-label="`Giá vốn ${line.productName}`" placeholder="Chờ giá" :disabled="!allowed || !inputs[index]?.selected" /></td>
                            </tr></tbody>
                        </table>
                    </div>
                    <p class="pw-demo-note">{{ purchasePriceHelp }}</p>
                    <div v-if="excess > 0" class="pw-field pw-excess"><label for="receive-excess">Giải trình chênh lệch nhận thừa {{ quantityLabel(excess) }} kg *</label><input id="receive-excess" v-model="excessReason" class="pw-input" type="text" maxlength="1000" :aria-invalid="errorField === 'receive-excess' || undefined" :aria-describedby="error ? 'receive-error' : undefined" placeholder="Lý do và thỏa thuận với nhà cung cấp…" /></div>
                    <div class="pw-field"><label for="receive-notes">Ghi chú lần nhận</label><input id="receive-notes" v-model="notes" class="pw-input" type="text" maxlength="1000" :disabled="!allowed" /></div>
                    <footer class="pw-form-footer"><p>{{ inputs.filter(input => input.selected).length }} dòng được chọn</p><div><RouterLink class="pw-button" :to="{ name: 'ST-010', params: { code: plan.code } }">Hủy</RouterLink><button type="submit" class="pw-button pw-button--primary" :disabled="!allowed || !!duplicate">Xem lại trước khi ghi sổ<span class="material-symbols-outlined" aria-hidden="true">arrow_forward</span></button></div></footer>
                </form>
            </section>
        </template>
        <p class="pw-demo-note">Phiên giao diện minh họa · Chưa ghi dữ liệu vào hệ thống.</p>
    </main>
</template>
