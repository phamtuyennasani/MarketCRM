<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import UiDialog from '../components/UiDialog.vue';
import UiSelect from '../components/UiSelect.vue';
import { purchaseProducts, purchaseSuppliers } from '../fixtures/purchase-plans';
import { purchaseRecords, saveProductReview, deleteProductReview, savePricesReview, closePurchaseReview, publishPurchaseReview } from '../purchase-review';
import { purchaseDetails, canEditPurchaseProducts, purchaseStatusLabel, purchaseStatusKey, purchasePriceInputIsValid, purchaseDateLabel, type PurchaseLineDraft } from '../purchase-plans';
import { notify } from '../state';

const route = useRoute();
const code = computed(() => String(route.params.code ?? ''));
const details = computed(() => purchaseDetails(purchaseRecords.value, code.value));
const received = computed(() => !!details.value && !canEditPurchaseProducts(details.value.plan));
const quantity = (grams: number | null) => grams === null ? '—' : new Intl.NumberFormat('vi-VN', { minimumFractionDigits: 3, maximumFractionDigits: 3 }).format(grams / 1000);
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
const productOptions = purchaseProducts.map(product => ({ ...product, keywords: product.sku }));
const inputPrice = (value: string | null | undefined) => value ? value.replace('.', ',') : '';
function syncPrices() {
    prices.value = Object.fromEntries((details.value?.items ?? []).map(line => [line.id, { cost: inputPrice(line.purchasePrice), sale: inputPrice(line.salePrice) }]));
    priceError.value = false;
}
watch(() => JSON.stringify([code.value, details.value?.items.map(line => [line.id, line.purchasePrice, line.salePrice])]), syncPrices, { immediate: true });
watch(code, () => { modal.value = ''; shortReason.value = ''; shortEvidence.value = ''; shortError.value = ''; });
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
        savePricesReview(code.value, (details.value?.items ?? []).map(line => ({ id: line.id, cost: prices.value[line.id]?.cost ?? '', sale: prices.value[line.id]?.sale ?? '' })));
        priceError.value = false;
        notify('Đã cập nhật giá bán và giá vốn trong phiên minh họa.');
    } catch (error) {
        priceError.value = true; priceErrorText.value = errorMessage(error); notify(priceErrorText.value, 'error');
        await nextTick(); document.querySelector<HTMLInputElement>('.crm-purchase-detail__prices input:invalid')?.focus();
    }
}
</script>

