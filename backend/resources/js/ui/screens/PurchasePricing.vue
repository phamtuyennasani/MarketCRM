<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import UiSelect from '../components/UiSelect.vue';
import UiDialog from '../components/UiDialog.vue';
import { purchaseSites, purchaseSuppliers } from '../fixtures/purchase-plans';
import { purchaseRecords, purchasePricingHistory, closePricesReview } from '../purchase-review';
import { purchasePricingLines, type PricingDraft } from '../purchase-pricing';
import { purchaseDateLabel } from '../purchase-plans';
import { priceLabel, quantityLabel } from '../purchase-flow';
import { purchasePriceInputIsValid, purchasePriceToDraft, purchasePriceToInput, purchasePriceHelp } from '../purchase-price-input';
import { notify } from '../state';

const route = useRoute();
const router = useRouter();
function queryValue(key: string, fallback = 'all') { return route.query[key] == null ? fallback : typeof route.query[key] === 'string' ? route.query[key] as string : ''; }
const tab = computed({ get: () => queryValue('tab', 'pending'), set: value => setFilter('tab', value) });
const site = computed({ get: () => queryValue('site'), set: value => setFilter('site', value) });
const supplier = computed({ get: () => queryValue('supplier'), set: value => setFilter('supplier', value) });
const missing = computed({ get: () => queryValue('missing'), set: value => setFilter('missing', value) });
function setFilter(key: string, value: string) {
    dismissReview();
    void router.push({ query: { ...route.query, [key]: value === (key === 'tab' ? 'pending' : 'all') ? undefined : value } });
}
const planFilter = computed(() => route.query.code == null ? '' : typeof route.query.code === 'string' ? route.query.code : 'Mã phiếu không hợp lệ');
const drafts = ref<Record<string, PricingDraft>>({}), selected = ref(new Set<string>()), errorKey = ref(''), errorField = ref(''), confirm = ref(false);
type ReviewLine = PricingDraft & { productName: string; supplierName: string; siteLabel: string; quantity: number };
const reviewLines = ref<ReviewLine[]>([]);
const rows = computed(() => purchasePricingLines(purchaseRecords.value));
const scoped = computed(() => rows.value.filter(row =>
    (!planFilter.value || row.plan.code === planFilter.value) && (site.value === 'all' || row.plan.siteId === site.value) && (supplier.value === 'all' || row.line.supplierId === supplier.value)));
const pending = computed(() => scoped.value.filter(row => !row.closed));
const closed = computed(() => scoped.value.filter(row => row.closed));
const visible = computed(() => tab.value === 'closed' ? closed.value : tab.value === 'pending' ? pending.value.filter(row =>
    missing.value === 'all' || missing.value === 'cost' && row.missingCost && !row.missingSale || missing.value === 'sale' && row.missingSale && !row.missingCost || missing.value === 'both' && row.missingCost && row.missingSale) : []);
