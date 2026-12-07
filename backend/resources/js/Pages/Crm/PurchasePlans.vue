<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue';
import StitchLayout from '../../Layouts/StitchLayout.vue';
import SearchSelect from '../../Components/Stitch/SearchSelect.vue';
import { ApiError, api, clearToast, message, notify, queryString } from '../../crm/api';
import { object } from '../../crm/types';
import { decimal, localDate, quantity, timestamp, type DashboardOption } from '../../crm/dashboard';
import { purchasingStatuses, type PurchasingData, type PurchasingFilters, type PurchasingRow, type PurchasingStatus } from '../../crm/purchasing';
import '../../../css/stitch-purchasing.css';
const directPage = usePage();
const directReceiptHref = computed(() => directPage.props.directReceiptCreateUrl === '/crm/goods-receipts/create' ? '/crm/goods-receipts/create' : null);

const props = defineProps<{
    user: { name: string; username?: string | null };
    initialFilters?: Partial<PurchasingFilters>; initialSiteOption?: DashboardOption | null;
    navigationKeys?: string[]; siteCount?: number;
    canCreatePlan?: boolean; canCreateDirectReceipt?: boolean;
}>();
const data = ref<PurchasingData | null>(null), loading = ref(true), failure = ref(''), exporting = ref(false);
const search = ref(props.initialFilters?.search ?? ''), siteId = ref(props.initialFilters?.site_id ?? '');
const status = ref<PurchasingStatus>(props.initialFilters?.status ?? 'ALL'), page = ref(props.initialFilters?.page ?? 1);
const selectedSite = ref(props.initialSiteOption ?? null), main = ref<HTMLElement>(), retryButton = ref<HTMLButtonElement>();
let request: AbortController | undefined, generation = 0, searchTimer: ReturnType<typeof setTimeout> | undefined;
let exportRequest: AbortController | undefined, exportGeneration = 0;
const pagination = computed(() => data.value?.records.pagination ?? { page: page.value, last_page: 1, total: 0, per_page: 4 });
const range = computed(() => pagination.value.total ? `${(pagination.value.page - 1) * 4 + 1}–${Math.min(pagination.value.page * 4, pagination.value.total)}` : '0');
const count = computed(() => data.value?.records.data.length ?? 0);
const snapshotTitle = computed(() => data.value ? `Dữ liệu hiện tại, cập nhật ${timestamp(data.value.captured_at)}. CSV gồm trang đang xem và các tổng theo bộ lọc.` : 'Dữ liệu hiện tại theo phạm vi quyền và bộ lọc.');
const scopeNotice = computed(() => data.value && !data.value.scope.receipts_available
    ? 'Bạn đang xem kế hoạch trong quyền. Một số sạp chưa có quyền xem phiếu nhập; tổng phiếu xác nhận và chi tiết lần giao chưa khả dụng đầy đủ.' : '');