<template>
    <main id="crm-main" tabindex="-1" class="flex-1 p-xl flex flex-col gap-lg ui-main crm-purchase-detail">
        <div class="crm-purchases__heading dash-reveal">
            <div class="flex flex-col gap-xs"><h1 class="font-headline text-headline-lg text-on-surface">Chi tiết phiếu nhập<template v-if="details"> · {{ details.plan.code }}</template></h1><p class="font-body text-body-md text-on-surface-variant">{{ !details ? 'Thông tin phiếu và danh sách sản phẩm.' : received ? 'Phiếu đã nhận hàng. Chỉ được cập nhật giá bán và giá vốn.' : 'Phiếu chưa nhận hàng. Có thể thêm, sửa và xóa sản phẩm.' }}</p></div>
            <div class="crm-purchases__actions"><RouterLink :to="{ name: 'ST-002' }" class="crm-purchases__button"><span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>Danh sách phiếu nhập</RouterLink><button v-if="details?.plan.status === 'draft'" type="button" class="crm-purchases__button crm-purchases__button--primary" @click="modal = 'publish'"><span class="material-symbols-outlined" aria-hidden="true">send</span>Phát hành chờ sạp nhận</button></div>
        </div>
        <template v-if="details">
            <section class="purchase-detail-kpis dash-reveal dash-delay-1" aria-label="Tiến độ phiếu nhập">
                <article><span>Dự kiến</span><strong>{{ quantity(details.planned) }} <small>kg</small></strong><p>{{ details.products }} sản phẩm trong phiếu</p></article>
                <article><span>Thực nhận</span><strong class="purchase-value-green">{{ quantity(details.received) }}<small v-if="details.received !== null"> kg</small></strong><p>{{ received ? 'Đã ghi nhận hàng tại sạp' : 'Chưa nhận hàng' }}</p></article>
                <article><span>{{ received ? 'Chênh lệch thiếu' : 'Chờ nhận' }}</span><strong :class="{ 'text-error': received && details.missing > 0 }">{{ quantity(details.missing) }} <small>kg</small></strong><p>{{ received ? 'Tính riêng từng sản phẩm' : 'Theo số lượng dự kiến' }}</p></article>
                <article><span>Nhà cung cấp</span><strong>{{ details.suppliers.length }} <small>nhà cung cấp</small></strong><p>Mỗi sản phẩm có nhà cung cấp riêng</p></article>
            </section>
            <section class="crm-purchase-detail__overview dash-reveal dash-delay-1" aria-label="Thông tin phiếu nhập">
                <dl><div><dt>Mã phiếu</dt><dd>{{ details.plan.code }}</dd></div><div><dt>Sạp nhận</dt><dd>{{ details.plan.siteLabel }}</dd></div><div><dt>Ngày giao</dt><dd><time :datetime="details.plan.deliveryDate">{{ purchaseDateLabel(details.plan.deliveryDate) }}</time></dd></div><div><dt>Trạng thái</dt><dd><span class="crm-purchases__badge" :class="`crm-purchases__badge--${purchaseStatusKey(details.plan)}`">{{ purchaseStatusLabel(details.plan) }}</span></dd></div></dl><p v-if="details.plan.notes" class="purchase-detail-note"><strong>Ghi chú:</strong> {{ details.plan.notes }}</p>
            </section>
            <div class="purchase-detail-content" :class="{ 'has-shortage': details.plan.status === 'short' }"><section class="bg-surface-container-lowest border border-outline-variant rounded-md p-lg flex flex-col gap-md dash-reveal dash-delay-2" aria-labelledby="purchase-products-title">
                <header class="crm-purchase-detail__table-heading"><div><h2 id="purchase-products-title" tabindex="-1" class="font-headline text-headline-md text-on-surface">Sản phẩm trong phiếu</h2><p class="font-body text-body-md text-on-surface-variant">{{ details.products }} sản phẩm · {{ details.suppliers.length }} nhà cung cấp · {{ details.isPlanned ? 'Số lượng dự kiến' : 'Số lượng thực nhận' }}</p></div><button v-if="!received" type="button" class="crm-purchases__button crm-purchases__button--primary" @click="editProduct()"><span class="material-symbols-outlined" aria-hidden="true">add</span>Thêm sản phẩm</button></header>
                <p v-if="priceError" id="purchase-price-error" class="crm-purchase-visually-hidden">{{ priceErrorText }}</p>
                <form id="purchase-prices" class="crm-purchase-detail__prices" :class="{ 'is-error': priceError }" novalidate @submit.prevent="savePrices">
                    <div class="crm-purchases__table-scroll" role="region" aria-label="Danh sách sản phẩm trong phiếu, có thể cuộn ngang" tabindex="0">
                        <table class="crm-purchases__table crm-purchase-detail__table"><thead><tr><th scope="col">Tên sản phẩm</th><th scope="col" class="crm-purchases__numeric">Số lượng nhập</th><th scope="col">Nhà cung cấp</th><th scope="col" class="crm-purchases__numeric">Giá vốn</th><th scope="col" class="crm-purchases__numeric">Giá bán</th><th scope="col">Ghi chú</th></tr></thead>
                            <tbody><tr v-for="line in details.items" :key="line.id">
                                <th scope="row"><strong>{{ line.productName }}</strong><small>{{ line.sku }}</small><div v-if="!received" class="crm-purchase-product-actions"><button type="button" :aria-label="`Sửa ${line.productName}`" @click="editProduct(line.id)"><span class="material-symbols-outlined" aria-hidden="true">edit</span>Sửa</button><button type="button" class="crm-purchase-danger-text" :aria-label="`Xóa ${line.productName}`" @click="askDelete(line.id)"><span class="material-symbols-outlined" aria-hidden="true">delete</span>Xóa</button></div></th>
                                <td class="crm-purchases__numeric">{{ quantity(line.quantity) }}<template v-if="line.quantity !== null"> kg</template></td>
                                <td>{{ line.supplierName }}</td>
                                <td><div v-if="received && prices[line.id]" class="crm-purchase-price-field"><input :id="`price-${line.id}-cost`" v-model="prices[line.id]!.cost" type="text" inputmode="decimal" pattern="[0-9]{1,14}([.,][0-9]{1,4})?" maxlength="19" :aria-invalid="priceError && !purchasePriceInputIsValid(prices[line.id]!.cost) || undefined" :aria-describedby="priceError ? 'purchase-price-error' : undefined" :aria-label="`Giá vốn ${line.productName}`" autocomplete="off" /><span>đ/kg</span></div></td>
                                <td><div v-if="received && prices[line.id]" class="crm-purchase-price-field"><input :id="`price-${line.id}-sale`" v-model="prices[line.id]!.sale" type="text" inputmode="decimal" pattern="[0-9]{1,14}([.,][0-9]{1,4})?" maxlength="19" :aria-invalid="priceError && !purchasePriceInputIsValid(prices[line.id]!.sale) || undefined" :aria-describedby="priceError ? 'purchase-price-error' : undefined" :aria-label="`Giá bán ${line.productName}`" autocomplete="off" /><span>đ/kg</span></div></td>
                                <td class="crm-purchase-detail__notes">{{ line.notes }}</td>
                            </tr><tr v-if="!details.items.length"><td colspan="6" class="crm-purchases__empty">Phiếu chưa có sản phẩm. Bấm Thêm sản phẩm để nhập hàng.</td></tr></tbody>
                            <tfoot v-if="details.items.length"><tr><th scope="row">Tổng cộng</th><td class="crm-purchases__numeric">{{ quantity(details.quantity) }}<template v-if="details.quantity !== null"> kg</template></td><td colspan="4"></td></tr></tfoot>
                        </table>
                    </div>
                    <footer v-if="received" class="crm-purchase-price-footer"><p>Giá tính theo đồng/kg. Có thể để trống giá chưa có.</p><button type="submit" class="crm-purchases__button crm-purchases__button--primary" :disabled="!priceDirty">Lưu giá</button></footer>
                </form>
            </section>
            <aside v-if="details.plan.status === 'short'" class="purchase-short-panel dash-reveal dash-delay-3" :class="{ 'is-requested': route.query.action === 'close-short' }" aria-labelledby="purchase-short-title">
                <header><div><h2 id="purchase-short-title">Xử lý phần thiếu</h2><p>{{ quantity(details.missing) }} kg · Không thay đổi số lượng thực nhận</p></div><span class="crm-purchases__badge" :class="details.plan.shortClosed ? 'crm-purchases__badge--received' : 'crm-purchases__badge--waiting'">{{ details.plan.shortClosed ? 'Đã đóng thiếu' : 'Chờ xử lý' }}</span></header>
                <template v-if="details.plan.shortClosed"><p class="purchase-short-confirmed"><span class="material-symbols-outlined" aria-hidden="true">check_circle</span>Phần thiếu đã được đóng</p><p class="purchase-short-reason">{{ details.plan.shortReason }}</p><p class="purchase-short-caption">Giữ nguyên số lượng dự kiến, thực nhận và chênh lệch để đối soát.</p></template>
                <form v-else novalidate @submit.prevent="closeShort">
                    <p v-if="shortError" id="short-error" class="crm-purchase-visually-hidden">{{ shortError }}</p>
                    <div class="purchase-field"><label for="short-reason">Lý do đóng thiếu <span aria-hidden="true">*</span></label><UiSelect id="short-reason" v-model="shortReason" label="Lý do đóng thiếu" :options="shortOptions" :invalid="!!shortError && !shortReason" :described-by="shortError ? 'short-error' : undefined" placeholder="Chọn lý do" search-placeholder="Tìm lý do…" /></div>
                    <div class="purchase-field"><label for="short-evidence">Căn cứ đối soát <span aria-hidden="true">*</span></label><textarea id="short-evidence" v-model="shortEvidence" class="purchase-form-input" rows="3" maxlength="900" :aria-invalid="!!shortError && !!shortReason || undefined" :aria-describedby="shortError ? 'short-error' : undefined" placeholder="Ghi nhận thỏa thuận với nhà cung cấp hoặc kết quả kiểm nhận…"></textarea></div>
                    <footer><button type="submit" class="crm-purchases__button crm-purchases__button--primary"><span class="material-symbols-outlined" aria-hidden="true">task_alt</span>Xác nhận đóng thiếu phiếu</button><p>Đóng phần chờ giao bù, không tính là hao hụt của sạp.</p></footer>
                </form>
            </aside></div>
        </template>
        <section v-else class="bg-surface-container-lowest border border-outline-variant rounded-md p-lg" role="status"><p class="font-body text-body-md text-on-surface-variant">{{ route.params.code ? 'Không tìm thấy phiếu nhập này trong dữ liệu đang xem.' : 'Chọn một phiếu từ danh sách để xem chi tiết.' }}</p></section>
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