const scopedHistory = computed(() => purchasePricingHistory.value.filter(event => scoped.value.some(row => row.plan.code === event.code && row.line.id === event.id)));
const allPlansLocation = computed(() => ({ name: 'ST-003', query: { ...route.query, code: undefined } }));
const chosen = computed(() => tab.value === 'pending' ? visible.value.filter(row => selected.value.has(row.key)) : []);
const allSelected = computed(() => visible.value.length > 0 && chosen.value.length === visible.value.length);
const summary = computed(() => ({ plans: new Set(visible.value.map(row => row.plan.code)).size, cost: visible.value.filter(row => row.missingCost).length, sale: visible.value.filter(row => row.missingSale).length }));
const siteOptions = [{ id: 'all', label: 'Tất cả sạp' }, ...purchaseSites];
const supplierOptions = [{ id: 'all', label: 'Tất cả nhà cung cấp' }, ...purchaseSuppliers];
const missingOptions = [{ id: 'all', label: 'Thiếu Vốn hoặc Bán / Chờ chốt' }, { id: 'cost', label: 'Chỉ thiếu Giá vốn' }, { id: 'sale', label: 'Chỉ thiếu Giá bán' }, { id: 'both', label: 'Thiếu cả Vốn & Bán' }];
function dismissReview() { confirm.value = false; reviewLines.value = []; }
watch([planFilter, tab, site, supplier, missing], dismissReview, { flush: 'sync' });
watch(rows, values => {
    for (const row of values) {
        const previous = drafts.value[row.key];
        if (!previous || previous.snapshot !== row.snapshot) drafts.value[row.key] = { code: row.plan.code, id: row.line.id, cost: purchasePriceToInput(row.line.costPrice), sale: purchasePriceToInput(row.line.salePrice), notes: '', snapshot: row.snapshot };
    }
    const keys = new Set(values.filter(row => !row.closed).map(row => row.key));
    selected.value = new Set([...selected.value].filter(key => keys.has(key)));
}, { immediate: true });
function toggle(key: string) { const next = new Set(selected.value); next.has(key) ? next.delete(key) : next.add(key); selected.value = next; }
function toggleAll() { const next = new Set(selected.value); for (const row of visible.value) allSelected.value ? next.delete(row.key) : next.add(row.key); selected.value = next; }
const inputId = (key: string, field: string) => `pricing-${encodeURIComponent(key)}-${field}`;
async function review() {
    errorKey.value = ''; errorField.value = '';
    for (const row of chosen.value) {
        const draft = drafts.value[row.key]!;
        const field = !draft.cost.trim() || !purchasePriceInputIsValid(draft.cost) ? 'cost' : !draft.sale.trim() || !purchasePriceInputIsValid(draft.sale) ? 'sale' : '';
        if (field) {
            errorKey.value = row.key; errorField.value = field;
            notify(`${row.line.productName}: vui lòng nhập giá ${field === 'cost' ? 'vốn' : 'bán'} hợp lệ trước khi chốt.`, 'error');
            await nextTick(); document.getElementById(inputId(row.key, field))?.focus(); return;
        }
    }
    if (!chosen.value.length) { notify('Vui lòng chọn dòng sản phẩm để chốt giá.', 'error'); return; }
    reviewLines.value = chosen.value.map(row => ({ ...drafts.value[row.key]!, cost: purchasePriceToDraft(drafts.value[row.key]!.cost), sale: purchasePriceToDraft(drafts.value[row.key]!.sale), productName: row.line.productName, supplierName: row.line.supplierName, siteLabel: row.plan.siteLabel, quantity: row.line.received! }));
    confirm.value = true;
}
function save() {
    if (!confirm.value || !reviewLines.value.length) return;
    try { const count = reviewLines.value.length; closePricesReview(reviewLines.value); dismissReview(); notify(`Đã chốt giá ${count} dòng trong phiên minh họa.`); }
    catch (error) { dismissReview(); notify(error instanceof Error ? error.message : 'Không thể chốt giá.', 'error'); }
}
const status = (row: typeof rows.value[number]) => row.closed ? 'Đã chốt đủ giá' : row.missingCost && row.missingSale ? 'Thiếu cả 2 giá' : row.missingCost ? 'Thiếu giá vốn' : row.missingSale ? 'Thiếu giá bán' : 'Chờ chốt giá';
const timeLabel = (value: string) => new Intl.DateTimeFormat('vi-VN', { timeZone: 'Asia/Bangkok', day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }).format(new Date(value));
</script>

