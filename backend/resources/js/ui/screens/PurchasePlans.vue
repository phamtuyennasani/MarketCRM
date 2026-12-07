<script setup lang="ts">
import { RouterLink } from 'vue-router';
import { screenLocation } from '../screen-routes';
import { computed, nextTick, ref, watch } from 'vue';
import UiSelect from '../components/UiSelect.vue';
import UiDialog from '../components/UiDialog.vue';
import { purchaseRecords, deletePurchaseReview } from '../purchase-review';
import { purchaseSites } from '../fixtures/purchase-plans';
import { notify } from '../state';
import { filterPurchasePlans, purchaseSummary, purchaseTotals, canEditPurchaseProducts, purchaseStatusLabel, purchaseStatusKey, purchaseDateLabel, type PurchasePlan } from '../purchase-plans';

const query = ref(''), siteId = ref('all'), status = ref('all'), page = ref(1);
const siteOptions = [{ id: 'all', label: 'Tất cả sạp trong quyền' }, ...purchaseSites];
const statuses = [{ id: 'all', label: 'Tất cả trạng thái' }, { id: 'draft', label: 'Nháp - Chưa áp dụng' }, { id: 'direct', label: 'Admin nhập trực tiếp' }, { id: 'short', label: 'Nhận thiếu' }, { id: 'waiting', label: 'Chờ sạp nhận' }, { id: 'received', label: 'Đã nhận đủ' }];
const filtered = computed(() => filterPurchasePlans(purchaseRecords.value, query.value, siteId.value, status.value));
const summary = computed(() => purchaseSummary(filtered.value));
const pages = computed(() => Math.max(1, Math.ceil(filtered.value.length / 4)));
const rows = computed(() => filtered.value.slice((page.value - 1) * 4, page.value * 4).map(row => ({ ...row, totals: purchaseTotals(row) })));
const range = computed(() => filtered.value.length ? `${(page.value - 1) * 4 + 1}–${Math.min(page.value * 4, filtered.value.length)}` : '0');
const quantity = (grams: number) => new Intl.NumberFormat('vi-VN', { minimumFractionDigits: 3, maximumFractionDigits: 3 }).format(grams / 1000);
watch([query, siteId, status], () => { page.value = 1; });
watch(pages, count => { page.value = Math.min(page.value, count); });
const deleteCode = ref('');
async function deletePlan() {
    try {
        deletePurchaseReview(deleteCode.value);
        deleteCode.value = '';
        notify('Đã xóa phiếu trong phiên minh họa.');
        await nextTick(); document.getElementById('crm-main')?.focus();
    } catch (error) { notify(error instanceof Error ? error.message : 'Không thể xóa phiếu.', 'error'); deleteCode.value = ''; }
}
function badge(row: PurchasePlan) {
    return purchaseStatusLabel(row);
}
</script>

