<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import UiSelect from '../components/UiSelect.vue';
import UiDialog from '../components/UiDialog.vue';
import { purchaseRecords, deletePurchaseReview } from '../purchase-review';
import { purchaseSites } from '../fixtures/purchase-plans';
import { notify } from '../state';
import { filterPurchasePlans, purchaseSummary, purchaseTotals, purchaseFreightProgress, canEditPurchaseProducts, purchaseStatusLabel, purchaseStatusKey, type PurchasePlan } from '../purchase-plans';

const pageSize = 5;
const route = useRoute(), router = useRouter();
const deleteCode = ref('');
function queryValue(key: string, fallback: string) {
    const value = route.query[key];
    return value === undefined ? fallback : typeof value === 'string' ? value : '';
}
function setFilter(key: string, value: string, replace = false) {
    const next = { ...route.query, page: undefined, [key]: value === (key === 'q' ? '' : 'all') ? undefined : value };
    void router[replace ? 'replace' : 'push']({ query: next });
}
const query = computed({ get: () => queryValue('q', ''), set: value => setFilter('q', value, true) });
const siteId = computed({ get: () => queryValue('site', 'all'), set: value => setFilter('site', value) });
const status = computed({ get: () => queryValue('status', 'all'), set: value => setFilter('status', value) });
const siteOptions = [{ id: 'all', label: 'Tất cả sạp trong quyền' }, ...purchaseSites];
const statuses = [
    { id: 'all', label: 'Tất cả trạng thái' },
    { id: 'draft', label: 'Nháp - Chưa áp dụng' },
    { id: 'waiting', label: 'Chờ sạp nhận' },
    { id: 'received', label: 'Đã nhận đủ' },
    { id: 'direct', label: 'Admin nhập trực tiếp' },
    { id: 'short', label: 'Nhận thiếu' },
];
const invalidFilters = computed(() =>
    route.query.q !== undefined && (typeof route.query.q !== 'string' || route.query.q.length > 120)
    || !siteOptions.some(option => option.id === siteId.value)
    || !statuses.some(option => option.id === status.value)
    || route.query.page !== undefined && (typeof route.query.page !== 'string' || !/^[1-9]\d{0,5}$/.test(route.query.page)));
const filtered = computed(() => invalidFilters.value ? [] : filterPurchasePlans(purchaseRecords.value, query.value, siteId.value, status.value));
const summary = computed(() => purchaseSummary(filtered.value));
const pages = computed(() => Math.max(1, Math.ceil(filtered.value.length / pageSize)));
const page = computed({
    get: () => invalidFilters.value ? 1 : Math.min(Number(queryValue('page', '1')), pages.value),
    set: value => { void router.push({ query: { ...route.query, page: value === 1 ? undefined : String(value) } }); },
});
const rows = computed(() => filtered.value.slice((page.value - 1) * pageSize, page.value * pageSize).map(row => ({
    ...row, totals: purchaseTotals(row), freight: purchaseFreightProgress(row),
})));
const range = computed(() => filtered.value.length ? `${(page.value - 1) * pageSize + 1}–${Math.min(page.value * pageSize, filtered.value.length)}` : '0');
const quantity = (grams: number) => new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 3 }).format(grams / 1000);
function suppliersLabel(names: string[]) {
    const short = names.map(name => name.replace(/^HTX Rau Sạch /, 'HTX ').replace(/^Vựa /, '').replace(/^Nông trại /, ''));
    return short.slice(0, 2).join(', ') + (short.length > 2 ? '…' : '');
}
function visibleStatus(row: PurchasePlan) {
    if (row.status === 'draft') return 'Nháp';
    if (row.status === 'short') return `Nhận thiếu ${quantity(purchaseTotals(row).missing)} kg`;
    return purchaseStatusLabel(row);
}
watch(() => route.fullPath, () => { deleteCode.value = ''; });
function resetFilters() { void router.push({ query: { ...route.query, q: undefined, site: undefined, status: undefined, page: undefined } }); }
async function deletePlan() {
    try {
        deletePurchaseReview(deleteCode.value); deleteCode.value = '';
        notify('Đã xóa phiếu trong phiên minh họa.');
        await nextTick(); document.getElementById('crm-main')?.focus();
    } catch (error) {
        notify(error instanceof Error ? error.message : 'Không thể xóa phiếu.', 'error'); deleteCode.value = '';
    }
}
</script>