<template>
    <main id="crm-main" tabindex="-1" class="flex-1 p-xl flex flex-col gap-lg ui-main purchase-workflow purchase-pricing">
        <div class="pw-heading dash-reveal"><div><h1>Chờ chốt giá phiếu nhập</h1><p>Gom nhanh các dòng sản phẩm từ những phiếu nhập còn thiếu Giá vốn hoặc Giá bán để Admin nhập và chốt hàng loạt một lần.</p></div><button type="button" class="pw-button pw-button--primary" :disabled="!chosen.length" @click="review"><span class="material-symbols-outlined" aria-hidden="true">check_circle</span>Lưu &amp; Chốt giá hàng loạt<template v-if="chosen.length"> ({{ chosen.length }})</template></button></div>
        <div class="pp-tabs dash-reveal" aria-label="Chế độ xem giá sản phẩm"><button v-for="item in ([['pending', 'Còn thiếu giá', pending.length], ['closed', 'Đã chốt gần đây', closed.length]] as const)" :key="item[0]" type="button" :aria-pressed="tab === item[0]" @click="tab = item[0]"><span>{{ item[1] }}</span><b :class="{ 'pp-count--pending': item[0] === 'pending' }">{{ item[2] }}</b></button></div>
        <div v-if="planFilter" class="pp-context"><span>Đang xem giá phiếu <strong>{{ planFilter }}</strong></span><RouterLink :to="allPlansLocation">Xem tất cả phiếu <span aria-hidden="true">→</span></RouterLink></div>
        <section class="pp-filters pw-card dash-reveal dash-delay-1" aria-label="Bộ lọc dòng sản phẩm chờ chốt giá"><div><UiSelect id="pricing-site" v-model="site" :options="siteOptions" label="Lọc theo sạp" floating /><UiSelect id="pricing-supplier" v-model="supplier" :options="supplierOptions" label="Lọc nhà cung cấp" floating /><UiSelect v-if="tab === 'pending'" id="pricing-missing" v-model="missing" :options="missingOptions" label="Lọc loại giá còn thiếu" floating /></div><p aria-live="polite">{{ visible.length }} dòng · {{ summary.plans }} phiếu<template v-if="tab === 'pending'"> ({{ summary.cost }} thiếu vốn, {{ summary.sale }} thiếu bán)</template></p></section>
        <p id="pricing-price-help" class="pw-demo-note">{{ purchasePriceHelp }}</p>
        <section class="pp-table-card dash-reveal dash-delay-2" aria-label="Danh sách giá sản phẩm"><div class="pw-table-scroll" role="region" aria-label="Bảng giá sản phẩm, có thể cuộn ngang" tabindex="0"><table class="pw-table pp-table"><colgroup><col class="pp-col-check" /><col class="pp-col-document" /><col class="pp-col-product" /><col class="pp-col-quantity" /><col class="pp-col-price" /><col class="pp-col-price" /><col class="pp-col-status" /><col class="pp-col-notes" /></colgroup><thead><tr><th scope="col"><input v-if="tab === 'pending'" type="checkbox" class="pw-checkbox" :checked="allSelected" :indeterminate="chosen.length > 0 && !allSelected" :disabled="!visible.length" aria-label="Chọn tất cả dòng đang hiển thị" @change="toggleAll" /><span v-else class="ui-sr-only">Đã chốt</span></th><th scope="col">Phiếu nhập &amp; Sạp</th><th scope="col">Sản phẩm &amp; NCC</th><th scope="col" class="pw-numeric">SL nhận</th><th scope="col" class="pw-numeric">Giá vốn (đ/kg)</th><th scope="col" class="pw-numeric">Giá bán (đ/kg)</th><th scope="col">Trạng thái cước</th><th scope="col">Ghi chú</th></tr></thead><tbody>
            <tr v-for="row in visible" :key="row.key"><td><input v-if="tab === 'pending'" type="checkbox" class="pw-checkbox" :checked="selected.has(row.key)" :aria-label="`Chọn ${row.line.productName} phiếu ${row.plan.code}`" @change="toggle(row.key)" /><span v-else class="material-symbols-outlined pw-green" aria-hidden="true">check_circle</span></td><td><RouterLink class="pp-document" :to="{ name: 'ST-010', params: { code: row.plan.code } }">{{ row.plan.code }}</RouterLink><small>{{ row.plan.siteLabel }} · {{ purchaseDateLabel(row.plan.deliveryDate) }}</small></td><th scope="row"><strong>{{ row.line.productName }}</strong><small>{{ row.line.supplierName }}</small></th><td class="pw-numeric">{{ quantityLabel(row.line.received!) }} kg</td>
                <template v-if="drafts[row.key] && tab === 'pending'"><td v-for="field in (['cost', 'sale'] as const)" :key="field" class="pw-numeric"><input :id="inputId(row.key, field)" v-model="drafts[row.key]![field]" class="pw-input pw-input--numeric" :class="{ 'pp-price--missing': field === 'cost' ? row.missingCost : row.missingSale }" type="text" inputmode="decimal" maxlength="23" aria-describedby="pricing-price-help" :title="purchasePriceHelp" :placeholder="field === 'cost' ? 'Nhập giá vốn' : 'Nhập giá bán'" :aria-label="`Giá ${field === 'cost' ? 'vốn' : 'bán'} ${row.line.productName} phiếu ${row.plan.code}`" :aria-invalid="errorKey === row.key && errorField === field || undefined" /></td></template><template v-else><td class="pw-numeric pw-green">{{ priceLabel(row.line.costPrice ?? null) }}</td><td class="pw-numeric pw-green">{{ priceLabel(row.line.salePrice ?? null) }}</td></template>
                <td><span class="pw-badge" :class="row.closed ? 'pw-badge--success' : row.missingCost && row.missingSale ? 'pw-badge--danger' : 'pw-badge--warning'">{{ status(row) }}</span></td><td><input v-if="drafts[row.key] && tab === 'pending'" v-model="drafts[row.key]!.notes" class="pw-input pp-note" type="text" maxlength="1000" placeholder="Ghi chú chốt giá…" :aria-label="`Ghi chú chốt giá ${row.line.productName} phiếu ${row.plan.code}`" /><span v-else>{{ purchasePricingHistory.find(event => event.code === row.plan.code && event.id === row.line.id)?.notes || '—' }}</span></td></tr>
            <tr v-if="!visible.length"><td colspan="8" class="pp-empty">{{ tab === 'closed' ? 'Chưa có dòng sản phẩm đã chốt trong phạm vi này.' : 'Không có dòng sản phẩm chờ chốt giá trong phạm vi này.' }}</td></tr>
        </tbody></table></div></section>
        <section class="pw-card pp-history dash-reveal dash-delay-3" aria-label="Lịch sử chốt giá phiếu nhập"><h2>Lịch sử chốt giá gần đây</h2><div class="pp-table-card pw-table-scroll" role="region" aria-label="Lịch sử chốt giá, có thể cuộn ngang" tabindex="0"><table class="pw-table"><thead><tr><th scope="col">Thời điểm &amp; Người chốt</th><th scope="col">Phiếu nhập · Sản phẩm</th><th scope="col">Giá đã chốt</th><th scope="col">Ghi chú</th></tr></thead><tbody><tr v-for="(event, index) in scopedHistory" :key="index"><td>{{ timeLabel(event.createdAt) }} · Chú Tư (Admin)</td><td><RouterLink :to="{ name: 'ST-010', params: { code: event.code } }">{{ event.code }}</RouterLink> · {{ event.productName }}</td><td class="pw-green">Giá vốn: {{ priceLabel(event.cost) }}/kg · Giá bán: {{ priceLabel(event.sale) }}/kg</td><td>{{ event.notes || '—' }}</td></tr><tr v-if="!scopedHistory.length"><td colspan="4" class="pp-empty">Chưa có lần chốt giá trong phạm vi đang xem.</td></tr></tbody></table></div></section>
        <p class="pw-demo-note">Phiên giao diện minh họa · Chưa ghi dữ liệu vào hệ thống.</p>
        <UiDialog :open="confirm" title="Xác nhận chốt giá hàng loạt" @close="dismissReview"><p class="ui-dialog__message">Chốt đủ giá vốn và giá bán cho <strong>{{ reviewLines.length }} dòng sản phẩm</strong> đang chọn. Số lượng và thông tin sản phẩm trên phiếu được giữ nguyên.</p><div class="pw-review-lines"><article v-for="line in reviewLines" :key="line.code + ':' + line.id"><div><strong>{{ line.productName }}</strong><small>{{ line.code }} · {{ line.siteLabel }}</small><small>{{ line.supplierName }} · {{ quantityLabel(line.quantity) }} kg</small><small v-if="line.notes">{{ line.notes }}</small></div><div class="pp-review-prices"><span>Vốn <b>{{ priceLabel(line.cost.replace(',', '.')) }}/kg</b></span><span>Bán <b>{{ priceLabel(line.sale.replace(',', '.')) }}/kg</b></span></div></article></div><div class="crm-purchase-dialog-actions"><button class="pw-button" type="button" @click="dismissReview">Quay lại</button><button class="pw-button pw-button--primary" type="button" :disabled="!reviewLines.length" @click="save">Xác nhận chốt giá</button></div></UiDialog>
    </main>
</template>