<template>
    <main id="crm-main" tabindex="-1" class="flex-1 p-xl flex flex-col gap-lg ui-main crm-purchases">
        <div class="crm-purchases__heading dash-reveal">
            <div class="flex flex-col gap-xs min-w-0 flex-1"><h1 class="font-headline text-headline-lg text-on-surface">Kế hoạch &amp; Danh sách phiếu nhập</h1><p class="font-body text-body-md text-on-surface-variant">Phân biệt rõ kế hoạch nháp (chưa tăng tồn) với phiếu nhập đã xác nhận (mới tăng tồn FIFO). Admin có thể lập kế hoạch chờ sạp nhận hoặc nhập kho trực tiếp không cần mở ca.</p></div>
            <div class="crm-purchases__actions"><RouterLink class="crm-purchases__button" :to="screenLocation('ST-011')"><span class="material-symbols-outlined text-title-md" aria-hidden="true">add_business</span>Nhập kho trực tiếp (Admin)</RouterLink><RouterLink class="crm-purchases__button crm-purchases__button--primary" :to="screenLocation('ST-009')"><span class="material-symbols-outlined text-title-md" aria-hidden="true">add</span>Lập kế hoạch nhập</RouterLink></div>
        </div>
        <section aria-label="Tổng hợp phiếu nhập" class="crm-purchase-kpis dash-reveal dash-delay-1">
            <article class="crm-purchase-kpi crm-purchase-kpi--draft" aria-labelledby="purchase-kpi-drafts">
                <div class="crm-purchase-kpi__heading"><h2 id="purchase-kpi-drafts">Kế hoạch nháp</h2><span class="crm-purchase-kpi__icon material-symbols-outlined" aria-hidden="true">draft</span></div>
                <p class="crm-purchase-kpi__value"><strong>{{ summary.drafts }}</strong><span>nháp</span></p>
                <p class="crm-purchase-kpi__caption">Chưa phát hành · Chưa tăng tồn</p>
            </article>
            <article class="crm-purchase-kpi crm-purchase-kpi--waiting" aria-labelledby="purchase-kpi-waiting">
                <div class="crm-purchase-kpi__heading"><h2 id="purchase-kpi-waiting">Chờ sạp nhận</h2><span class="crm-purchase-kpi__icon material-symbols-outlined" aria-hidden="true">pending_actions</span></div>
                <p class="crm-purchase-kpi__value"><strong>{{ summary.waiting }}</strong><span>phiếu</span></p>
                <p class="crm-purchase-kpi__caption">Dự kiến <b>{{ quantity(summary.planned) }} kg</b></p>
            </article>
            <article class="crm-purchase-kpi crm-purchase-kpi--confirmed" aria-labelledby="purchase-kpi-confirmed">
                <div class="crm-purchase-kpi__heading"><h2 id="purchase-kpi-confirmed">Đã xác nhận tăng tồn</h2><span class="crm-purchase-kpi__icon material-symbols-outlined" aria-hidden="true">inventory_2</span></div>
                <p class="crm-purchase-kpi__value"><strong>{{ summary.confirmed }}</strong><span>phiếu</span></p>
                <p class="crm-purchase-kpi__caption">{{ summary.field }} sạp nhận + {{ summary.direct }} Admin nhập trực tiếp</p>
            </article>
            <article class="crm-purchase-kpi crm-purchase-kpi--short" aria-labelledby="purchase-kpi-short">
                <div class="crm-purchase-kpi__heading"><h2 id="purchase-kpi-short">Nhận thiếu cần đóng</h2><span class="crm-purchase-kpi__icon material-symbols-outlined" aria-hidden="true">assignment_late</span></div>
                <p class="crm-purchase-kpi__value"><strong>{{ summary.short }}</strong><span>phiếu</span></p>
                <p class="crm-purchase-kpi__caption"><template v-if="summary.short">{{ summary.shortCode }}{{ summary.short > 1 ? ' và phiếu khác' : '' }} thiếu <b>{{ quantity(summary.missing) }} kg</b></template><template v-else>Không có phiếu nhận thiếu cần đóng</template></p>
            </article>
        </section>
        <section aria-label="Danh sách kế hoạch và phiếu nhập" class="bg-surface-container-lowest border border-outline-variant rounded-md p-lg flex flex-col gap-md dash-reveal dash-delay-2">
            <div class="crm-purchases__filters"><div class="crm-purchases__controls"><label class="crm-purchases__search"><span class="material-symbols-outlined" aria-hidden="true">search</span><input v-model="query" type="search" aria-label="Tìm mã phiếu, mã lần giao hoặc nhà cung cấp" placeholder="Tìm mã phiếu, mã lần giao, NCC..." maxlength="120" /></label><UiSelect id="purchase-site" v-model="siteId" label="Sạp nhận" :options="siteOptions" search-placeholder="Tìm sạp hoặc khu…" /><UiSelect id="purchase-status" v-model="status" label="Trạng thái phiếu" :options="statuses" search-placeholder="Tìm trạng thái…" /></div><span class="font-body text-body-md text-on-surface-variant whitespace-nowrap" aria-live="polite">Hiển thị {{ rows.length }} / {{ filtered.length }} phiếu</span></div>
            <div class="crm-purchases__table-scroll" role="region" aria-label="Bảng phiếu nhập, có thể cuộn ngang" tabindex="0">
                <table class="crm-purchases__table crm-purchase-list-table">
<colgroup><col class="purchase-col-code" /><col class="purchase-col-date" /><col class="purchase-col-site" /><col class="purchase-col-quantity" /><col class="purchase-col-quantity" /><col class="purchase-col-status" /><col class="purchase-col-freight" /><col class="purchase-col-freight" /><col class="purchase-col-actions" /></colgroup>
                    <thead><tr>
                        <th scope="col">Mã phiếu</th><th scope="col">Ngày giao</th>
                        <th scope="col">Sạp nhận</th>
                        <th scope="col" class="crm-purchases__numeric">Dự kiến <span class="purchase-unit">(kg)</span></th><th scope="col" class="crm-purchases__numeric">Thực nhận <span class="purchase-unit">(kg)</span></th>
                        <th scope="col" class="purchase-cell-center">Trạng thái</th>
                        <th scope="col" class="purchase-cell-center">Chốt cước bán</th>
                        <th scope="col" class="purchase-cell-center">Chốt cước vốn</th>
                        <th scope="col" class="crm-purchases__numeric">Thao tác</th>
                    </tr></thead>
                    <tbody>
                            <tr v-for="row in rows" :key="row.code">
                                <th scope="row"><RouterLink class="purchase-code-link" :to="{ name: 'ST-010', params: { code: row.code } }">{{ row.code }}</RouterLink></th>
