<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import { receiptReview, purchaseReceipts, purchaseRecords, confirmReceiptReview } from '../purchase-review';
import { quantityLabel, priceLabel } from '../purchase-flow';
import { historicalPurchaseReceipt } from '../purchase-receipt-context';
import { purchaseSites } from '../fixtures/purchase-plans';
import { notify } from '../state';
const route = useRoute();
const code = computed(() => typeof route.query.code === 'string' ? route.query.code : '');
const historical = computed(() => route.query.receipt !== undefined);
const historicalResult = computed(() => historicalPurchaseReceipt(route.query.code, route.query.receipt, purchaseReceipts.value, purchaseRecords.value));
const current = computed(() => !historical.value && receiptReview.value?.planCode === code.value ? receiptReview.value : null);
const posted = computed(() => historical.value ? historicalResult.value : current.value ? purchaseReceipts.value.find(event => event.id === current.value!.id && event.planCode === code.value) : undefined);
const summary = computed(() => historical.value ? historicalResult.value : current.value);
const remainingAfter = computed(() => posted.value?.outcome?.remaining ?? null);
const siteLabel = computed(() => posted.value ? purchaseSites.find(site => site.id === posted.value!.siteId)?.label ?? 'Sạp ' + posted.value.siteId : current.value?.siteLabel ?? '');
const postedTime = computed(() => posted.value ? new Intl.DateTimeFormat('vi-VN', { timeZone: 'Asia/Bangkok', day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }).format(new Date(posted.value.createdAt)) : '');
const plan = computed(() => purchaseRecords.value.find(row => row.code === code.value));
const busy = ref(false), error = ref('');
watch(() => JSON.stringify([route.query.code, route.query.receipt, current.value?.id]), () => { error.value = ''; });
function confirm() {
    if (!current.value || posted.value || busy.value) return;
    busy.value = true;
    try { confirmReceiptReview(current.value); error.value = ''; notify('Đã xác nhận lần nhận trong phiên minh họa.'); }
    catch (value) { error.value = value instanceof Error ? value.message : 'Không thể xác nhận lần nhận.'; notify(error.value, 'error'); }
    finally { busy.value = false; }
}
</script>
<template>
    <main id="crm-main" tabindex="-1" class="flex-1 p-xl flex flex-col gap-lg ui-main purchase-workflow">
        <div class="pw-heading dash-reveal"><div><h1>{{ historical ? 'Chi tiết phiếu thực nhận' : 'Xem lại & Kết quả ghi sổ Nhận hàng theo kế hoạch' }}</h1><p>{{ historical ? 'Chứng từ đã ghi nhận · Xem lại đúng lần giao, khối lượng, tình trạng và giá tại lúc nhận.' : 'Mỗi lần giao sinh phiếu thực nhận và lô riêng. Phần còn thiếu tiếp tục chờ lần giao sau hoặc dùng quyết định Đóng thiếu riêng.' }}</p></div><RouterLink class="pw-button" :to="historical ? (code ? { name: 'ST-010', params: { code } } : { name: 'ST-002' }) : { name: 'ST-049', query: code ? { code } : {} }"><span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>{{ historical ? 'Về Chi tiết phiếu nhập' : 'Quay lại form nhận' }}</RouterLink></div>
        <section v-if="!summary" class="pw-card" role="status"><h2>{{ historical ? 'Không tìm thấy phiếu thực nhận' : 'Chưa có lần nhận để xem lại' }}</h2><p>{{ historical ? 'Mã phiếu thực nhận không khớp phiếu nhập hoặc sạp đang xem.' : 'Chọn phiếu và hoàn tất form nhận trước. Bản xem lại không được lưu khi tải lại trang.' }}</p><RouterLink v-if="!historical" class="pw-button" :to="{ name: 'ST-049', query: code ? { code } : {} }">Mở form nhận hàng</RouterLink></section>
        <div v-else class="pw-result-grid dash-reveal dash-delay-1">
            <section class="pw-card"><header class="pw-card-heading"><h2>{{ historical ? '1. Thông tin lần giao đã nhận' : '1. Xác nhận trước khi ghi sổ' }}</h2><span class="pw-badge" :class="posted ? 'pw-badge--success' : 'pw-badge--warning'">{{ posted ? 'Đã xác nhận' : 'Chưa ghi sổ' }}</span></header>
                <div class="pw-summary"><p><strong>Kế hoạch:</strong> {{ summary.planCode }} · <strong>Mã lần giao:</strong> {{ summary.deliveryRef }}</p><p><strong>Sạp nhận:</strong> {{ siteLabel }}<template v-if="posted"> · <time :datetime="posted.createdAt">{{ postedTime }}</time></template></p><article v-for="line in summary.lines" :key="line.id"><strong>{{ line.productName }} · {{ quantityLabel(line.quantity) }} kg</strong><p>{{ line.supplierName }} · {{ line.condition === 'HOLD' ? 'HOLD · Tạm giữ' : 'SELLABLE · Bán được' }} · {{ priceLabel(line.costPrice) }}<template v-if="line.costPrice !== null">/kg</template></p></article><p v-if="summary.excessReason"><strong>Giải trình nhận thừa:</strong> {{ summary.excessReason }}</p><p v-if="summary.notes">Ghi chú: {{ summary.notes }}</p></div>
                <p v-if="error" class="pw-red">Phiếu đã thay đổi hoặc không còn nhận được. Quay lại form để kiểm tra lại.</p>
                <footer v-if="!historical" class="pw-form-footer"><RouterLink class="pw-button" :to="{ name: 'ST-049', query: { code } }">Quay lại</RouterLink><button type="button" class="pw-button pw-button--primary" :disabled="busy || !!posted || !!error" @click="confirm"><span class="material-symbols-outlined" aria-hidden="true">check_circle</span>{{ posted ? 'Đã xác nhận lần nhận' : 'Xác nhận Ghi sổ' }}</button></footer>
                <p v-else class="pw-history-notice"><span class="material-symbols-outlined" aria-hidden="true">lock</span>Phiếu đã nhận chỉ xem lại. Giá hiện tại của phiếu nhập được cập nhật riêng, không sửa chứng từ lần nhận này.</p>
            </section>
            <section class="pw-card pw-result-card" :class="{ 'is-posted': posted }" role="status"><header class="pw-card-heading"><h2>2. Kết quả sau ghi sổ</h2><span class="pw-badge" :class="posted ? 'pw-badge--success' : ''">{{ posted ? 'Đã xác nhận · Mô phỏng' : 'Chờ xác nhận' }}</span></header>
                <template v-if="posted"><div class="pw-summary pw-summary--success"><p><strong>Phiếu thực nhận:</strong> {{ posted.code }}</p><p><strong>Mã lần giao:</strong> {{ posted.deliveryRef }}</p><article v-for="line in posted.lines" :key="line.id"><strong>{{ line.lotCode }}</strong><p>{{ line.productName }} · {{ quantityLabel(line.quantity) }} kg · {{ line.condition }} · {{ priceLabel(line.costPrice) }}<template v-if="line.costPrice !== null">/kg</template></p></article><p><strong>Trạng thái kế hoạch sau lần nhận này:</strong> {{ remainingAfter === null ? 'Chưa có dữ liệu lưu tại thời điểm nhận' : remainingAfter > 0 ? 'Nhận một phần' : 'Đã nhận đủ' }}<template v-if="remainingAfter !== null && remainingAfter > 0"> · Còn chờ {{ quantityLabel(remainingAfter) }} kg</template></p></div><div class="pw-alert"><p>{{ historical ? 'Số liệu tại thời điểm nhận. Xem phiếu nhập để kiểm tra tiến độ hiện tại.' : remainingAfter !== null && remainingAfter > 0 ? 'Không giao thêm phần còn thiếu? Dùng quyết định Đóng thiếu riêng, không tính là hao hụt.' : 'Đã nhận đủ số lượng dự kiến của phiếu.' }}</p><RouterLink class="pw-text-link" :to="{ name: 'ST-010', params: { code }, query: !historical && remainingAfter !== null && remainingAfter > 0 && plan?.status === 'short' && !plan.shortClosed ? { action: 'close-short' } : {} }">{{ !historical && remainingAfter !== null && remainingAfter > 0 && plan?.status === 'short' && !plan.shortClosed ? 'Đóng thiếu →' : 'Xem chi tiết →' }}</RouterLink></div></template>
                <div v-else class="pw-result-empty"><span class="material-symbols-outlined" aria-hidden="true">fact_check</span><p>Kết quả và mã phiếu/lô xuất hiện sau khi xác nhận.</p></div>
            </section>
        </div>
        <p class="pw-demo-note">Các mã DEMO chỉ phục vụ xem giao diện · Chưa ghi dữ liệu vào hệ thống.</p>
    </main>
</template>
