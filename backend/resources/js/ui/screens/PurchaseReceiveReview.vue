<script setup lang="ts">
import { computed, ref } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import { receiptReview, purchaseReceipts, purchaseRecords, confirmReceiptReview } from '../purchase-review';
import { quantityLabel, priceLabel, type ReceiptEvent } from '../purchase-flow';
import { purchaseTotals } from '../purchase-plans';
import { notify } from '../state';
const route = useRoute();
const code = computed(() => String(route.query.code ?? ''));
const current = computed(() => receiptReview.value?.planCode === code.value ? receiptReview.value : null);
const result = ref<ReceiptEvent | null>(null);
const existing = computed(() => current.value ? purchaseReceipts.value.find(event => event.id === current.value!.id) : undefined);
const posted = computed(() => result.value ?? existing.value);
const plan = computed(() => purchaseRecords.value.find(row => row.code === code.value));
const busy = ref(false), error = ref('');
function confirm() {
    if (!current.value || posted.value || busy.value) return;
    busy.value = true;
    try { result.value = confirmReceiptReview(current.value); error.value = ''; notify('Đã xác nhận lần nhận trong phiên minh họa.'); }
    catch (value) { error.value = value instanceof Error ? value.message : 'Không thể xác nhận lần nhận.'; notify(error.value, 'error'); }
    finally { busy.value = false; }
}
</script>
<template>
    <main id="crm-main" tabindex="-1" class="flex-1 p-xl flex flex-col gap-lg ui-main purchase-workflow">
        <div class="pw-heading dash-reveal"><div><h1>Xem lại &amp; Kết quả ghi sổ Nhận hàng theo kế hoạch</h1><p>Mỗi lần giao sinh phiếu thực nhận và lô riêng. Phần còn thiếu tiếp tục chờ lần giao sau hoặc dùng quyết định Đóng thiếu riêng.</p></div><RouterLink class="pw-button" :to="{ name: 'ST-049', query: code ? { code } : {} }"><span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>Quay lại form nhận</RouterLink></div>
        <section v-if="!current" class="pw-card" role="status"><h2>Chưa có lần nhận để xem lại</h2><p>Chọn phiếu và hoàn tất form nhận trước. Bản xem lại không được lưu khi tải lại trang.</p><RouterLink class="pw-button" :to="{ name: 'ST-049', query: code ? { code } : {} }">Mở form nhận hàng</RouterLink></section>
        <div v-else class="pw-result-grid dash-reveal dash-delay-1">
            <section class="pw-card"><header class="pw-card-heading"><h2>1. Xác nhận trước khi ghi sổ</h2><span class="pw-badge" :class="posted ? 'pw-badge--success' : 'pw-badge--warning'">{{ posted ? 'Đã xác nhận' : 'Chưa ghi sổ' }}</span></header>
                <div class="pw-summary"><p><strong>Kế hoạch:</strong> {{ current.planCode }} · <strong>Mã lần giao:</strong> {{ current.deliveryRef }}</p><article v-for="line in current.lines" :key="line.id"><strong>{{ line.productName }} · {{ quantityLabel(line.quantity) }} kg</strong><p>{{ line.supplierName }} · {{ line.condition === 'HOLD' ? 'HOLD · Tạm giữ' : 'SELLABLE · Bán được' }} · {{ priceLabel(line.costPrice) }}<template v-if="line.costPrice !== null">/kg</template></p></article><p v-if="current.excess > 0"><strong>Nhận thừa {{ quantityLabel(current.excess) }} kg:</strong> {{ current.excessReason }}</p><p v-if="current.notes">Ghi chú: {{ current.notes }}</p></div>
                <p v-if="error" class="pw-red">Phiếu đã thay đổi hoặc không còn nhận được. Quay lại form để kiểm tra lại.</p>
                <footer class="pw-form-footer"><RouterLink class="pw-button" :to="{ name: 'ST-049', query: { code } }">Quay lại</RouterLink><button type="button" class="pw-button pw-button--primary" :disabled="busy || !!posted || !!error" @click="confirm"><span class="material-symbols-outlined" aria-hidden="true">check_circle</span>{{ posted ? 'Đã xác nhận lần nhận' : 'Xác nhận Ghi sổ' }}</button></footer>
            </section>
            <section class="pw-card pw-result-card" :class="{ 'is-posted': posted }" role="status"><header class="pw-card-heading"><h2>2. Kết quả sau ghi sổ</h2><span class="pw-badge" :class="posted ? 'pw-badge--success' : ''">{{ posted ? 'Đã xác nhận · Mô phỏng' : 'Chờ xác nhận' }}</span></header>
                <template v-if="posted"><div class="pw-summary pw-summary--success"><p><strong>Phiếu thực nhận:</strong> {{ posted.code }}</p><p><strong>Mã lần giao:</strong> {{ posted.deliveryRef }}</p><article v-for="line in posted.lines" :key="line.id"><strong>{{ line.lotCode }}</strong><p>{{ line.productName }} · {{ quantityLabel(line.quantity) }} kg · {{ line.condition }} · {{ priceLabel(line.costPrice) }}</p></article><p><strong>Trạng thái kế hoạch:</strong> {{ plan && purchaseTotals(plan).missing > 0 ? 'Nhận một phần' : 'Đã nhận đủ' }}<template v-if="plan && purchaseTotals(plan).missing > 0"> · Còn chờ {{ quantityLabel(purchaseTotals(plan).missing) }} kg</template></p></div><div class="pw-alert"><p>{{ plan && purchaseTotals(plan).missing > 0 ? 'Không giao thêm phần còn thiếu? Dùng quyết định Đóng thiếu riêng, không tính là hao hụt.' : 'Đã nhận đủ số lượng dự kiến của phiếu.' }}</p><RouterLink class="pw-text-link" :to="{ name: 'ST-010', params: { code }, query: plan && purchaseTotals(plan).missing > 0 ? { action: 'close-short' } : {} }">{{ plan && purchaseTotals(plan).missing > 0 ? 'Đóng thiếu →' : 'Xem chi tiết →' }}</RouterLink></div></template>
                <div v-else class="pw-result-empty"><span class="material-symbols-outlined" aria-hidden="true">fact_check</span><p>Kết quả và mã phiếu/lô xuất hiện sau khi xác nhận.</p></div>
            </section>
        </div>
        <p class="pw-demo-note">Các mã DEMO chỉ phục vụ xem giao diện · Chưa ghi dữ liệu vào hệ thống.</p>
    </main>
</template>
