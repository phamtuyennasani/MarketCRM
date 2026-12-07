<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue';
import StitchLayout from '../../Layouts/StitchLayout.vue';
import SearchSelect from '../../Components/Stitch/SearchSelect.vue';
import { ApiError, api, clearToast, message, notify, queryString } from '../../crm/api';
import { decimal, localDate, timestamp } from '../../crm/dashboard';
import { object, type Option } from '../../crm/types';
import type { InventoryStockData, InventoryStockFilters, InventoryStockLotRow, InventoryStockRow } from '../../crm/inventory-stock';
import '../../../css/stitch-inventory-stock.css';

const props = defineProps<{ user: { id?: string; name: string; username?: string | null }; navigationKeys?: string[]; initialFilters?: Partial<InventoryStockFilters>; canAdjustStock?: boolean; initialAttention?: 'SELLABLE' | 'HOLD' | null;
    linkedAdjustment?: { id: string; code: string; site_id: string; site: { name: string }; stock_event_id: string; posted_at: string;
        lines: { id: string; line_no: number; lot_code: string; product: { name: string }; condition: string; qty_before: string; qty_delta: string; qty_after: string }[] } | null }>();
const inertia = usePage();
const stockAdjustmentHref = computed(() => inertia.props.stockAdjustmentCreateUrl === '/crm/stock-adjustments/create' ? '/crm/stock-adjustments/create' : null);
const data = ref<InventoryStockData | null>(null), loading = ref(true), failure = ref(''), exporting = ref(false), selecting = ref(false);
const productId = ref(props.initialFilters?.product_id ?? ''), siteId = ref(props.initialFilters?.site_id ?? ''), page = ref(props.initialFilters?.page ?? 1);
const detailProductId = ref(props.initialFilters?.detail_product_id ?? ''), detailSiteId = ref(props.initialFilters?.detail_site_id ?? '');
const selectedProduct = ref<Option | null>(null), selectedSite = ref<Option | null>(null);
const main = ref<HTMLElement>(), detailHeading = ref<HTMLElement>(), sellableKpi = ref<HTMLElement>(), holdKpi = ref<HTMLElement>(), retryButton = ref<HTMLButtonElement>();
let request: AbortController | undefined, generation = 0, exportRequest: AbortController | undefined, exportGeneration = 0, mounted = false;
const rows = computed(() => data.value?.stocks.rows ?? []);
const detail = computed(() => loading.value || failure.value ? null : data.value?.detail ?? null);
const canAdjust = computed(() => stockAdjustmentHref.value !== null && (data.value?.capabilities.adjust ?? props.canAdjustStock ?? false));
const canAdjustDetail = computed(() => stockAdjustmentHref.value !== null && (detail.value?.permissions?.adjust ?? rows.value.find(row => row.product.id === detail.value?.product.id && row.site.id === detail.value?.site.id)?.permissions.adjust ?? false));
const pagination = computed(() => data.value?.stocks.pagination ?? { page: page.value, last_page: 1, total: 0, per_page: 4 });
const range = computed(() => pagination.value.total ? `${(pagination.value.page - 1) * pagination.value.per_page + 1}–${Math.min(pagination.value.page * pagination.value.per_page, pagination.value.total)}` : '0');
const snapshotTitle = computed(() => data.value ? `${data.value.scope.label}. Cập nhật ${timestamp(data.value.as_of)}. ${data.value.semantics.stock}` : 'Tồn kho hiện tại trong phạm vi sạp được phân quyền.');
function quantity(value: string | null | undefined) { return decimal(value, 3); }
function quantityWithUnit(value: string | null | undefined) { const number = quantity(value); return number === '—' ? number : number + ' kg'; }
function countLabel(value: number | undefined) { return value === undefined ? '—' : decimal(String(value)); }
function unavailable() { return loading.value ? 'Đang tải số liệu…' : failure.value ? 'Chưa tải được số liệu' : 'Chưa có dữ liệu tồn kho'; }
function failed(error: unknown) { return error instanceof TypeError ? 'Không thể kết nối. Vui lòng thử lại.' : message(error); }
function filters() { return { product_id: productId.value, site_id: siteId.value, page: page.value, detail_product_id: detailProductId.value, detail_site_id: detailSiteId.value }; }
function cancelExport() { exportRequest?.abort(); exportRequest = undefined; exportGeneration++; exporting.value = false; }
async function load(preserveList = false) {
    cancelExport(); request?.abort(); clearToast(); const current = ++generation, controller = new AbortController(); request = controller;
    loading.value = true; selecting.value = preserveList; failure.value = ''; if (!preserveList) data.value = null;
    try {
        const payload = await api('/crm/inventory/stitch-data?' + queryString(filters()), { signal: controller.signal });
        if (current !== generation) return;
        const result = object(payload.data ?? payload) as unknown as InventoryStockData;
        if (result.basis !== 'CURRENT_SITE_STOCK' || !result.summary || !result.scope || !result.filters || !result.capabilities || !Array.isArray(result.stocks?.rows) || !result.stocks.pagination || result.detail !== null && !Array.isArray(result.detail?.rows) || !result.semantics || typeof result.source_fingerprint !== 'string') throw new Error('Không đọc được tồn kho và chi tiết lô. Vui lòng tải lại.');
        data.value = result; page.value = result.stocks.pagination.page; selectedProduct.value = result.scope.selected_product; selectedSite.value = result.scope.selected_site;
        productId.value = result.filters.product_id ?? ''; siteId.value = result.filters.site_id ?? ''; detailProductId.value = result.detail?.product.id ?? ''; detailSiteId.value = result.detail?.site.id ?? '';
    } catch (error) { if (current === generation && !controller.signal.aborted) { data.value = null; failure.value = failed(error); } }
    finally { if (current === generation) { loading.value = false; selecting.value = false; } }
}
function resetDetail() { detailProductId.value = ''; detailSiteId.value = ''; }
function filterChanged() { page.value = 1; resetDetail(); load(); }
function productChosen(option: Option | null) { selectedProduct.value = option; filterChanged(); }
function siteChosen(option: Option | null) { selectedSite.value = option; filterChanged(); }
function isSelected(row: InventoryStockRow) { return row.product.id === detailProductId.value && row.site.id === detailSiteId.value; }
async function selectRow(row: InventoryStockRow) {
    if (loading.value && !selecting.value) return;
    detailProductId.value = row.product.id; detailSiteId.value = row.site.id; const work = load(true), current = generation; await work;
    if (current !== generation || !mounted) return; await nextTick(); if (failure.value) retryButton.value?.focus(); else detailHeading.value?.focus();
}
async function pageTo(value: number) {
    if (loading.value || value < 1 || value > pagination.value.last_page) return;
    page.value = value; resetDetail(); const work = load(), current = generation; await work;
    if (current !== generation || !mounted) return; await nextTick(); if (failure.value) retryButton.value?.focus(); else main.value?.focus();
}
async function retry() { resetDetail(); const work = load(), current = generation; await work; if (current !== generation || !mounted) return; await nextTick(); if (failure.value) retryButton.value?.focus(); else main.value?.focus(); }
function plannedHistory() { router.visit('/crm/stock-adjustments' + (siteId.value ? '?' + queryString({ site_id: siteId.value }) : '')); }
function openAdjustment() {
    if (!canAdjust.value || loading.value || failure.value || !stockAdjustmentHref.value) return;
    const params: Record<string, string> = {};
    if (siteId.value) params.site_id = siteId.value;
    if (productId.value) params.product_id = productId.value;
    router.visit(stockAdjustmentHref.value + (Object.keys(params).length ? '?' + queryString(params) : ''));
}
function lotAdjustmentHref(row?: InventoryStockLotRow) {
    if (!detail.value || !canAdjustDetail.value || !stockAdjustmentHref.value) return '';
    const params: Record<string, string> = { site_id: detail.value.site.id, product_id: detail.value.product.id };
    const selected = row ?? (detail.value.rows.length === 1 ? detail.value.rows[0] : undefined);
    if (selected) { params.lot_id = selected.lot.id; params.condition = selected.condition; }
    return stockAdjustmentHref.value + '?' + queryString(params);
}
function openDetailAdjustment() {
    const href = lotAdjustmentHref();
    if (href && !loading.value && !failure.value) router.visit(href);
}
function positiveQuantity(value: string) { return /^\d+(?:\.\d+)?$/.test(value) && /[1-9]/.test(value); }
function lotDate(row: InventoryStockLotRow) { return row.lot.origin_received_at ? localDate(row.lot.origin_received_at).split('-').reverse().join('/') : '—'; }
function lotDateTitle(row: InventoryStockLotRow) { return row.lot.origin_received_at ? `Ngày nhận gốc: ${timestamp(row.lot.origin_received_at)}` : `Chưa có thời điểm nhận gốc; thứ tự FIFO theo ${timestamp(row.lot.fifo_at)}${row.lot.fifo_date_estimated ? ' (mốc ước tính)' : ''}.`; }
function movementTitle(row: InventoryStockLotRow) { return row.latest_movement ? `${row.latest_movement.label} · ${timestamp(row.latest_movement.posted_at)} · Biến động: ${quantity(row.latest_movement.qty_delta)} kg` : 'Chưa xác minh được biến động gần nhất được phép hiển thị; số tồn lấy từ số dư kho hiện tại.'; }
function movementTime(value: string) { return timestamp(value).replace(/\/\d{4}\s+·\s+/, ' '); }
async function exportCsv() {
    if (!data.value || loading.value || failure.value || exporting.value) return;
    const snapshot = data.value, current = ++exportGeneration, controller = new AbortController(); exportRequest = controller; exporting.value = true;
    try {
        const response = await fetch('/crm/inventory/export?' + queryString({ product_id: snapshot.filters.product_id, site_id: snapshot.filters.site_id, expected_source_fingerprint: snapshot.source_fingerprint }), { signal: controller.signal, credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
        if (current !== exportGeneration) return;
        if (!response.ok || response.redirected || !(response.headers.get('Content-Type') ?? '').includes('text/csv')) {
            const body = object(await response.json().catch(() => ({}))); if (current !== exportGeneration) return;
            if (response.status === 409) { failure.value = 'Tồn kho hoặc quyền đã thay đổi. Tải lại trước khi xuất CSV.'; clearToast(); await nextTick(); retryButton.value?.focus(); return; }
            if (!response.ok || response.redirected) throw new ApiError(response.redirected ? 401 : response.status, body);
            throw new Error('Chưa thể xuất CSV. Vui lòng thử lại.');
        }
        const blob = await response.blob(); if (current !== exportGeneration || controller.signal.aborted) return;
        const url = URL.createObjectURL(blob);
        try { const link = document.createElement('a'); link.href = url; link.download = 'ton-kho-theo-sap-' + localDate(snapshot.as_of) + '.csv'; link.click(); } finally { URL.revokeObjectURL(url); }
        notify('Đã xuất CSV tồn kho trong phạm vi đang xem.', 'success');
    } catch (error) { if (current === exportGeneration && !controller.signal.aborted) notify(failed(error)); }
    finally { if (current === exportGeneration) { exporting.value = false; exportRequest = undefined; } }
}
onMounted(async () => {
    mounted = true; const work = load(), current = generation; await work;
    if (current === generation && mounted && !failure.value && data.value && props.initialAttention) { notify('Bảng thể hiện đầy đủ SELLABLE và HOLD trong phạm vi đã chọn.', 'success'); await nextTick(); (props.initialAttention === 'HOLD' ? holdKpi.value : sellableKpi.value)?.focus(); }
});
onUnmounted(() => { mounted = false; request?.abort(); generation++; cancelExport(); clearToast(); });
</script>

<template>
    <Head title="Tồn kho toàn chợ theo Sạp & Lô FIFO" />
    <StitchLayout class="st-inventory-stock" :user="user" :navigation-keys="navigationKeys ?? []" active-key="inventory" :loading="loading" :failure="failure" :exporting="exporting" :export-disabled="loading || !!failure || !data || exporting" main-id="st-stock-main" @export="exportCsv">
        <main id="st-stock-main" ref="main" class="st-main" tabindex="-1" :aria-busy="loading">
            <div class="st-page-heading"><div><h1>Tồn kho toàn chợ theo Sạp &amp; Lô FIFO</h1><p class="st-page-description">Theo dõi tồn kho độc lập tại từng sạp (một dòng sản phẩm + sạp), phân tách SELLABLE / HOLD và tra cứu chi tiết lô FIFO, sổ kho. Giá chỉ quản lý tại Lô nhập.</p></div><div class="st-stock-heading-actions"><button type="button" class="st-btn st-stock-history" @click="plannedHistory"><span class="st-icon" aria-hidden="true">history</span>Lịch sử điều chỉnh</button><button v-if="canAdjust" type="button" class="st-btn st-btn--primary st-stock-adjust" :disabled="loading || !!failure" @click="openAdjustment"><span class="st-icon" aria-hidden="true">tune</span><span>Điều chỉnh tồn Admin</span></button></div></div>
            <section class="st-stock-kpis" aria-label="Tổng hợp tồn kho theo phạm vi đã chọn" :title="snapshotTitle" aria-describedby="st-stock-basis">
                <article class="st-stock-kpi"><span class="st-stock-kpi-label">Tổng tồn toàn chợ</span><strong class="st-stock-kpi-value">{{ quantityWithUnit(data?.summary.qty) }}</strong><span class="st-stock-kpi-caption">{{ data ? `Đang nằm tại ${countLabel(data.summary.lot_count)} lô FIFO độc lập theo sạp` : unavailable() }}</span></article>
                <article ref="sellableKpi" class="st-stock-kpi" tabindex="-1"><span class="st-stock-kpi-label">Bán được (SELLABLE)</span><strong class="st-stock-kpi-value st-stock-kpi-value--sellable">{{ quantityWithUnit(data?.summary.sellable_qty) }}</strong><span class="st-stock-kpi-caption">Sẵn sàng xuất bán tại từng sạp riêng biệt</span></article>
                <article ref="holdKpi" class="st-stock-kpi" tabindex="-1"><span class="st-stock-kpi-label">Tạm giữ (HOLD)</span><strong class="st-stock-kpi-value st-stock-kpi-value--hold">{{ quantityWithUnit(data?.summary.hold_qty) }}</strong><span class="st-stock-kpi-caption">{{ data ? `${countLabel(data.summary.hold_lot_count)} lô chờ kiểm tra · Xử lý qua Điều chỉnh tồn` : unavailable() }}</span></article>
            </section>
            <div v-if="failure" class="st-notice" role="alert">{{ failure }} <button ref="retryButton" type="button" class="st-inline-link" @click="retry">Thử lại</button></div>
            <section v-if="linkedAdjustment" id="st-stock-linked-adjustment" class="st-stock-card st-stock-linked" aria-labelledby="st-stock-linked-title">
                <header class="st-stock-detail-heading"><h2 id="st-stock-linked-title">Sổ kho liên kết · {{ linkedAdjustment.code }}</h2><Link class="st-stock-detail-action" :href="'/crm/stock-adjustments?' + queryString({ site_id: linkedAdjustment.site_id, selected_id: linkedAdjustment.id })">Về chứng từ →</Link></header>
                <p class="st-stock-linked-caption">{{ linkedAdjustment.site.name }} · Ghi sổ {{ timestamp(linkedAdjustment.posted_at) }}. Số trước và sau tại thời điểm ghi chứng từ này.</p>
                <p class="st-stock-linked-event">Sự kiện kho: {{ linkedAdjustment.stock_event_id }}</p>
                <div class="st-stock-table-wrap"><div class="st-stock-table-scroll" tabindex="0" role="region" aria-label="Dòng sổ kho gốc của chứng từ điều chỉnh"><table class="st-stock-linked-table"><thead><tr><th scope="col">Lô &amp; Sản phẩm</th><th scope="col">Tình trạng</th><th scope="col" class="st-stock-number">Tồn trước</th><th scope="col" class="st-stock-number">Biến động</th><th scope="col" class="st-stock-number">Tồn sau</th></tr></thead><tbody><tr v-for="line in linkedAdjustment.lines" :key="line.id"><td><span class="st-stock-product-name">{{ line.product.name }}</span><br /><span class="st-stock-lot-code">{{ line.lot_code }}</span></td><td>{{ line.condition }}</td><td class="st-stock-number st-stock-quantity">{{ quantityWithUnit(line.qty_before) }}</td><td class="st-stock-number st-stock-quantity">{{ quantityWithUnit(line.qty_delta) }}</td><td class="st-stock-number st-stock-quantity">{{ quantityWithUnit(line.qty_after) }}</td></tr></tbody></table></div></div>
            </section>
            <p id="st-stock-basis" class="st-sr-only">{{ snapshotTitle }} {{ data?.semantics.lot_count }} {{ data?.semantics.detail }}</p>
            <section class="st-stock-card" aria-labelledby="st-stock-list-title">
                <header class="st-stock-list-heading"><h2 id="st-stock-list-title">Tồn kho theo Sản phẩm + Sạp</h2><div class="st-stock-filters"><SearchSelect id="st-stock-product" v-model="productId" class="st-stock-product-filter" label="sản phẩm" endpoint="/crm/inventory/stitch-products" placeholder="Tất cả sản phẩm" :initial="selectedProduct" allow-clear @chosen="productChosen" /><SearchSelect id="st-stock-site" v-model="siteId" class="st-stock-site-filter" label="sạp" endpoint="/crm/inventory/stitch-sites" placeholder="Tất cả sạp trong quyền" :initial="selectedSite" allow-clear @chosen="siteChosen" /></div></header>
                <div class="st-stock-table-wrap"><div class="st-stock-table-scroll" tabindex="0" role="region" aria-label="Bảng tồn theo sản phẩm và sạp, có thể cuộn ngang" aria-describedby="st-stock-basis"><table class="st-stock-table"><colgroup><col style="width:165.104172px" /><col style="width:130.510422px" /><col style="width:95.083336px" /><col style="width:131.03125px" /><col style="width:120.84375px" /><col style="width:151.916672px" /><col style="width:146.84375px" /></colgroup><thead><tr><th scope="col">Sản phẩm</th><th scope="col">Sạp</th><th scope="col" :title="data?.semantics.lot_count">Số lô tồn</th><th scope="col" class="st-stock-number">SELLABLE</th><th scope="col" class="st-stock-number">HOLD</th><th scope="col" class="st-stock-number">Tổng tồn tại sạp</th><th scope="col">Chi tiết</th></tr></thead><tbody><tr v-for="row in rows" :key="row.product.id + ':' + row.site.id" :class="{ 'is-selected': isSelected(row) }" @click="selectRow(row)"><td><span class="st-stock-product-name" :title="row.product.code">{{ row.product.name }}</span></td><td><span class="st-stock-site-name">{{ row.site.name }}</span></td><td><span class="st-stock-lot-count" :title="data?.semantics.lot_count">{{ countLabel(row.lot_count) }} lô</span></td><td class="st-stock-number"><span class="st-stock-quantity st-stock-quantity--sellable">{{ quantityWithUnit(row.sellable_qty) }}</span></td><td class="st-stock-number"><span class="st-stock-quantity" :class="positiveQuantity(row.hold_qty) ? 'st-stock-quantity--hold' : 'st-stock-quantity--zero'">{{ quantityWithUnit(row.hold_qty) }}</span></td><td class="st-stock-number"><span class="st-stock-quantity">{{ quantityWithUnit(row.qty) }}</span></td><td><button type="button" class="st-stock-detail-action" :disabled="loading && !selecting" :aria-pressed="isSelected(row)" :aria-label="`Xem lô FIFO và sổ kho của ${row.product.name} tại ${row.site.name}`" @click.stop="selectRow(row)">Xem lô &amp; sổ kho</button></td></tr><tr v-if="!rows.length"><td colspan="7" class="st-stock-empty" role="status">{{ loading ? 'Đang tải tồn kho…' : failure ? 'Chưa tải được tồn kho.' : 'Không có tồn kho phù hợp với sản phẩm và sạp đã chọn.' }}</td></tr></tbody></table></div></div>
                <footer class="st-stock-list-footer"><span>{{ data ? `Hiển thị ${range} / ${pagination.total} dòng tồn sản phẩm + sạp` : loading ? 'Đang tải các dòng tồn…' : 'Chưa có dữ liệu dòng tồn' }}</span><nav class="st-stock-pagination" aria-label="Phân trang tồn sản phẩm và sạp"><button type="button" class="st-btn st-btn--small" :disabled="loading || pagination.page <= 1" @click="pageTo(pagination.page - 1)">Trước</button><button type="button" class="st-btn st-btn--small" :disabled="loading || pagination.page >= pagination.last_page" @click="pageTo(pagination.page + 1)">Sau</button></nav></footer>
            </section>
            <section v-if="detail || loading || failure" class="st-stock-card" aria-labelledby="st-stock-detail-title" :aria-busy="loading">
                <header class="st-stock-detail-heading"><h2 id="st-stock-detail-title" ref="detailHeading" tabindex="-1">{{ detail ? `Chi tiết lô FIFO · ${detail.product.name} (${detail.site.name})` : 'Chi tiết lô FIFO' }}</h2><button v-if="detail && canAdjustDetail" type="button" class="st-stock-detail-action" :disabled="loading || !!failure" @click="openDetailAdjustment">Mở Điều chỉnh tồn cho lô này →</button></header>
                <div v-if="detail" class="st-stock-table-wrap"><div class="st-stock-table-scroll" tabindex="0" role="region" aria-label="Bảng lô FIFO của sản phẩm tại sạp đã chọn, có thể cuộn ngang" aria-describedby="st-stock-basis"><table class="st-stock-lots-table"><colgroup><col style="width:185.197922px" /><col style="width:133.46875px" /><col style="width:138.75px" /><col style="width:150.15625px" /><col style="width:333.760437px" /></colgroup><thead><tr><th scope="col">Mã lô FIFO</th><th scope="col">Ngày nhập</th><th scope="col">Trạng thái</th><th scope="col" class="st-stock-number">Tồn còn lại</th><th scope="col">Sổ kho gần nhất</th></tr></thead><tbody><tr v-for="row in detail.rows" :key="row.lot.id + ':' + row.condition"><td><Link v-if="canAdjustDetail && !loading && !failure" :href="lotAdjustmentHref(row)" class="st-stock-lot-code" :aria-label="`Mở Điều chỉnh tồn cho lô ${row.lot.lot_code}, ${row.condition}`">{{ row.lot.lot_code }}</Link><span v-else class="st-stock-lot-code">{{ row.lot.lot_code }}</span></td><td><span class="st-stock-lot-date" :title="lotDateTitle(row)">{{ lotDate(row) }}</span></td><td><span class="st-stock-condition" :class="'st-stock-condition--' + row.condition">{{ row.condition }}</span></td><td class="st-stock-number"><span class="st-stock-quantity" :class="row.condition === 'SELLABLE' ? 'st-stock-quantity--sellable' : 'st-stock-quantity--hold'">{{ quantityWithUnit(row.qty) }}</span></td><td><span class="st-stock-movement" :title="movementTitle(row)">{{ row.latest_movement ? `${row.latest_movement.label} · ${movementTime(row.latest_movement.posted_at)}` : '—' }}</span></td></tr><tr v-if="!detail.rows.length"><td colspan="5" class="st-stock-empty" role="status">Không còn lô có số dư dương trong chi tiết đã chọn.</td></tr></tbody></table></div></div>
                <p v-else class="st-stock-empty" role="status">{{ loading ? 'Đang tải chi tiết lô trong cùng mốc dữ liệu…' : 'Chưa tải được chi tiết lô. Tải lại trước khi tra cứu.' }}</p>
            </section>
        </main>
    </StitchLayout>
</template>