<template>
    <main id="crm-main" tabindex="-1" class="flex-1 p-xl flex flex-col gap-lg ui-main st-purchase-list">
        <div class="st-purchase-list__heading dash-reveal">
            <div>
                <h1>Kế hoạch &amp; Danh sách phiếu nhập</h1>
                <p>Mỗi phiếu gồm nhiều sản phẩm thuộc các nhà cung cấp khác nhau. Theo dõi tiến độ nhận hàng của sạp và tình trạng chốt cước vốn / cước bán của từng phiếu.</p>
            </div>
            <div class="st-purchase-list__heading-actions">
                <RouterLink class="st-purchase-list__button" :to="{ name: 'ST-011' }"><span class="material-symbols-outlined" aria-hidden="true">add_business</span>Nhập kho trực tiếp (Admin)</RouterLink>
                <RouterLink class="st-purchase-list__button st-purchase-list__button--primary" :to="{ name: 'ST-009' }"><span class="material-symbols-outlined" aria-hidden="true">add</span>Lập kế hoạch nhập</RouterLink>
            </div>
        </div>

        <section class="st-purchase-list__kpis dash-reveal dash-delay-1" aria-label="Tổng hợp phiếu nhập">
            <article><h2>Kế hoạch nháp</h2><p class="st-purchase-list__muted">{{ summary.drafts }} nháp</p></article>
            <article><h2>Chờ sạp nhận</h2><p class="st-purchase-list__warning">{{ summary.waiting }} phiếu</p></article>
            <article><h2>Đã nhận &amp; Nhập trực tiếp</h2><p class="st-purchase-list__green">{{ summary.confirmed }} phiếu</p></article>
            <article><h2>Nhận thiếu cần đóng</h2><p class="st-purchase-list__red">{{ summary.short }} phiếu</p></article>
        </section>

        <section class="st-purchase-list__card dash-reveal dash-delay-2" aria-label="Danh sách kế hoạch và phiếu nhập">
            <div class="st-purchase-list__filters">
                <div class="st-purchase-list__controls">
                    <label class="st-purchase-list__search"><span class="material-symbols-outlined" aria-hidden="true">search</span><input v-model="query" type="search" aria-label="Tìm mã phiếu, mã lần giao hoặc nhà cung cấp" placeholder="Tìm mã phiếu, mã lần giao, NCC..." maxlength="120" /></label>
                    <UiSelect id="purchase-site" v-model="siteId" label="Sạp nhận" :options="siteOptions" search-placeholder="Tìm sạp hoặc khu…" />
                    <UiSelect id="purchase-status" v-model="status" label="Trạng thái phiếu" :options="statuses" search-placeholder="Tìm trạng thái…" />
                </div>
                <span class="st-purchase-list__count" aria-live="polite">Hiển thị {{ rows.length }} / {{ filtered.length }} phiếu</span>
            </div>

            <div class="st-purchase-list__table-scroll" role="region" aria-label="Bảng phiếu nhập, có thể cuộn ngang" tabindex="0">
                <table class="st-purchase-list__table">
                    <colgroup><col class="st-purchase-list__col-code" /><col class="st-purchase-list__col-suppliers" /><col class="st-purchase-list__col-site" /><col class="st-purchase-list__col-quantity" /><col class="st-purchase-list__col-freight" /><col class="st-purchase-list__col-status" /><col class="st-purchase-list__col-actions" /></colgroup>
                    <thead><tr>
                        <th scope="col">Mã phiếu &amp; Lần giao</th>
                        <th scope="col">NCC theo mặt hàng</th>
                        <th scope="col">Sạp nhận</th>
                        <th scope="col" class="st-purchase-list__numeric">Dự kiến / Nhận</th>
                        <th scope="col">Chốt cước</th>
                        <th scope="col">Trạng thái phiếu</th>
                        <th scope="col" class="st-purchase-list__numeric">Thao tác</th>
                    </tr></thead>
                    <tbody>
                        <tr v-for="row in rows" :key="row.code">
                            <th scope="row">
                                <RouterLink class="st-purchase-list__code" :to="{ name: 'ST-010', params: { code: row.code } }">{{ row.code }}</RouterLink>
                                <span class="st-purchase-list__secondary">{{ row.detail }}</span>
                            </th>
                            <td><strong class="st-purchase-list__supplier-count">{{ row.totals.suppliers.length }} NCC · {{ row.totals.products }} mặt hàng</strong><span class="st-purchase-list__secondary st-purchase-list__supplier-names" :title="row.totals.suppliers.join(', ')">{{ suppliersLabel(row.totals.suppliers) }}</span></td>
                            <td>{{ row.siteLabel }}</td>
                            <td class="st-purchase-list__numeric st-purchase-list__quantity" :class="{ 'st-purchase-list__red': row.status === 'short', 'st-purchase-list__muted': row.status === 'draft' }">{{ quantity(row.totals.planned) }} / {{ row.totals.received === null ? '—' : quantity(row.totals.received) }}<template v-if="row.totals.received !== null"> kg</template></td>
                            <td><div class="st-purchase-list__freight">
                                <span class="st-purchase-list__freight-badge" :class="{ 'is-closed': row.freight.cost.closed, 'is-pending': row.freight.cost.count > 0 && !row.freight.cost.closed }">Vốn: {{ row.freight.cost.closed ? 'Đã chốt' : 'Chưa chốt' }} ({{ row.freight.cost.count }}/{{ row.freight.cost.total }})</span>
                                <span class="st-purchase-list__freight-badge" :class="{ 'is-closed': row.freight.sales.closed, 'is-pending': row.freight.sales.count > 0 && !row.freight.sales.closed }">Bán: {{ row.freight.sales.closed ? 'Đã chốt' : 'Chưa chốt' }} ({{ row.freight.sales.count }}/{{ row.freight.sales.total }})</span>
                            </div></td>
                            <td><span class="st-purchase-list__status" :class="`st-purchase-list__status--${purchaseStatusKey(row)}`" :title="purchaseStatusLabel(row)">{{ visibleStatus(row) }}</span><small v-if="row.shortClosed" class="st-purchase-list__closed-note">Đã đóng thiếu</small></td>
                            <td><div class="st-purchase-list__row-actions">
                                <RouterLink v-if="row.status === 'draft'" class="st-purchase-list__row-button" :aria-label="`Sửa hoặc phát hành ${row.code}`" :to="{ name: 'ST-010', params: { code: row.code }, query: { action: 'edit' } }"><span class="material-symbols-outlined" aria-hidden="true">publish</span>Sửa / Phát hành</RouterLink>
                                <RouterLink v-else-if="row.status === 'short' && !row.shortClosed" class="st-purchase-list__row-button" :aria-label="`Đóng thiếu ${row.code}`" :to="{ name: 'ST-010', params: { code: row.code }, query: { action: 'close-short' } }"><span class="material-symbols-outlined" aria-hidden="true">warning</span>Đóng thiếu</RouterLink>
                                <RouterLink v-else class="st-purchase-list__row-button" :aria-label="`Xem chi tiết ${row.code}`" :to="{ name: 'ST-010', params: { code: row.code } }"><span class="material-symbols-outlined" aria-hidden="true">visibility</span>Xem chi tiết</RouterLink>
                                <button v-if="canEditPurchaseProducts(row)" type="button" class="st-purchase-list__delete" :aria-label="`Xóa phiếu ${row.code}`" title="Xóa phiếu chưa nhận hàng" @click="deleteCode = row.code"><span class="material-symbols-outlined" aria-hidden="true">delete</span></button>
                            </div></td>
                        </tr>
                        <tr v-if="!rows.length"><td colspan="7" class="st-purchase-list__empty"><p role="status">{{ invalidFilters ? 'Bộ lọc trong URL không hợp lệ. Vui lòng chọn lại bộ lọc.' : 'Không tìm thấy phiếu phù hợp với bộ lọc.' }}</p><button type="button" class="st-purchase-list__row-button" @click="resetFilters">Xóa bộ lọc</button></td></tr>
                    </tbody>
                </table>
            </div>

            <footer class="st-purchase-list__footer">
                <span aria-live="polite">Hiển thị {{ range }} / {{ filtered.length }} kế hoạch &amp; phiếu nhập</span>
                <nav aria-label="Phân trang phiếu nhập">
                    <button type="button" :disabled="page === 1" aria-label="Trang trước" @click="page--"><span class="material-symbols-outlined" aria-hidden="true">chevron_left</span></button>
                    <button v-for="number in pages" :key="number" type="button" :aria-label="`Trang ${number}`" :aria-current="page === number ? 'page' : undefined" @click="page = number">{{ number }}</button>
                    <button type="button" :disabled="page >= pages" aria-label="Trang sau" @click="page++"><span class="material-symbols-outlined" aria-hidden="true">chevron_right</span></button>
                </nav>
            </footer>
        </section>

        <UiDialog :open="!!deleteCode" title="Xóa phiếu nhập" @close="deleteCode = ''">
            <p class="ui-dialog__message">Xóa phiếu <strong>{{ deleteCode }}</strong>? Các sản phẩm trong phiếu cũng sẽ được bỏ.</p>
            <div class="crm-purchase-dialog-actions"><button type="button" class="crm-purchases__row-button" @click="deleteCode = ''">Giữ lại</button><button type="button" class="crm-purchases__row-button crm-purchase-danger" @click="deletePlan">Xóa phiếu</button></div>
        </UiDialog>
    </main>
</template>
