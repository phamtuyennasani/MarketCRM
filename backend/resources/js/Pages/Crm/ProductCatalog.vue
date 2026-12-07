<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue';
import StitchLayout from '../../Layouts/StitchLayout.vue';
import { ApiError, api, clearToast, message, notify, queryString } from '../../crm/api';
import { decimal, localDate, timestamp } from '../../crm/dashboard';
import { object } from '../../crm/types';
import { productCatalogStatuses, type ProductCatalogActive, type ProductCatalogData, type ProductCatalogFilters, type ProductCatalogRow } from '../../crm/product-catalog';
import '../../../css/stitch-product-catalog.css';

const props = defineProps<{
    user: { id?: string; name: string; username?: string | null };
    navigationKeys?: string[]; initialFilters?: Partial<ProductCatalogFilters>; canManage?: boolean; canManageProducts?: boolean;
}>();
const data = ref<ProductCatalogData | null>(null), loading = ref(true), failure = ref(''), exporting = ref(false);
const search = ref(props.initialFilters?.search ?? ''), active = ref<ProductCatalogActive>(props.initialFilters?.active ?? 'all'), page = ref(props.initialFilters?.page ?? 1);
const main = ref<HTMLElement>(), retryButton = ref<HTMLButtonElement>();
const failedImages = ref<Record<string, string>>({});
let request: AbortController | undefined, generation = 0, searchTimer: ReturnType<typeof setTimeout> | undefined;
let exportRequest: AbortController | undefined, exportGeneration = 0;
const rows = computed(() => data.value?.products.rows ?? []);
const canManage = computed(() => data.value?.capabilities.manage ?? props.canManageProducts ?? props.canManage ?? false);
const pagination = computed(() => data.value?.products.pagination ?? { page: page.value, last_page: 1, total: 0, per_page: 4 });
const range = computed(() => pagination.value.total ? `${(pagination.value.page - 1) * pagination.value.per_page + 1}–${Math.min(pagination.value.page * pagination.value.per_page, pagination.value.total)}` : '0');
const snapshotTitle = computed(() => data.value ? `${data.value.scope.label}. Cập nhật ${timestamp(data.value.captured_at)}. Các tổng áp dụng cho toàn danh mục, không thay đổi theo tìm kiếm hoặc trạng thái bên dưới.` : 'Các tổng áp dụng cho toàn danh mục trong phạm vi quyền.');
function unavailable() { return loading.value ? 'Đang tải số liệu…' : failure.value ? 'Chưa tải được số liệu' : 'Chưa đủ dữ liệu được phép hiển thị'; }
function quantityValue(value: string | null | undefined, available: boolean | undefined) { const number = available ? decimal(value, 3) : '—'; return number === '—' ? number : number + ' kg'; }
const kpis = computed(() => {
    const summary = data.value?.summary, semantics = data.value?.semantics;
    return [
        { label: 'Mặt hàng đang bán', value: summary?.active_products.available && summary.active_products.count !== null ? `${decimal(String(summary.active_products.count))} sản phẩm` : '—', caption: summary?.active_products.caption ?? unavailable(), tone: '', title: snapshotTitle.value },
        { label: 'Tổng đã nhập', value: quantityValue(summary?.received.qty, summary?.received.available), caption: summary?.received.caption ?? unavailable(), tone: 'received', title: semantics?.received },
        { label: 'Tổng đã bán', value: quantityValue(summary?.sold.qty, summary?.sold.available), caption: summary?.sold.caption ?? unavailable(), tone: 'sold', title: semantics?.sold },
        { label: 'Tổng hao hụt', value: quantityValue(summary?.waste.qty, summary?.waste.available), caption: summary?.waste.caption ?? unavailable(), tone: 'waste', title: semantics ? semantics.waste + ' ' + semantics.rate : undefined },
    ];
});
function failed(error: unknown) { return error instanceof TypeError ? 'Không thể kết nối. Vui lòng thử lại.' : message(error); }
function cancelExport() { exportRequest?.abort(); exportRequest = undefined; exportGeneration++; exporting.value = false; }
async function load() {
    clearTimeout(searchTimer); cancelExport(); clearToast(); request?.abort();
    const current = ++generation, controller = new AbortController(); request = controller;
    loading.value = true; failure.value = ''; data.value = null; failedImages.value = {};
    try {
        const payload = await api('/crm/products/data?' + queryString({ search: search.value, active: active.value, page: page.value }), { signal: controller.signal });
        if (current !== generation) return;
        const result = object(payload.data ?? payload) as unknown as ProductCatalogData;
        if (!result.summary || !Array.isArray(result.products?.rows) || !result.scope || !result.capabilities) throw new Error('Không đọc được danh mục sản phẩm. Vui lòng tải lại.');
        data.value = result; page.value = result.products.pagination.page;
    } catch (error) { if (current === generation && !controller.signal.aborted) failure.value = failed(error); }
    finally { if (current === generation) loading.value = false; }
}
function fromFirstPage() { page.value = 1; load(); }
function searchChanged() {
    clearTimeout(searchTimer); request?.abort(); generation++; cancelExport(); clearToast();
    page.value = 1; loading.value = true; failure.value = ''; data.value = null;
    searchTimer = setTimeout(load, 300);
}
async function pageTo(value: number) {
    if (loading.value || value < 1 || value > pagination.value.last_page) return;
    page.value = value; const work = load(), current = generation; await work;
    if (current !== generation) return; await nextTick(); if (failure.value) retryButton.value?.focus(); else main.value?.focus();
}
async function retry() { const work = load(), current = generation; await work; if (current !== generation) return; await nextTick(); if (failure.value) retryButton.value?.focus(); else main.value?.focus(); }
function openProduct(target: 'create' | 'manage' | ProductCatalogRow) {
    if (loading.value || failure.value || !data.value) return;
    if (target === 'create' && !data.value.capabilities.manage) return;
    if (typeof target === 'object' && !target.permissions.edit) return;
    router.visit('/crm/products/' + (typeof target === 'string' ? target : target.id));
}
function imageUrl(row: ProductCatalogRow) {
    if (!row.image_url || failedImages.value[row.id] === row.image_url) return '';
    try { const url = new URL(row.image_url, window.location.origin); return url.origin === window.location.origin && /^\/api\/office\/v1\/attachments\/[0-9a-f-]+$/i.test(url.pathname) ? url.href : ''; }
    catch { return ''; }
}
function imageFailed(row: ProductCatalogRow) { if (row.image_url) failedImages.value[row.id] = row.image_url; }
function quantityTitle(kind: 'received' | 'sold' | 'waste', available: boolean) { return available ? data.value?.semantics[kind] : 'Chưa có số lượng được phép hiển thị trong phạm vi này.'; }
async function exportCsv() {
    if (!data.value || loading.value || failure.value || exporting.value) return;
    const snapshot = data.value, current = ++exportGeneration, controller = new AbortController(); exportRequest = controller; exporting.value = true;
    try {
        const response = await fetch('/crm/products/export?' + queryString({ ...snapshot.filters, expected_source_fingerprint: snapshot.source_fingerprint }), { signal: controller.signal, credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
        if (current !== exportGeneration) return;
        if (!response.ok || response.redirected || !(response.headers.get('Content-Type') ?? '').includes('text/csv')) {
            const body = object(await response.json().catch(() => ({}))); if (current !== exportGeneration) return;
            if (response.status === 409) { failure.value = 'Danh mục hoặc số lượng đã thay đổi. Tải lại trước khi xuất CSV.'; clearToast(); await nextTick(); retryButton.value?.focus(); return; }
            if (!response.ok || response.redirected) throw new ApiError(response.redirected ? 401 : response.status, { ...body, message: 'Chưa thể xuất CSV. Vui lòng thử lại.' });
            throw new Error('Chưa thể xuất CSV. Vui lòng thử lại.');
        }
        const blob = await response.blob(); if (current !== exportGeneration || controller.signal.aborted) return;
        const url = URL.createObjectURL(blob);
        try { const link = document.createElement('a'); link.href = url; link.download = 'san-pham-' + localDate(snapshot.captured_at) + '.csv'; link.click(); }
        finally { URL.revokeObjectURL(url); }
        notify('Đã xuất CSV danh sách sản phẩm theo bộ lọc đang xem.', 'success');
    } catch (error) { if (current === exportGeneration && !controller.signal.aborted) notify(failed(error)); }
    finally { if (current === exportGeneration) { exporting.value = false; exportRequest = undefined; } }
}
onMounted(load);
onUnmounted(() => { clearTimeout(searchTimer); request?.abort(); generation++; cancelExport(); clearToast(); });
</script>

<template>
    <Head title="Quản lý sản phẩm" />
    <StitchLayout class="st-product-catalog" :user="user" active-key="products" :navigation-keys="navigationKeys ?? []" :loading="loading" :failure="failure" :exporting="exporting" :export-disabled="loading || !!failure || !data || exporting" main-id="st-products-main" @export="exportCsv">
        <main id="st-products-main" ref="main" class="st-main" tabindex="-1" :aria-busy="loading">
            <div class="st-page-heading"><div><h1>Quản lý sản phẩm</h1><p class="st-page-description">Danh mục sản phẩm, hình ảnh, trạng thái kinh doanh và tổng sản lượng đã nhập, đã bán, hao hụt. Giá vốn và giá bán dự kiến được gắn theo từng lô nhập.</p></div><button v-if="canManage" type="button" class="st-btn st-btn--primary st-product-add" :disabled="loading || !!failure" @click="openProduct('create')"><span class="st-icon" aria-hidden="true">add</span>Thêm sản phẩm</button></div>
            <section class="st-product-kpis" aria-label="Tổng hợp toàn danh mục sản phẩm" :title="snapshotTitle"><article v-for="item in kpis" :key="item.label" class="st-product-kpi" :title="item.title"><span class="st-product-kpi-label">{{ item.label }}</span><span class="st-product-kpi-value" :class="item.tone ? 'st-product-kpi-value--' + item.tone : undefined">{{ item.value }}</span><span class="st-product-kpi-caption">{{ item.caption }}</span></article></section>
            <div v-if="failure" class="st-notice" role="alert">{{ failure }} <button ref="retryButton" type="button" class="st-inline-link" @click="retry">Thử lại</button></div>
            <section class="st-product-list" aria-label="Danh sách sản phẩm"><div class="st-product-toolbar"><div class="st-product-filters"><label class="st-product-search"><span class="st-icon" aria-hidden="true">search</span><input v-model="search" type="search" maxlength="200" aria-label="Tìm tên sản phẩm hoặc mã hàng" placeholder="Tìm tên sản phẩm hoặc mã hàng..." @input="searchChanged" @keydown.enter.prevent="fromFirstPage" /></label><select v-model="active" class="st-product-status" aria-label="Lọc trạng thái kinh doanh sản phẩm" @change="fromFirstPage"><option v-for="option in productCatalogStatuses" :key="option.value" :value="option.value">{{ option.label }}</option></select></div><button type="button" class="st-btn st-product-detail" @click="openProduct('manage')"><span class="st-icon" aria-hidden="true">inventory_2</span>Chi tiết &amp; Form SP</button></div>
                <div class="st-product-table-wrap"><div class="st-product-table-scroll" tabindex="0" role="region" aria-label="Bảng sản phẩm và số lượng, có thể cuộn ngang"><table class="st-product-table"><colgroup><col style="width:242.4375px" /><col style="width:160.864594px" /><col style="width:139.208344px" /><col style="width:135.59375px" /><col style="width:121.958336px" /><col style="width:141.270844px" /></colgroup><thead><tr><th scope="col">Sản phẩm</th><th scope="col" :title="data?.semantics.received">Tổng đã nhập</th><th scope="col" :title="data?.semantics.sold">Tổng đã bán</th><th scope="col" :title="data?.semantics.waste">Tổng hao hụt</th><th scope="col">Trạng thái</th><th scope="col">Thao tác</th></tr></thead><tbody><tr v-for="row in rows" :key="row.id"><td><div class="st-product-identity"><div class="st-product-photo"><img v-if="imageUrl(row)" :src="imageUrl(row)" :alt="'Ảnh ' + row.name" width="40" height="40" @error="imageFailed(row)" /><span v-else class="st-icon" role="img" :aria-label="'Chưa có ảnh hiển thị cho ' + row.name">inventory_2</span></div><div><strong class="st-product-name">{{ row.name }}</strong><span class="st-product-code">{{ row.code }}</span></div></div></td><td class="st-product-quantity" :title="quantityTitle('received', row.availability.received)">{{ quantityValue(row.received_qty, row.availability.received) }}</td><td class="st-product-quantity st-product-quantity--sold" :title="quantityTitle('sold', row.availability.sold)">{{ quantityValue(row.sold_qty, row.availability.sold) }}</td><td class="st-product-quantity st-product-quantity--waste" :title="quantityTitle('waste', row.availability.waste)">{{ quantityValue(row.waste_qty, row.availability.waste) }}</td><td><span class="st-product-pill" :class="{ 'st-product-pill--active': row.is_active }">{{ row.is_active ? 'Đang bán' : 'Tạm ngưng' }}</span></td><td><button v-if="row.permissions.edit" type="button" class="st-btn st-product-edit" :disabled="!!failure" :aria-label="'Chỉnh sửa sản phẩm ' + row.name" @click="openProduct(row)">Chỉnh sửa</button><span v-else class="st-product-readonly">Chỉ đọc</span></td></tr><tr v-if="!rows.length"><td colspan="6" class="st-product-empty" role="status">{{ loading ? 'Đang tải sản phẩm…' : failure ? 'Chưa tải được danh sách sản phẩm.' : 'Không có sản phẩm phù hợp với bộ lọc.' }}</td></tr></tbody></table></div></div>
                <footer class="st-product-footer"><span>Hiển thị {{ range }} / {{ pagination.total }} sản phẩm</span><nav class="st-product-pagination" aria-label="Phân trang sản phẩm"><button type="button" class="st-btn st-btn--small st-product-page-button" :disabled="loading || pagination.page <= 1" @click="pageTo(pagination.page - 1)">Trước</button><button type="button" class="st-btn st-btn--small st-product-page-button" :disabled="loading || pagination.page >= pagination.last_page" @click="pageTo(pagination.page + 1)">Sau</button></nav></footer>
            </section>
        </main>
    </StitchLayout>
</template>