const kpis = computed(() => {
    const summary = data.value?.summary, confirmed = summary?.confirmed, shortage = summary?.shortages;
    const receiptParts = confirmed?.available
        ? [`${confirmed.field_count ?? 0} sạp nhận`, `${confirmed.office_direct_count ?? 0} Admin nhập trực tiếp`, ...((confirmed.office_plan_count ?? 0) > 0 ? [`${confirmed.office_plan_count} Admin nhận kế hoạch`] : [])].join(' + ')
        : unavailable(true);
    return [
        { label: 'Kế hoạch nháp', value: metricCount(summary?.drafts, 'nháp'), caption: summary?.drafts.available ? 'Chưa phát hành · Chưa tăng tồn' : unavailable(), tone: '' },
        { label: 'Chờ sạp nhận', value: metricCount(summary?.waiting, 'phiếu'), caption: summary?.waiting.available ? `Dự kiến ${quantity(summary.waiting.planned_qty)}` : unavailable(), tone: 'waiting' },
        { label: 'Đã xác nhận tăng tồn', value: metricCount(confirmed, 'phiếu'), caption: receiptParts, tone: 'confirmed' },
        { label: 'Nhận thiếu cần đóng', value: metricCount(shortage, 'phiếu'), caption: shortage?.available ? shortage.preview ? `${shortage.preview.code} thiếu ${quantity(shortage.preview.remaining_qty)}` : 'Không có phiếu nhận thiếu cần đóng' : unavailable(), tone: 'short' },
    ];
});
function unavailable(receipts = false) {
    if (loading.value) return 'Đang tải số liệu…';
    if (failure.value) return 'Chưa tải được số liệu';
    return receipts && data.value && !data.value.scope.receipts_available ? 'Chưa đủ quyền xem phiếu nhập' : 'Chưa đủ bằng chứng phiếu nhập';
}
function metricCount(value: { available: boolean; count: number | null } | undefined, unit: string) { return value?.available && value.count != null ? `${value.count} ${unit}` : '—'; }
function failed(error: unknown) { return error instanceof TypeError ? 'Không thể kết nối. Vui lòng thử lại.' : message(error); }
function cancelExport() { exportRequest?.abort(); exportRequest = undefined; exportGeneration++; exporting.value = false; }
async function load() {
    clearTimeout(searchTimer); cancelExport(); clearToast();
    request?.abort(); const current = ++generation, controller = new AbortController(); request = controller;
    loading.value = true; failure.value = ''; data.value = null;
    try {
        const payload = await api(`/crm/purchase-plans/data?${queryString({ search: search.value, site_id: siteId.value, status: status.value, page: page.value })}`, { signal: controller.signal });
        if (current !== generation) return;
        const result = object(payload.data ?? payload) as unknown as PurchasingData;
        if (!result.summary || !Array.isArray(result.records?.data)) throw new Error('Không đọc được danh sách phiếu nhập. Vui lòng tải lại.');
        data.value = result; selectedSite.value = result.selected_site; page.value = result.records.pagination.page;
    } catch (error) {
        if (current !== generation || controller.signal.aborted) return;
        failure.value = failed(error);
    } finally { if (current === generation) loading.value = false; }
}
function fromFirstPage() { page.value = 1; load(); }
function searchChanged() {
    clearTimeout(searchTimer); request?.abort(); generation++; cancelExport(); clearToast();
    page.value = 1; loading.value = true; failure.value = ''; data.value = null;
    searchTimer = setTimeout(load, 250);
}
function siteChosen(option: DashboardOption | null) { selectedSite.value = option; fromFirstPage(); }
function pageTo(value: number) { page.value = value; load(); }
async function retry() {
    const pending = load(), current = generation;
    await pending; if (current !== generation) return;
    await nextTick(); if (failure.value) retryButton.value?.focus(); else main.value?.focus();
}
function planned(label: string) { notify(`Màn ${label} đang được hoàn thiện theo thiết kế Stitch.`, 'success'); }
function delivery(row: PurchasingRow) {
    if (row.raw_status === 'DRAFT') {
        const date = row.expected_date?.slice(0, 10).split('-');
        return `Kế hoạch nháp${date?.length === 3 ? ` · ${date[2]}/${date[1]}` : ''}`;
    }
    if (row.delivery_refs.length) return `Lần giao: ${row.delivery_refs.join(', ')}`;
    return row.kind === 'DIRECT_RECEIPT' ? 'Admin nhập trực tiếp' : 'Kế hoạch nhập hàng';
}
function rowQuantities(row: PurchasingRow) { return `${decimal(row.planned_qty, 3)} / ${row.raw_status === 'DRAFT' ? '—' : `${decimal(row.received_qty, 3)} kg`}`; }
function rowTone(row: PurchasingRow) {
    if (!row.quantities_available || row.raw_status === 'CLOSED_SHORT') return '';
    return row.display_status === 'WAITING' ? 'waiting' : row.display_status === 'CONFIRMED' ? 'confirmed' : row.display_status === 'SHORT' ? 'short' : '';
}
function rowAction(row: PurchasingRow) {
    if (row.raw_status === 'DRAFT' && (row.permissions.edit || row.permissions.publish)) return 'Sửa / Phát hành';
    if (row.shortage_open && row.permissions.close_short) return 'Đóng thiếu';
    return 'Xem chi tiết';
}
function openRow(row: PurchasingRow) {
    if (row.raw_status === 'DRAFT' && (row.permissions.edit || row.permissions.publish)) { planned('Tạo phiếu nhập dự kiến'); return; }
    const prefix = row.kind === 'PLAN' ? '/crm/purchase-plans/' : '/crm/goods-receipts/';
    if (row.detail_url === prefix + row.id && /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/.test(row.id)) router.visit(row.detail_url);
}
async function exportCsv() {
    if (!data.value || exporting.value || loading.value || failure.value) return;
    const snapshot = data.value, current = ++exportGeneration, controller = new AbortController();
    exportRequest = controller; exporting.value = true;
    try {
        const response = await fetch(`/crm/purchase-plans/export?${queryString({ ...snapshot.filters, expected_source_fingerprint: snapshot.source_fingerprint })}`, { signal: controller.signal, credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
        if (current !== exportGeneration) return;
        if (!response.ok || response.redirected || !(response.headers.get('Content-Type') ?? '').includes('text/csv')) {
            const body = object(await response.json().catch(() => ({})));
            if (current !== exportGeneration) return;
            if (response.status === 409) { failure.value = 'Danh sách đã thay đổi. Tải lại trước khi xuất CSV.'; clearToast(); await nextTick(); retryButton.value?.focus(); return; }
            if (!response.ok || response.redirected) throw new ApiError(response.redirected ? 401 : response.status, { ...body, message: 'Chưa thể xuất CSV. Vui lòng thử lại.' });
            throw new Error('Chưa thể xuất CSV. Vui lòng thử lại.');
        }
        const blob = await response.blob();
        if (current !== exportGeneration || controller.signal.aborted) return;
        const url = URL.createObjectURL(blob);
        try { const link = document.createElement('a'); link.href = url; link.download = `ke-hoach-phieu-nhap-${localDate(snapshot.captured_at)}.csv`; link.click(); }
        finally { URL.revokeObjectURL(url); }
        notify('Đã xuất CSV theo bộ lọc đang xem.', 'success');
    } catch (error) { if (current === exportGeneration && !controller.signal.aborted) notify(failed(error)); }
    finally { if (current === exportGeneration) { exporting.value = false; exportRequest = undefined; } }
}
onMounted(load);
onUnmounted(() => { clearTimeout(searchTimer); request?.abort(); generation++; cancelExport(); clearToast(); });
</script>

<template>
    <Head title="Kế hoạch & Danh sách phiếu nhập" />
    <StitchLayout class="st-purchasing" :user="user" active-key="purchase-plans" :navigation-keys="navigationKeys ?? []" :loading="loading" :failure="failure" :exporting="exporting" :export-disabled="loading || !!failure || !data || exporting" main-id="purchasing-main" @export="exportCsv">
        <main id="purchasing-main" ref="main" class="st-main" tabindex="-1" :aria-busy="loading">
            <div class="st-page-heading">
                <div><h1>Kế hoạch &amp; Danh sách phiếu nhập</h1><p class="st-page-description">Phân biệt rõ kế hoạch nháp (chưa tăng tồn) với phiếu nhập đã xác nhận (mới tăng tồn FIFO). Admin có thể lập kế hoạch chờ sạp nhận hoặc nhập kho trực tiếp không cần mở ca.</p></div>
                <div class="st-page-actions"><Link v-if="canCreateDirectReceipt && directReceiptHref" :href="directReceiptHref" class="st-btn st-btn--tall"><span class="st-icon" aria-hidden="true">add_business</span>Nhập kho trực tiếp (Admin)</Link><Link v-if="canCreatePlan" href="/crm/purchase-plans/create" class="st-btn st-btn--primary"><span class="st-icon" aria-hidden="true">add</span>Lập kế hoạch nhập</Link></div>
            </div>
            <section class="st-purchase-kpis" aria-label="Tổng hợp phiếu nhập" :title="snapshotTitle"><article v-for="item in kpis" :key="item.label" class="st-purchase-kpi" :class="item.tone ? 'st-purchase-kpi--' + item.tone : undefined"><span class="st-purchase-kpi-label">{{ item.label }}</span><span class="st-purchase-kpi-value">{{ loading ? '—' : item.value }}</span><span class="st-purchase-kpi-caption">{{ item.caption }}</span></article></section>
            <div v-if="failure" class="st-notice" role="alert">{{ failure }} <button ref="retryButton" type="button" class="st-inline-link" @click="retry">Thử lại</button></div>
            <div v-else-if="scopeNotice" class="st-notice" role="status">{{ scopeNotice }}</div>
            <section class="st-purchase-list" aria-label="Danh sách kế hoạch và phiếu nhập" :title="snapshotTitle">
                <div class="st-purchase-filters"><div class="st-purchase-fields">
                    <label class="st-purchase-search"><span class="st-icon" aria-hidden="true">search</span><input v-model="search" type="search" aria-label="Tìm mã phiếu, mã lần giao, nhà cung cấp" placeholder="Tìm mã phiếu, mã lần giao, NCC..." maxlength="100" @input="searchChanged" @keydown.enter.prevent="fromFirstPage" /></label>
                    <SearchSelect id="purchasing-site" v-model="siteId" class="st-purchase-site" label="điểm nhận" endpoint="/crm/purchase-plans/sites" placeholder="Tất cả sạp trong quyền" :initial="selectedSite" allow-clear @chosen="siteChosen" />
                    <label class="st-purchase-status"><select v-model="status" aria-label="Lọc theo trạng thái phiếu" @change="fromFirstPage"><option v-for="option in purchasingStatuses" :key="option.value" :value="option.value">{{ option.label }}</option></select><span class="st-icon" aria-hidden="true">expand_more</span></label>
                </div><span class="st-purchase-filter-summary" aria-live="polite">Hiển thị {{ count }} / {{ pagination.total }} phiếu</span></div>
                <div class="st-purchase-table-wrap" tabindex="0" role="region" aria-label="Bảng kế hoạch và phiếu nhập, có thể cuộn ngang"><table class="st-purchase-table"><colgroup><col style="width: 148.78125px" /><col style="width: 209.104167px" /><col style="width: 106.291667px" /><col style="width: 192px" /><col style="width: 235.041667px" /><col style="width: 147.34375px" /></colgroup><thead><tr><th scope="col">Mã phiếu &amp; Lần giao</th><th scope="col">Nhà cung cấp</th><th scope="col">Sạp nhận</th><th scope="col">Dự kiến / Thực nhận</th><th scope="col">Trạng thái tồn</th><th scope="col">Thao tác</th></tr></thead><tbody>
                    <tr v-for="row in data?.records.data ?? []" :key="row.kind + row.id"><td><span class="st-purchase-code">{{ row.code }}</span><span class="st-purchase-delivery">{{ delivery(row) }}</span></td><td class="st-purchase-supplier">{{ row.supplier?.name ?? (row.supplier_available ? 'Chưa ghi NCC' : 'Chưa có quyền xem NCC') }}</td><td class="st-purchase-site-name">{{ row.site.name }}</td><td class="st-purchase-quantity" :class="{ 'is-draft': row.raw_status === 'DRAFT', 'is-short': row.shortage_open }" :title="row.quantities_available ? undefined : 'Chưa đủ bằng chứng phiếu nhập; giữ dữ liệu lịch sử để đối chiếu.'">{{ rowQuantities(row) }}</td><td><span class="st-purchase-badge" :class="rowTone(row) ? 'st-purchase-badge--' + rowTone(row) : undefined">{{ row.label }}</span></td><td><button v-if="row.permissions.view || row.permissions.edit || row.permissions.publish || row.permissions.close_short" type="button" class="st-btn st-purchase-row-action" @click="openRow(row)">{{ rowAction(row) }}</button><span v-else class="st-purchase-delivery">Chưa có quyền xem</span></td></tr>
                    <tr v-if="!data?.records.data.length"><td colspan="6" class="st-purchase-empty" role="status">{{ loading ? 'Đang tải kế hoạch và phiếu nhập…' : failure ? 'Chưa tải được danh sách.' : 'Không có kế hoạch hoặc phiếu nhập phù hợp.' }}</td></tr>
                </tbody></table></div>
                <footer class="st-purchase-footer"><span>Hiển thị {{ range }} / {{ pagination.total }} kế hoạch &amp; phiếu nhập</span><div class="st-purchase-pagination"><button type="button" class="st-btn st-btn--small" :disabled="loading || pagination.page <= 1" @click="pageTo(pagination.page - 1)">Trước</button><button type="button" class="st-btn st-btn--small" :disabled="loading || pagination.page >= pagination.last_page" @click="pageTo(pagination.page + 1)">Sau</button></div></footer>
            </section>
        </main>
    </StitchLayout>
</template>
