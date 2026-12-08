<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import { RouterLink, useRouter } from 'vue-router';
import DateField from './DateField.vue';
import UiSelect from './UiSelect.vue';
import UiDialog from './UiDialog.vue';
import { purchaseSites } from '../fixtures/purchase-plans';
import { productSuppliers as purchaseSuppliers } from '../fixtures/products';
import { productRecords, productOptions, activeProductOptions } from '../product-review';
import { productImageUrl } from '../product-images';
import { buildPurchaseDraft, purchaseDateLabel, purchaseTotals, type PurchaseLineDraft, type PurchasePlan } from '../purchase-plans';
import { buildDirectReceipt, duplicateDelivery, priceLabel, quantityLabel } from '../purchase-flow';
import { createPurchaseReview, purchaseReceipts, purchaseRecords, readyPurchaseSites } from '../purchase-review';
import { purchasePriceInputIsValid, purchasePriceToDraft, purchasePriceHelp } from '../purchase-price-input';
import { notify } from '../state';
import { duplicatePurchaseReceiptLink } from '../purchase-receipt-context';

const props = defineProps<{ direct?: boolean }>();
const router = useRouter();
const reference = ref(''), siteId = ref(''), date = ref<Date | null>(null), notes = ref('');
type FormLine = PurchaseLineDraft & { key: number; cost: string; sale: string };
let sequence = 0;
const emptyLine = (): FormLine => ({ key: ++sequence, productId: '', supplierId: '', quantity: '', cost: '', sale: '', notes: '' });
const lines = ref<FormLine[]>([emptyLine()]);
const error = ref(''), errorField = ref(''), preview = ref<PurchasePlan | null>(null), saving = ref(false);
const dateValue = computed(() => date.value ? `${date.value.getFullYear()}-${String(date.value.getMonth() + 1).padStart(2, '0')}-${String(date.value.getDate()).padStart(2, '0')}` : '');
const title = computed(() => props.direct ? 'Nhập kho trực tiếp' : 'Lập kế hoạch nhập hàng mới');
const siteOptions = computed(() => purchaseSites.map(site => ({ ...site, disabled: !!props.direct && !readyPurchaseSites.includes(site.id), label: props.direct ? site.label + (site.id === '3' ? ' (Đang kiểm kê · Khóa)' : site.id === '4' ? ' (Chưa sẵn sàng · Khóa)' : ' (Sẵn sàng)') : site.label })));
const duplicate = computed(() => props.direct ? duplicateDelivery(purchaseRecords.value, purchaseReceipts.value, reference.value) : undefined);
const total = computed(() => lines.value.reduce((sum, line) => { const value = line.quantity.trim().replace(',', '.'); return sum + (/^\d{1,9}(?:\.\d{1,3})?$/.test(value) ? Math.round(Number(value) * 1000) : 0); }, 0));
const counts = computed(() => ({ products: new Set(lines.value.filter(line => line.productId).map(line => line.productId)).size, suppliers: new Set(lines.value.filter(line => line.supplierId).map(line => line.supplierId)).size }));
const imageFor = (id: string) => productImageUrl(productRecords.value.find(product => product.id === id)?.image ?? null);
function addLine() {
    if (lines.value.length >= 200) { notify('Mỗi phiếu tối đa 200 dòng sản phẩm.', 'error'); return; }
    const line = emptyLine(); lines.value.push(line); nextTick(() => document.getElementById(`doc-supplier-${line.key}`)?.focus());
}
function removeLine(key: number) {
    const index = lines.value.findIndex(line => line.key === key);
    lines.value = lines.value.filter(line => line.key !== key);
    nextTick(() => document.getElementById(lines.value.length ? `doc-supplier-${lines.value[Math.min(index, lines.value.length - 1)]!.key}` : 'doc-add')?.focus());
}
async function showError(value: unknown) {
    error.value = value instanceof Error ? value.message : 'Không thể lưu phiếu.';
    const index = Number(error.value.match(/^Dòng (\d+):/)?.[1]) - 1, line = lines.value[index];
    errorField.value = !reference.value.trim() || /Mã phiếu|Mã lần giao|mã lần giao/.test(error.value) ? 'doc-reference' : !siteId.value || /Sạp|sạp/.test(error.value) ? 'doc-site' : !dateValue.value ? 'doc-date' : line ? `doc-${!line.productId ? 'product' : !line.supplierId ? 'supplier' : !purchasePriceInputIsValid(line.cost) ? 'cost' : !purchasePriceInputIsValid(line.sale) ? 'sale' : 'quantity'}-${line.key}` : 'doc-add';
    notify(error.value, 'error'); await nextTick(); document.getElementById(errorField.value)?.focus();
}
function prepare(status: 'draft' | 'waiting') {
    if (!reference.value.trim()) throw new Error(props.direct ? 'Vui lòng nhập mã lần giao.' : 'Vui lòng nhập mã phiếu / mã lần giao.');
    if (!props.direct && reference.value.split('·').length > 2) throw new Error('Mã phiếu / mã lần giao chỉ gồm tối đa hai mã, ngăn cách bằng dấu ·.');
    const [code, deliveryRef] = reference.value.split('·').map(value => value.trim());
    const draft = { siteId: siteId.value, deliveryDate: dateValue.value, notes: notes.value, lines: lines.value.map((line, index) => {
        try { return { ...line, cost: purchasePriceToDraft(line.cost), sale: purchasePriceToDraft(line.sale) }; }
        catch (value) { throw new Error(`Dòng ${index + 1}: ${value instanceof Error ? value.message : 'Giá không hợp lệ.'}`); }
    }), code, deliveryRef };
    return props.direct ? buildDirectReceipt(purchaseRecords.value, purchaseReceipts.value, { ...draft, deliveryRef: reference.value.trim() }, purchaseSites, activeProductOptions.value, purchaseSuppliers, readyPurchaseSites) : buildPurchaseDraft(purchaseRecords.value, draft, purchaseSites, activeProductOptions.value, purchaseSuppliers, status);
}
async function submit(publish: boolean) {
    if (saving.value || duplicate.value) return;
    try { const plan = prepare(publish ? 'waiting' : 'draft'); error.value = ''; errorField.value = ''; if (publish || props.direct) preview.value = plan; else await save(plan); }
    catch (value) { await showError(value); }
}
async function save(plan: PurchasePlan) {
    if (saving.value) return;
    saving.value = true;
    try {
        createPurchaseReview(plan); preview.value = null;
        await router.push({ name: 'ST-010', params: { code: plan.code } });
        notify(props.direct ? 'Đã xác nhận nhập trực tiếp trong phiên mô phỏng.' : plan.status === 'draft' ? 'Đã lưu phiếu nháp trong phiên mô phỏng.' : 'Đã phát hành phiếu chờ nhận trong phiên mô phỏng.');
    } catch (value) { preview.value = null; await showError(value); }
    finally { saving.value = false; }
}
</script>

