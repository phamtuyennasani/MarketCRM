<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import { RouterLink, useRouter } from 'vue-router';
import DateField from '../components/DateField.vue';
import UiSelect from '../components/UiSelect.vue';
import UiDialog from '../components/UiDialog.vue';
import { purchaseProducts, purchaseSuppliers, purchaseSites } from '../fixtures/purchase-plans';
import { buildPurchaseDraft, nextPurchaseCode, purchaseDateLabel, purchaseTotals, type PurchaseLineDraft, type PurchasePlan } from '../purchase-plans';
import { purchaseRecords, createPurchaseReview } from '../purchase-review';
import { notify } from '../state';

const router = useRouter();
const siteId = ref(''), date = ref<Date | null>(null), notes = ref('');
let sequence = 1;
type FormLine = PurchaseLineDraft & { key: number };
const emptyLine = (): FormLine => ({ key: sequence++, productId: '', supplierId: '', quantity: '', notes: '' });
const lines = ref<FormLine[]>([emptyLine()]);
const error = ref(''), errorField = ref(''), review = ref<PurchasePlan | null>(null), saving = ref(false);
const productOptions = purchaseProducts.map(product => ({ ...product, label: `${product.label} · ${product.sku}` }));
const deliveryDate = computed(() => date.value ? `${date.value.getFullYear()}-${String(date.value.getMonth() + 1).padStart(2, '0')}-${String(date.value.getDate()).padStart(2, '0')}` : '');
const code = computed(() => deliveryDate.value ? nextPurchaseCode(purchaseRecords.value, deliveryDate.value) : 'Tự động khi lưu');
const quantity = (grams: number) => new Intl.NumberFormat('vi-VN', { minimumFractionDigits: 3, maximumFractionDigits: 3 }).format(grams / 1000);
const total = computed(() => lines.value.reduce((sum, line) => {
    const value = line.quantity.trim().replace(',', '.');
    return sum + (/^\d{1,9}(?:\.\d{1,3})?$/.test(value) ? Math.round(Number(value) * 1000) : 0);
}, 0));
function addLine() {
    if (lines.value.length >= 200) { notify('Mỗi phiếu tối đa 200 dòng sản phẩm.', 'error'); return; }
    const line = emptyLine(); lines.value.push(line);
    nextTick(() => document.getElementById(`new-product-${line.key}`)?.focus());
}
function removeLine(key: number) {
    const index = lines.value.findIndex(line => line.key === key);
    lines.value = lines.value.filter(line => line.key !== key);
    nextTick(() => document.getElementById(lines.value.length ? `new-product-${lines.value[Math.min(index, lines.value.length - 1)]!.key}` : 'new-add-line')?.focus());
}
async function showError(value: unknown) {
    error.value = value instanceof Error ? value.message : 'Không thể tạo phiếu.';
    const index = Number(error.value.match(/^Dòng (\d+):/)?.[1]) - 1;
    const line = lines.value[index];
    errorField.value = !siteId.value ? 'new-site' : !deliveryDate.value ? 'new-date' : notes.value.length > 1000 ? 'new-notes' : line ? `new-${!line.productId ? 'product' : !line.supplierId ? 'supplier' : 'quantity'}-${line.key}` : 'new-add-line';
    notify(error.value, 'error'); await nextTick(); document.getElementById(errorField.value)?.focus();
}
function prepare(status: 'draft' | 'waiting') {
    return buildPurchaseDraft(purchaseRecords.value, { siteId: siteId.value, deliveryDate: deliveryDate.value, notes: notes.value, lines: lines.value }, purchaseSites, purchaseProducts, purchaseSuppliers, status);
}
async function submit(publish: boolean) {
    if (saving.value) return;
    try {
        const plan = prepare(publish ? 'waiting' : 'draft'); error.value = ''; errorField.value = '';
        if (publish) review.value = plan;
        else await save(plan);
    } catch (value) { await showError(value); }
}
async function save(plan: PurchasePlan) {
    if (saving.value) return;
    saving.value = true;
    try {
        createPurchaseReview(plan); review.value = null;
        notify(plan.status === 'draft' ? 'Đã lưu phiếu nháp trong phiên minh họa.' : 'Đã tạo phiếu chờ nhận trong phiên minh họa.');
        await router.push({ name: 'ST-010', params: { code: plan.code } });
    } catch (value) { await showError(value); }
    finally { saving.value = false; }
}
</script>

