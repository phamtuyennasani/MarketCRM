<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import UiDialog from '../components/UiDialog.vue';
import UiSelect from '../components/UiSelect.vue';
import { productSuppliers as purchaseSuppliers } from '../fixtures/products';
import { productOptions } from '../product-review';
import { purchaseRecords, saveProductReview, deleteProductReview, savePricesReview, closePurchaseReview, publishPurchaseReview, purchaseReceipts } from '../purchase-review';
import { purchaseDetails, canEditPurchaseProducts, purchaseStatusLabel, purchaseStatusKey, purchaseFreightProgress, purchaseDateLabel, type PurchaseLineDraft } from '../purchase-plans';
import { canReceivePurchase, deliveryReference, priceLabel } from '../purchase-flow';
import { purchasePriceInputIsValid, purchasePriceToDraft, purchasePriceToInput, purchasePriceHelp } from '../purchase-price-input';
import { notify } from '../state';

const route = useRoute();
const code = computed(() => String(route.params.code ?? ''));
const details = computed(() => purchaseDetails(purchaseRecords.value, code.value));
const editingPrices = ref(false);
const history = computed(() => purchaseReceipts.value.filter(event => event.planCode === code.value));
const freight = computed(() => details.value ? purchaseFreightProgress(details.value.plan) : { cost: { count: 0, total: 0, closed: false }, sales: { count: 0, total: 0, closed: false } });
const historyTime = (value: string) => new Intl.DateTimeFormat('vi-VN', { timeZone: 'Asia/Bangkok', day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }).format(new Date(value));
async function openPrices() { editingPrices.value = true; await nextTick(); document.querySelector<HTMLInputElement>('.pw-price-stack input')?.focus(); }
function cancelPrices() { syncPrices(); editingPrices.value = false; }
const received = computed(() => !!details.value && !canEditPurchaseProducts(details.value.plan));
const remainingCaption = computed(() => {
    if (!details.value) return '';
    const { plan, missing, items } = details.value;
    if (plan.status === 'draft') return items.length ? 'Chưa phát hành, chưa ghi nhận tồn kho' : 'Thêm sản phẩm trước khi phát hành';
    if (canEditPurchaseProducts(plan)) return items.length ? 'Sạp chưa kiểm nhận hàng trên phiếu' : 'Phiếu chưa có sản phẩm để nhận';
    if (plan.shortClosed) return 'Đã đóng phần chờ giao bù';
    return missing > 0 ? 'Chờ nhận bù hoặc đóng thiếu riêng' : 'Đã nhận đủ hàng trên phiếu';
});
const quantity = (grams: number | null) => grams === null ? '—' : new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 3 }).format(grams / 1000);
const modal = ref<'' | 'product' | 'delete' | 'publish'>('');
const draft = ref<PurchaseLineDraft>({ productId: '', supplierId: '', quantity: '', notes: '' });
const deletingId = ref('');
const deletingName = computed(() => details.value?.items.find(line => line.id === deletingId.value)?.productName ?? '');
const prices = ref<Record<string, { cost: string; sale: string }>>({});
const priceError = ref(false);
const shortReason = ref(''), shortEvidence = ref(''), shortError = ref('');
const shortOptions = computed(() => [
    { id: 'no-more', label: 'Nhà cung cấp không giao bù phần thiếu' },
    { id: 'damaged', label: 'Hàng hư, sạp từ chối nhận phần thiếu' },
    { id: 'weighed', label: 'Chốt số lượng theo thực tế cân' },
]);
async function closeShort() {
    try {
        const reason = shortOptions.value.find(option => option.id === shortReason.value);
        if (!reason) throw new Error('Vui lòng chọn lý do đóng thiếu.');
        if (!shortEvidence.value.trim()) throw new Error('Vui lòng nhập căn cứ đối soát.');
        closePurchaseReview(code.value, reason.label + '\nCăn cứ: ' + shortEvidence.value.trim());
        shortError.value = '';
        notify('Đã đóng phần thiếu trong phiên minh họa. Số lượng thực nhận giữ nguyên.');
    } catch (error) {
        shortError.value = errorMessage(error); notify(shortError.value, 'error');
        await nextTick(); document.getElementById(!shortReason.value ? 'short-reason' : 'short-evidence')?.focus();
    }
}
const priceErrorText = ref(''), productError = ref(''), productErrorField = ref('');
const inputPrice = purchasePriceToInput;
function syncPrices() {
    prices.value = Object.fromEntries((details.value?.items ?? []).map(line => [line.id, { cost: inputPrice(line.purchasePrice), sale: inputPrice(line.salePrice) }]));
    priceError.value = false;
}
watch(() => JSON.stringify([code.value, details.value?.items.map(line => [line.id, line.purchasePrice, line.salePrice])]), syncPrices, { immediate: true });
watch(code, () => { modal.value = ''; editingPrices.value = false; shortReason.value = ''; shortEvidence.value = ''; shortError.value = ''; });
const priceDirty = computed(() => (details.value?.items ?? []).some(line => prices.value[line.id]?.cost !== inputPrice(line.purchasePrice) || prices.value[line.id]?.sale !== inputPrice(line.salePrice)));
function editProduct(id?: string) {
    if (received.value || !details.value) return;
    const line = details.value.items.find(item => item.id === id);
    draft.value = line ? { id: line.id, productId: line.productId, supplierId: line.supplierId, quantity: (line.planned / 1000).toFixed(3).replace('.', ','), notes: line.notes } : { productId: '', supplierId: '', quantity: '', notes: '' };
    modal.value = 'product';
    productError.value = ''; productErrorField.value = '';
}
function errorMessage(error: unknown) { return error instanceof Error ? error.message : 'Không thể cập nhật phiếu.'; }
function publish() {
    try { publishPurchaseReview(code.value); modal.value = ''; notify('Đã phát hành phiếu chờ sạp nhận trong phiên minh họa.'); }
    catch (error) { notify(errorMessage(error), 'error'); modal.value = ''; }
}
async function saveProduct() {
    try {
        saveProductReview(code.value, draft.value);
        modal.value = '';
        notify('Đã lưu sản phẩm trong phiên minh họa.');
    } catch (error) {
        productError.value = errorMessage(error);
        productErrorField.value = !draft.value.productId ? 'line-product' : !draft.value.supplierId ? 'line-supplier' : 'line-quantity';
        notify(productError.value, 'error');
        await nextTick();
        document.getElementById(productErrorField.value)?.focus();
    }
}
function askDelete(id: string) { if (!received.value) { deletingId.value = id; modal.value = 'delete'; } }
async function deleteProduct() {
    try {
        deleteProductReview(code.value, deletingId.value);
        modal.value = '';
        notify('Đã xóa sản phẩm trong phiên minh họa.');
        await nextTick(); document.getElementById('purchase-products-title')?.focus();
    } catch (error) { notify(errorMessage(error), 'error'); modal.value = ''; }
}
async function savePrices() {
    try {
        savePricesReview(code.value, (details.value?.items ?? []).map(line => ({ id: line.id, cost: purchasePriceToDraft(prices.value[line.id]?.cost ?? ''), sale: purchasePriceToDraft(prices.value[line.id]?.sale ?? '') })));
        priceError.value = false; editingPrices.value = false;
        notify('Đã cập nhật giá bán và giá vốn trong phiên minh họa.');
    } catch (error) {
        priceError.value = true; priceErrorText.value = errorMessage(error); notify(priceErrorText.value, 'error');
        await nextTick(); document.querySelector<HTMLInputElement>('.pw-detail-price-form input[aria-invalid="true"]')?.focus();
    }
}
</script>