<template>
    <main id="crm-main" tabindex="-1" class="flex-1 p-xl flex flex-col gap-lg ui-main purchase-workflow">
        <div class="pw-heading dash-reveal">
            <div><h1>{{ title }}</h1><p>{{ direct ? 'Nhập thẳng hàng vào kho của sạp nhận và sinh lô FIFO mà không yêu cầu sạp phải mở ca làm việc.' : 'Kế hoạch nháp chưa làm tăng tồn kho. Tồn kho chỉ tăng khi sạp kiểm nhận thực tế hoặc khi Admin xác nhận Nhập kho trực tiếp.' }}</p></div>
            <div class="pw-heading-actions"><RouterLink :to="{ name: 'ST-002' }" class="pw-button"><span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>Danh sách phiếu nhập</RouterLink><span v-if="direct" class="pw-badge pw-badge--info">Không yêu cầu ca nhân viên</span><RouterLink v-else :to="{ name: 'ST-011' }" class="pw-button"><span class="material-symbols-outlined" aria-hidden="true">add_business</span>Chuyển sang Nhập kho trực tiếp</RouterLink></div>
        </div>
        <div v-if="duplicate" id="doc-duplicate" class="pw-alert pw-alert--warning dash-reveal" role="status"><div><span class="material-symbols-outlined" aria-hidden="true">warning</span><p>Mã lần giao <strong>{{ reference.toUpperCase() }}</strong> đã được nhận trên phiếu <strong>{{ duplicate }}</strong>. Mở phiếu để đối chiếu hoặc đổi sang mã lần giao mới.</p></div><RouterLink :to="duplicatePurchaseReceiptLink(duplicate, reference, purchaseReceipts)" class="pw-button"><span class="material-symbols-outlined" aria-hidden="true">open_in_new</span>Mở phiếu đã nhận</RouterLink></div>
        <section class="pw-card pw-editor dash-reveal dash-delay-1" :aria-label="direct ? 'Biểu mẫu nhập kho trực tiếp' : 'Biểu mẫu lập kế hoạch nhập'">
            <header v-if="!direct" class="pw-editor-header"><strong>{{ reference.split('·')[0]?.trim() || 'Phiếu nhập mới' }}</strong><span class="pw-badge">Kế hoạch nháp</span></header>
            <form novalidate @submit.prevent="submit(true)">
                <p v-if="error" id="doc-error" class="ui-sr-only">{{ error }}</p>
                <div class="pw-meta pw-meta--three">
                    <div class="pw-field"><label for="doc-reference">{{ direct ? 'Mã lần giao' : 'Mã phiếu / Mã lần giao' }} <span aria-hidden="true">*</span></label><input id="doc-reference" v-model="reference" class="pw-input" type="text" maxlength="163" :placeholder="direct ? 'VD: LG-0812-A1' : 'VD: KH-0812-01 · LG-0812-A1'" :aria-invalid="!!duplicate || errorField === 'doc-reference' || undefined" :aria-describedby="duplicate ? 'doc-duplicate' : error ? 'doc-error' : undefined" autocomplete="off" /><small v-if="duplicate" class="pw-red">Trùng mã lần giao đã ghi nhận</small></div>
                    <div class="pw-field"><label for="doc-site">Sạp nhận{{ direct ? ' (Sẵn sàng & không kiểm kê)' : '' }} <span aria-hidden="true">*</span></label><UiSelect :floating="true" id="doc-site" v-model="siteId" label="Sạp nhận" :options="siteOptions" :invalid="errorField === 'doc-site'" :described-by="error ? 'doc-error' : undefined" placeholder="Chọn sạp nhận" search-placeholder="Tìm sạp hoặc khu…" /></div>
                    <div class="pw-field"><label for="doc-date">Ngày giao{{ direct ? ' (tham chiếu)' : '' }} <span aria-hidden="true">*</span></label><DateField id="doc-date" v-model="date" label="Ngày giao" :invalid="errorField === 'doc-date'" :described-by="error ? 'doc-error' : undefined" /><small v-if="direct">Thời điểm vào kho &amp; FIFO tính lúc xác nhận.</small></div>
                </div>
                <div class="pw-products-heading"><div><h2>{{ direct ? 'Danh sách sản phẩm nhập trực tiếp' : 'Danh sách sản phẩm trong phiếu' }}</h2><p>Giá vốn và giá bán có thể để trống khi tạo phiếu để nhập bổ sung sau.</p><p id="doc-price-help">{{ purchasePriceHelp }}</p></div><button id="doc-add" type="button" class="pw-button pw-button--small" @click="addLine"><span class="material-symbols-outlined" aria-hidden="true">add</span>{{ direct ? 'Thêm dòng sản phẩm' : 'Thêm sản phẩm' }}</button></div>
                <div class="pw-table-scroll" role="region" aria-label="Danh sách sản phẩm, có thể cuộn ngang" tabindex="0">
                    <table class="pw-table pw-editor-table"><thead><tr><th scope="col">Nhà cung cấp *</th><th scope="col">Sản phẩm *</th><th scope="col" class="pw-numeric">Số lượng giao (kg) *</th><th scope="col" class="pw-numeric">Giá vốn</th><th scope="col" class="pw-numeric">Giá bán</th><th scope="col">Ghi chú</th><th scope="col" class="pw-center">Xóa</th></tr></thead>
                        <tbody><tr v-for="(line, index) in lines" :key="line.key">
                            <td><UiSelect :floating="true" :id="`doc-supplier-${line.key}`" v-model="line.supplierId" :label="`Nhà cung cấp dòng ${index + 1}`" :options="purchaseSuppliers" :invalid="errorField === `doc-supplier-${line.key}`" :described-by="error ? 'doc-error' : undefined" placeholder="Chọn nhà cung cấp" /></td>
                            <td><div class="pw-product-picker"><img v-if="direct && imageFor(line.productId)" :src="imageFor(line.productId)" alt="" width="32" height="32" /><UiSelect :floating="true" :id="`doc-product-${line.key}`" v-model="line.productId" :label="`Sản phẩm dòng ${index + 1}`" :options="productOptions" :invalid="errorField === `doc-product-${line.key}`" :described-by="error ? 'doc-error' : undefined" placeholder="Chọn sản phẩm" search-placeholder="Tìm sản phẩm hoặc mã…" /></div></td>
                            <td><input :id="`doc-quantity-${line.key}`" v-model="line.quantity" class="pw-input pw-input--numeric" type="text" inputmode="decimal" maxlength="13" :aria-label="`Số lượng giao dòng ${index + 1} (kg)`" :aria-invalid="errorField === `doc-quantity-${line.key}` || undefined" :aria-describedby="error ? 'doc-error' : undefined" placeholder="0" /></td>
                            <td><input :id="`doc-cost-${line.key}`" v-model="line.cost" class="pw-input pw-input--numeric" type="text" inputmode="decimal" maxlength="23" :aria-label="`Giá vốn dòng ${index + 1}`" :title="purchasePriceHelp" :aria-invalid="errorField === `doc-cost-${line.key}` || undefined" :aria-describedby="error ? 'doc-error doc-price-help' : 'doc-price-help'" /></td>
                            <td><input :id="`doc-sale-${line.key}`" v-model="line.sale" class="pw-input pw-input--numeric" type="text" inputmode="decimal" maxlength="23" :aria-label="`Giá bán dòng ${index + 1}`" :title="purchasePriceHelp" :aria-invalid="errorField === `doc-sale-${line.key}` || undefined" :aria-describedby="error ? 'doc-error doc-price-help' : 'doc-price-help'" /></td>
                            <td><input v-model="line.notes" class="pw-input" type="text" maxlength="1000" :aria-label="`Ghi chú dòng ${index + 1}`" placeholder="Ghi chú dòng…" /></td>
                            <td class="pw-center"><button type="button" class="pw-delete" :aria-label="`Xóa sản phẩm dòng ${index + 1}`" @click="removeLine(line.key)"><span class="material-symbols-outlined" aria-hidden="true">delete</span></button></td>
                        </tr><tr v-if="!lines.length"><td colspan="7" class="pw-empty">Phiếu chưa có sản phẩm. Bấm Thêm sản phẩm để bắt đầu.</td></tr></tbody>
                    </table>
                </div>
                <div v-if="direct" class="pw-field"><label for="doc-notes">Ghi chú nhập kho</label><input id="doc-notes" v-model="notes" class="pw-input" type="text" maxlength="1000" placeholder="Ghi chú kiểm nhận hoặc yêu cầu bảo quản…" /></div>
                <footer class="pw-form-footer" :class="{ 'pw-form-footer--blocked': duplicate }"><p v-if="duplicate"><strong>Đang tạm khóa xác nhận do trùng mã lần giao</strong><small>Đổi sang mã lần giao mới để xem lại và xác nhận.</small></p><p v-else>Tổng giao{{ direct ? '' : ' dự kiến' }}: <strong>{{ quantityLabel(total) }} kg</strong> ({{ counts.products }} sản phẩm · {{ counts.suppliers }} NCC)</p><div><button v-if="!direct" type="button" class="pw-button" :disabled="saving" @click="submit(false)"><span class="material-symbols-outlined" aria-hidden="true">save</span>Lưu kế hoạch nháp</button><button type="submit" class="pw-button pw-button--primary" :disabled="saving || !!duplicate"><span class="material-symbols-outlined" aria-hidden="true">{{ duplicate ? 'block' : direct ? 'check_circle' : 'send' }}</span>{{ direct ? 'Xác nhận & Ghi sổ ngay' : 'Xem lại & Phát hành chờ sạp nhận' }}</button></div></footer>
            </form>
        </section>
        <p class="pw-demo-note">Phiên giao diện minh họa · Chưa ghi dữ liệu vào hệ thống.</p>
        <UiDialog :open="!!preview" :title="direct ? 'Xem lại nhập kho trực tiếp' : 'Xem lại & Phát hành phiếu nhập'" @close="preview = null">
            <template v-if="preview"><p class="ui-dialog__message"><strong>{{ preview.code }}</strong> · {{ preview.siteLabel }}<br />Ngày giao {{ purchaseDateLabel(preview.deliveryDate) }}<template v-if="preview.deliveryRef"><br />Mã lần giao {{ preview.deliveryRef }}</template></p><div class="pw-review-lines"><article v-for="line in preview.lines" :key="line.id"><div><strong>{{ line.productName }}</strong><small>{{ line.supplierName }}</small><small>Vốn: {{ priceLabel(line.costPrice) }} · Bán: {{ priceLabel(line.salePrice) }}</small><small v-if="line.notes">{{ line.notes }}</small></div><b>{{ quantityLabel(line.planned) }} kg</b></article></div><p class="pw-review-total">Tổng giao <strong>{{ quantityLabel(purchaseTotals(preview).planned) }} kg</strong></p><div class="crm-purchase-dialog-actions"><button type="button" class="pw-button" @click="preview = null">Quay lại sửa</button><button type="button" class="pw-button pw-button--primary" :disabled="saving" @click="save(preview)">{{ direct ? 'Xác nhận nhập trực tiếp' : 'Phát hành chờ sạp nhận' }}</button></div></template>
        </UiDialog>
    </main>
</template>