<template>
    <main id="crm-main" tabindex="-1" class="flex-1 p-xl flex flex-col gap-lg ui-main crm-purchase-create">
        <div class="crm-purchases__heading dash-reveal">
            <div class="flex flex-col gap-xs"><h1 class="font-headline text-headline-lg text-on-surface">Tạo phiếu nhập</h1><p class="font-body text-body-md text-on-surface-variant">Lập phiếu cho một sạp, gồm nhiều sản phẩm từ nhiều nhà cung cấp. Tồn kho chỉ tăng khi hàng được nhận.</p></div>
            <RouterLink :to="{ name: 'ST-002' }" class="crm-purchases__button"><span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>Danh sách phiếu nhập</RouterLink>
        </div>
        <section class="purchase-form-card dash-reveal dash-delay-1" aria-label="Biểu mẫu tạo phiếu nhập">
            <header class="purchase-form-card__header"><div><span class="purchase-form-code">{{ code }}</span><span class="crm-purchases__badge crm-purchases__badge--new">Nháp - Chưa áp dụng</span></div><span class="purchase-form-hint"><span class="material-symbols-outlined" aria-hidden="true">info</span>Giá bán và giá vốn cập nhật sau khi nhận hàng</span></header>
            <form class="purchase-create-form" novalidate @submit.prevent="submit(true)">
                <p v-if="error" id="new-purchase-error" class="crm-purchase-visually-hidden">{{ error }}</p>
                <div class="purchase-form-meta">
                    <div class="purchase-field"><label for="new-site">Sạp nhận <span aria-hidden="true">*</span></label><UiSelect :floating="true" id="new-site" v-model="siteId" label="Sạp nhận" :options="purchaseSites" :invalid="errorField === 'new-site'" :described-by="error ? 'new-purchase-error' : undefined" search-placeholder="Tìm sạp hoặc khu…" placeholder="Chọn sạp nhận" /></div>
                    <div class="purchase-field purchase-field--date"><label for="new-date">Ngày giao <span aria-hidden="true">*</span></label><DateField id="new-date" v-model="date" label="Ngày giao" :invalid="errorField === 'new-date'" :described-by="error ? 'new-purchase-error' : undefined" /></div>
                </div>
                <div class="purchase-form-products">
                    <header class="crm-purchase-detail__table-heading"><div><h2 class="font-headline text-headline-md text-on-surface">Sản phẩm trong phiếu</h2><p class="font-body text-body-md text-on-surface-variant">Chọn nhà cung cấp riêng cho từng sản phẩm.</p></div><button id="new-add-line" type="button" class="crm-purchases__row-button" @click="addLine"><span class="material-symbols-outlined" aria-hidden="true">add</span>Thêm sản phẩm</button></header>
                    <div class="crm-purchases__table-scroll purchase-form-table-scroll" role="region" aria-label="Sản phẩm cần nhập, có thể cuộn ngang" tabindex="0">
                        <table class="crm-purchases__table purchase-form-table"><thead><tr><th scope="col">Tên sản phẩm <span aria-hidden="true">*</span></th><th scope="col" class="crm-purchases__numeric">Số lượng nhập (kg) <span aria-hidden="true">*</span></th><th scope="col">Nhà cung cấp <span aria-hidden="true">*</span></th><th scope="col" class="crm-purchases__numeric">Giá vốn</th><th scope="col" class="crm-purchases__numeric">Giá bán</th><th scope="col">Ghi chú</th><th scope="col" class="purchase-cell-center">Xóa</th></tr></thead>
                            <tbody><tr v-for="(line, index) in lines" :key="line.key">
                                <td><UiSelect :floating="true" :id="`new-product-${line.key}`" v-model="line.productId" :label="`Sản phẩm dòng ${index + 1}`" :options="productOptions" :invalid="errorField === `new-product-${line.key}`" :described-by="error ? 'new-purchase-error' : undefined" placeholder="Chọn sản phẩm" search-placeholder="Tìm tên hoặc mã sản phẩm…" /></td>
                                <td><input :id="`new-quantity-${line.key}`" v-model="line.quantity" class="purchase-form-input purchase-form-input--quantity" :aria-label="`Số lượng nhập dòng ${index + 1} (kg)`" :aria-invalid="errorField === `new-quantity-${line.key}` || undefined" :aria-describedby="error ? 'new-purchase-error' : undefined" type="text" inputmode="decimal" maxlength="13" placeholder="0,000" autocomplete="off" /></td>
                                <td><UiSelect :floating="true" :id="`new-supplier-${line.key}`" v-model="line.supplierId" :label="`Nhà cung cấp dòng ${index + 1}`" :options="purchaseSuppliers" :invalid="errorField === `new-supplier-${line.key}`" :described-by="error ? 'new-purchase-error' : undefined" placeholder="Chọn nhà cung cấp" search-placeholder="Tìm nhà cung cấp…" /></td>
                                <td><span class="purchase-price-empty" aria-label="Giá vốn để trống, cập nhật sau nhận hàng"></span></td><td><span class="purchase-price-empty" aria-label="Giá bán để trống, cập nhật sau nhận hàng"></span></td>
                                <td><input v-model="line.notes" class="purchase-form-input" :aria-label="`Ghi chú dòng ${index + 1}`" type="text" maxlength="1000" placeholder="Nhập ghi chú" /></td>
                                <td class="purchase-cell-center"><button type="button" class="purchase-delete-line" :aria-label="`Xóa sản phẩm dòng ${index + 1}`" @click="removeLine(line.key)"><span class="material-symbols-outlined" aria-hidden="true">delete</span></button></td>
                            </tr><tr v-if="!lines.length"><td colspan="7" class="crm-purchases__empty">Phiếu chưa có sản phẩm. Bấm Thêm sản phẩm để bắt đầu.</td></tr></tbody>
                        </table>
                    </div>
                </div>
                <div class="purchase-field"><label for="new-notes">Ghi chú cho thủ kho sạp</label><input id="new-notes" v-model="notes" class="purchase-form-input" type="text" maxlength="1000" placeholder="Ví dụ: Giờ giao hàng, cổng nhận hoặc lưu ý khi kiểm nhận" /></div>
                <footer class="purchase-form-footer"><p>Tổng dự kiến: <strong>{{ quantity(total) }} kg</strong><span> · {{ lines.length }} dòng sản phẩm</span></p><div><button type="button" class="crm-purchases__button" :disabled="saving" @click="submit(false)"><span class="material-symbols-outlined" aria-hidden="true">save</span>Lưu nháp</button><button type="submit" class="crm-purchases__button crm-purchases__button--primary" :disabled="saving"><span class="material-symbols-outlined" aria-hidden="true">send</span>Xem lại &amp; Phát hành</button></div></footer>
            </form>
        </section>
        <UiDialog :open="!!review" title="Xem lại phiếu nhập" @close="review = null">
            <template v-if="review"><p class="ui-dialog__message"><strong>{{ review.code }}</strong> · {{ review.siteLabel }}<br />Ngày giao {{ purchaseDateLabel(review.deliveryDate) }}</p><div class="purchase-review-lines"><article v-for="line in review.lines" :key="line.id"><div><strong>{{ line.productName }}</strong><small>{{ line.supplierName }}</small><small v-if="line.notes">{{ line.notes }}</small></div><b>{{ quantity(line.planned) }} kg</b></article></div><p class="purchase-review-total">Tổng dự kiến <strong>{{ quantity(purchaseTotals(review).planned) }} kg</strong></p><p v-if="review.notes" class="purchase-review-notes">Ghi chú: {{ review.notes }}</p><div class="crm-purchase-dialog-actions"><button type="button" class="crm-purchases__button" @click="review = null">Quay lại sửa</button><button type="button" class="crm-purchases__button crm-purchases__button--primary" :disabled="saving" @click="save(review)">Phát hành chờ sạp nhận</button></div></template>
        </UiDialog>
    </main>
</template>