<template>
    <main id="crm-main" tabindex="-1" class="flex-1 p-xl flex flex-col gap-lg ui-main purchase-workflow">
        <div class="pw-heading dash-reveal"><div><div class="pw-heading-title"><h1>{{ details ? 'Phiếu nhập ' + details.plan.code : 'Chi tiết phiếu nhập' }}</h1><span v-if="details" class="pw-badge" :class="details.plan.status === 'short' ? 'pw-badge--danger' : received ? 'pw-badge--success' : 'pw-badge--warning'">{{ purchaseStatusLabel(details.plan) }}</span></div><p v-if="details">{{ details.plan.siteLabel }} · Ngày giao {{ purchaseDateLabel(details.plan.deliveryDate) }}<template v-if="deliveryReference(details.plan)"> · Mã lần giao {{ deliveryReference(details.plan) }}</template> · {{ details.suppliers.length }} nhà cung cấp (mỗi sản phẩm 1 NCC).<template v-if="details.plan.status === 'short'"> Phần thiếu {{ quantity(details.missing) }} kg không trừ vào hao hụt sạp.</template></p><p v-else>Thông tin phiếu và danh sách sản phẩm.</p></div><div class="pw-heading-actions"><RouterLink class="pw-button" :to="{ name: 'ST-002' }"><span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>Danh sách phiếu nhập</RouterLink><RouterLink v-if="details && canReceivePurchase(details.plan)" class="pw-button pw-button--primary" :to="{ name: 'ST-049', query: { code: details.plan.code } }"><span class="material-symbols-outlined" aria-hidden="true">inventory</span>Nhận hàng theo kế hoạch</RouterLink><button v-if="details?.plan.status === 'draft'" type="button" class="pw-button pw-button--primary" @click="modal = 'publish'"><span class="material-symbols-outlined" aria-hidden="true">send</span>Phát hành chờ sạp nhận</button><button v-if="received" type="button" class="pw-button" @click="openPrices"><span class="material-symbols-outlined" aria-hidden="true">price_change</span>Cập nhật giá vốn / giá bán</button><RouterLink v-if="received && details" class="pw-button" :to="{ name: 'ST-003', query: { code: details.plan.code } }"><span class="material-symbols-outlined" aria-hidden="true">checklist</span>Chốt giá phiếu nhập</RouterLink></div></div>
        <template v-if="details">
            <section class="pw-detail-kpis dash-reveal dash-delay-1" aria-label="Tiến độ phiếu nhập">
                <article><span>Kg dự kiến</span><strong>{{ quantity(details.planned) }} kg</strong><p>{{ details.products }} sản phẩm · {{ details.suppliers.length }} NCC</p></article>
                <article><span>Thực nhận lũy kế</span><strong class="pw-green">{{ quantity(details.received) }}<template v-if="details.received !== null"> kg</template></strong><p>{{ received ? 'Đã ghi nhận hàng tại ' + details.plan.siteLabel : 'Chưa nhận hàng tại sạp' }}</p></article>
                <article><span>{{ received ? 'Còn thiếu đối soát' : 'Còn chờ nhận' }}</span><strong :class="{ 'pw-red': received && details.missing > 0 }">{{ quantity(details.missing) }} kg</strong><p>{{ remainingCaption }}</p></article>
                <article><span>Chốt cước (Vốn / Bán)</span><strong :class="freight.cost.closed && freight.sales.closed ? 'pw-green' : 'pw-warning'">{{ freight.cost.count }}/{{ freight.cost.total }} · {{ freight.sales.count }}/{{ freight.sales.total }} SP</strong><p>Vốn: {{ freight.cost.closed ? 'Đã chốt' : 'Chưa chốt' }} · Bán: {{ freight.sales.closed ? 'Đã chốt' : 'Chưa chốt' }}</p></article>
            </section>
            <div class="pw-detail-grid" :class="{ 'has-shortage': details.plan.status === 'short' }">
                <div class="pw-detail-main">
                    <section class="pw-card dash-reveal dash-delay-2" aria-labelledby="purchase-products-title">
                        <header class="pw-products-heading"><h2 id="purchase-products-title" tabindex="-1">Chi tiết mặt hàng trên phiếu</h2><button v-if="!received" type="button" class="pw-button pw-button--small" @click="editProduct()"><span class="material-symbols-outlined" aria-hidden="true">add</span>Thêm sản phẩm</button></header>
                        <p v-if="priceError" id="purchase-price-error" class="ui-sr-only">{{ priceErrorText }}</p>
                        <form class="pw-detail-price-form" novalidate @submit.prevent="savePrices">
                            <div class="pw-table-scroll" role="region" aria-label="Chi tiết mặt hàng, có thể cuộn ngang" tabindex="0"><table class="pw-table pw-detail-table"><thead><tr><th scope="col">Sản phẩm &amp; NCC</th><th scope="col" class="pw-numeric">Dự kiến</th><th scope="col" class="pw-numeric">Đã nhận</th><th scope="col" class="pw-numeric">Còn thiếu</th><th scope="col" class="pw-numeric">Vốn / Bán</th></tr></thead><tbody>
                                <tr v-for="line in details.items" :key="line.id">
                                    <th scope="row"><strong>{{ line.productName }}</strong><small>{{ line.supplierName }} · {{ line.sku }}</small><small v-if="line.notes" class="pw-line-notes">{{ line.notes }}</small><div v-if="!received" class="crm-purchase-product-actions"><button type="button" :aria-label="`Sửa ${line.productName}`" @click="editProduct(line.id)"><span class="material-symbols-outlined" aria-hidden="true">edit</span>Sửa</button><button type="button" class="crm-purchase-danger-text" :aria-label="`Xóa ${line.productName}`" @click="askDelete(line.id)"><span class="material-symbols-outlined" aria-hidden="true">delete</span>Xóa</button></div></th>
                                    <td class="pw-numeric">{{ quantity(line.planned) }} kg</td><td class="pw-numeric pw-green">{{ quantity(line.received) }}<template v-if="line.received !== null"> kg</template></td><td class="pw-numeric" :class="{ 'pw-red': Math.max(0, line.planned - (line.received ?? 0)) > 0 && received }">{{ quantity(Math.max(0, line.planned - (line.received ?? 0))) }} kg</td>
                                    <td class="pw-numeric"><div v-if="editingPrices && received && prices[line.id]" class="pw-price-stack"><label>Vốn<input :id="`price-${line.id}-cost`" v-model="prices[line.id]!.cost" class="pw-input pw-input--numeric" type="text" inputmode="decimal" maxlength="23" :title="purchasePriceHelp" :aria-invalid="priceError && !purchasePriceInputIsValid(prices[line.id]!.cost) || undefined" :aria-describedby="priceError ? 'purchase-price-error' : undefined" :aria-label="`Giá vốn ${line.productName}`" /></label><label>Bán<input :id="`price-${line.id}-sale`" v-model="prices[line.id]!.sale" class="pw-input pw-input--numeric" type="text" inputmode="decimal" maxlength="23" :title="purchasePriceHelp" :aria-invalid="priceError && !purchasePriceInputIsValid(prices[line.id]!.sale) || undefined" :aria-describedby="priceError ? 'purchase-price-error' : undefined" :aria-label="`Giá bán ${line.productName}`" /></label></div><div v-else class="pw-price-readonly"><span :class="line.purchasePrice === null ? 'pw-muted' : 'pw-green'">Vốn: {{ line.purchasePrice === null ? '—' : priceLabel(line.purchasePrice) }}</span><span :class="line.salePrice === null ? 'pw-muted' : 'pw-green'">Bán: {{ line.salePrice === null ? '—' : priceLabel(line.salePrice) }}</span></div></td>
                                </tr><tr v-if="!details.items.length"><td colspan="5" class="pw-empty">Phiếu chưa có sản phẩm. Bấm Thêm sản phẩm để nhập hàng.</td></tr>
                            </tbody></table></div>
                            <footer v-if="editingPrices && received" class="pw-form-footer"><p>Giá đồng/kg. Có thể để trống, giá 0 vẫn hợp lệ.<br />{{ purchasePriceHelp }}</p><div><button type="button" class="pw-button" @click="cancelPrices">Hủy thay đổi</button><button type="submit" class="pw-button pw-button--primary" :disabled="!priceDirty">Lưu giá</button></div></footer>
                        </form>
                        <p v-if="details.plan.notes" class="pw-muted">Ghi chú: {{ details.plan.notes }}</p>
                    </section>
                    <section class="pw-card dash-reveal dash-delay-3"><header class="pw-card-heading"><h2>Lịch sử phiếu thực nhận</h2><span class="pw-muted">{{ history.length }} lần kiểm nhận</span></header><article v-for="event in history" :key="event.id" class="pw-history"><header><RouterLink class="pw-history-link" :to="{ name: 'ST-050', query: { code: details.plan.code, receipt: event.code } }"><strong>{{ event.code }}</strong><span class="material-symbols-outlined" aria-hidden="true">open_in_new</span><span class="ui-sr-only">Xem phiếu thực nhận {{ event.code }}</span></RouterLink><time :datetime="event.createdAt">{{ historyTime(event.createdAt) }}</time></header><p>Xác nhận {{ quantity(event.lines.reduce((sum, line) => sum + line.quantity, 0)) }} kg tại {{ details.plan.siteLabel }} · Lần giao {{ event.deliveryRef }}.</p><small>Lô: {{ event.lines.map(line => line.lotCode).join(' · ') }}</small><p v-if="event.notes" class="pw-muted">Ghi chú sạp: {{ event.notes }}</p><p v-if="event.excessReason" class="pw-muted">Giải trình: {{ event.excessReason }}</p></article><p v-if="!history.length" class="pw-muted">Chưa có lần kiểm nhận hàng trên phiếu.</p></section>
                </div>
                <aside v-if="details.plan.status === 'short'" class="pw-card pw-short-card dash-reveal dash-delay-2" :class="{ 'is-requested': route.query.action === 'close-short' }" aria-labelledby="purchase-short-title"><header class="pw-card-heading"><div><h2 id="purchase-short-title">Xử lý phần thiếu ({{ quantity(details.missing) }} kg)</h2><p class="pw-muted">Không trừ vào hao hụt của sạp</p></div><span class="pw-badge" :class="details.plan.shortClosed ? 'pw-badge--success' : 'pw-badge--warning'">{{ details.plan.shortClosed ? 'Đã đóng thiếu' : 'Chờ duyệt' }}</span></header>
                    <template v-if="details.plan.shortClosed"><p class="pw-green"><strong>Phần thiếu đã được đóng</strong></p><p class="pw-preserve-lines">{{ details.plan.shortReason }}</p><p class="pw-muted">Giữ nguyên dự kiến, thực nhận và chênh lệch để đối soát.</p></template>
                    <form v-else novalidate @submit.prevent="closeShort"><p v-if="shortError" id="short-error" class="ui-sr-only">{{ shortError }}</p><div class="pw-field"><label for="short-reason">Lý do đóng thiếu *</label><UiSelect id="short-reason" v-model="shortReason" label="Lý do đóng thiếu" :options="shortOptions" :invalid="!!shortError && !shortReason" :described-by="shortError ? 'short-error' : undefined" placeholder="Chọn lý do" /></div><div class="pw-field"><label for="short-evidence">Căn cứ đối soát (lưu sổ chứng từ) *</label><textarea id="short-evidence" v-model="shortEvidence" class="pw-input" rows="3" maxlength="900" :aria-invalid="!!shortError && !!shortReason || undefined" :aria-describedby="shortError ? 'short-error' : undefined" placeholder="Ghi nhận thỏa thuận với NCC hoặc kết quả kiểm nhận…"></textarea></div><footer class="pw-short-actions"><button type="submit" class="pw-button pw-button--primary"><span class="material-symbols-outlined" aria-hidden="true">task_alt</span>Xác nhận đóng thiếu phiếu</button><button type="button" class="pw-button" @click="notify('Đang giữ phần thiếu để chờ giao bù, chưa gửi quyết định đóng.')"><span class="material-symbols-outlined" aria-hidden="true">schedule</span>Giữ trạng thái chờ giao bù</button></footer></form>
                </aside>
            </div>
        </template>
        <section v-else class="pw-card" role="status"><p>{{ route.params.code ? 'Không tìm thấy phiếu nhập này trong dữ liệu đang xem.' : 'Chọn một phiếu từ danh sách để xem chi tiết.' }}</p></section>
        <p class="pw-demo-note">Phiên giao diện minh họa · Các mã phiếu/lô DEMO chưa ghi vào hệ thống.</p>
        <!-- Shared product/delete/publish dialogs -->
        <UiDialog :open="!!modal" :title="modal === 'publish' ? 'Phát hành phiếu nhập' : modal === 'delete' ? 'Xóa sản phẩm' : draft.id ? 'Sửa sản phẩm' : 'Thêm sản phẩm'" @close="modal = ''">
            <template v-if="modal === 'publish' && details"><p class="ui-dialog__message">Phát hành phiếu <strong>{{ details.plan.code }}</strong> cho {{ details.plan.siteLabel }}?<br />Ngày giao {{ purchaseDateLabel(details.plan.deliveryDate) }} · {{ details.products }} sản phẩm · {{ quantity(details.planned) }} kg.</p><div class="crm-purchase-dialog-actions"><button type="button" class="crm-purchases__button" @click="modal = ''">Quay lại sửa</button><button type="button" class="crm-purchases__button crm-purchases__button--primary" @click="publish">Phát hành chờ sạp nhận</button></div></template>
            <template v-else-if="modal === 'delete'"><p class="ui-dialog__message">Xóa <strong>{{ deletingName }}</strong> khỏi phiếu?</p><div class="crm-purchase-dialog-actions"><button type="button" class="crm-purchases__row-button" @click="modal = ''">Giữ lại</button><button type="button" class="crm-purchases__row-button crm-purchase-danger" @click="deleteProduct">Xóa sản phẩm</button></div></template>
            <form v-else class="crm-purchase-product-form" novalidate @submit.prevent="saveProduct">
                <p v-if="productError" id="purchase-product-error" class="crm-purchase-visually-hidden">{{ productError }}</p>
                <div><label for="line-product">Sản phẩm <span aria-hidden="true">*</span></label><UiSelect :invalid="productErrorField === 'line-product'" :described-by="productError ? 'purchase-product-error' : undefined" id="line-product" v-model="draft.productId" label="Sản phẩm" :options="productOptions" search-placeholder="Tìm tên hoặc mã sản phẩm…" /></div>
                <div><label for="line-supplier">Nhà cung cấp <span aria-hidden="true">*</span></label><UiSelect :invalid="productErrorField === 'line-supplier'" :described-by="productError ? 'purchase-product-error' : undefined" id="line-supplier" v-model="draft.supplierId" label="Nhà cung cấp" :options="purchaseSuppliers" search-placeholder="Tìm nhà cung cấp…" /></div>
                <div><label for="line-quantity">Số lượng nhập (kg) <span aria-hidden="true">*</span></label><input :aria-invalid="productErrorField === 'line-quantity' || undefined" :aria-describedby="productError ? 'purchase-product-error' : undefined" id="line-quantity" v-model="draft.quantity" type="text" inputmode="decimal" maxlength="13" aria-required="true" autocomplete="off" /><small>Tối đa 3 số lẻ, dùng dấu phẩy hoặc dấu chấm thập phân.</small></div>
                <div><label for="line-notes">Ghi chú</label><textarea id="line-notes" v-model="draft.notes" maxlength="1000" rows="3"></textarea></div>
                <div class="crm-purchase-dialog-actions"><button type="button" class="crm-purchases__row-button" @click="modal = ''">Hủy</button><button type="submit" class="crm-purchases__button crm-purchases__button--primary">Lưu sản phẩm</button></div>
            </form>
        </UiDialog>
    </main>
</template>