<td class="purchase-date-cell"><time :datetime="row.deliveryDate">{{ purchaseDateLabel(row.deliveryDate) }}</time></td>
                                <td>{{ row.siteLabel }}</td>
                                <td class="crm-purchases__numeric purchase-quantity-cell">{{ quantity(row.totals.planned) }}</td>
<td class="crm-purchases__numeric purchase-quantity-cell" :class="{ 'text-error': row.status === 'short' }">{{ row.totals.received === null ? '—' : quantity(row.totals.received) }}</td>
                                <td class="purchase-cell-center"><span class="crm-purchases__badge" :class="`crm-purchases__badge--${purchaseStatusKey(row)}`">{{ badge(row) }}</span><small v-if="row.shortClosed" class="purchase-short-closed">Đã đóng thiếu</small></td>
                                <td class="purchase-cell-center"><span class="crm-purchases__freight" :class="{ 'is-closed': row.salesFreightClosed }"><span class="material-symbols-outlined" aria-hidden="true">{{ row.salesFreightClosed ? 'check_circle' : 'schedule' }}</span>{{ row.salesFreightClosed ? 'Đã chốt' : 'Chưa chốt' }}</span></td>
                                <td class="purchase-cell-center"><span class="crm-purchases__freight" :class="{ 'is-closed': row.costFreightClosed }"><span class="material-symbols-outlined" aria-hidden="true">{{ row.costFreightClosed ? 'check_circle' : 'schedule' }}</span>{{ row.costFreightClosed ? 'Đã chốt' : 'Chưa chốt' }}</span></td>
                                <td class="crm-purchases__numeric"><div class="crm-purchases__row-actions">
                                    <RouterLink class="crm-purchases__row-button" :aria-label="`Xem chi tiết ${row.code}`" :to="{ name: 'ST-010', params: { code: row.code } }"><span class="material-symbols-outlined text-body-md" aria-hidden="true">visibility</span>Xem chi tiết</RouterLink><RouterLink v-if="row.status === 'short' && !row.shortClosed" class="crm-purchases__row-button purchase-short-action" :to="{ name: 'ST-010', params: { code: row.code }, query: { action: 'close-short' } }"><span class="material-symbols-outlined" aria-hidden="true">assignment_turned_in</span>Đóng thiếu</RouterLink>
                                    <button v-if="canEditPurchaseProducts(row)" type="button" class="crm-purchases__row-button crm-purchase-danger" :aria-label="`Xóa phiếu ${row.code}`" @click="deleteCode = row.code"><span class="material-symbols-outlined text-body-md" aria-hidden="true">delete</span>Xóa phiếu</button>
                                </div></td>
                            </tr>
                        <tr v-if="!rows.length"><td colspan="9" class="crm-purchases__empty"><p role="status">Không tìm thấy phiếu phù hợp với bộ lọc.</p><button type="button" class="crm-purchases__row-button" @click="query = ''; siteId = 'all'; status = 'all'">Xóa bộ lọc</button></td></tr>
                    </tbody>
                </table>
            </div>
            <footer class="pt-sm border-t border-outline-variant flex items-center justify-between gap-sm"><span class="font-body text-body-md text-on-surface-variant" aria-live="polite">Hiển thị {{ range }} / {{ filtered.length }} kế hoạch &amp; phiếu nhập</span><nav class="flex items-center gap-xs" aria-label="Phân trang phiếu nhập"><button type="button" class="crm-purchases__page-button" :disabled="page === 1" @click="page--"><span class="material-symbols-outlined text-body-md" aria-hidden="true">chevron_left</span>Trước</button><button type="button" class="crm-purchases__page-button" :disabled="page >= pages" @click="page++">Sau<span class="material-symbols-outlined text-body-md" aria-hidden="true">chevron_right</span></button></nav></footer>
        </section>
        <UiDialog :open="!!deleteCode" title="Xóa phiếu nhập" @close="deleteCode = ''">
            <p class="ui-dialog__message">Xóa phiếu <strong>{{ deleteCode }}</strong>? Các sản phẩm trong phiếu cũng sẽ được bỏ.</p>
            <div class="crm-purchase-dialog-actions"><button type="button" class="crm-purchases__row-button" @click="deleteCode = ''">Giữ lại</button><button type="button" class="crm-purchases__row-button crm-purchase-danger" @click="deletePlan">Xóa phiếu</button></div>
        </UiDialog>
    </main>
</template>
