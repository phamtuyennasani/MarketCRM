<script setup lang="ts">
import { RouterLink } from 'vue-router';
import { screenLocation } from '../screen-routes';
import { computed, ref, watch } from 'vue';
import UiSelect from '../components/UiSelect.vue';
import { purchasePlans } from '../fixtures/purchase-plans';
import { filterPurchasePlans, purchaseSummary, type PurchasePlan } from '../purchase-plans';

const query = ref(''), siteId = ref('all'), status = ref('all'), page = ref(1);
const siteOptions = [{ id: 'all', label: 'Tất cả sạp trong quyền' }, ...['Sạp 1 · Khu A', 'Sạp 2 · Khu A', 'Sạp 3 · Khu B', 'Sạp 4 · Khu C'].map((label,index) => ({ id: String(index + 1), label }))];
const statuses = [{ id: 'all', label: 'Tất cả trạng thái' }, { id: 'draft', label: 'Kế hoạch nháp (Chưa tăng tồn)' }, { id: 'waiting', label: 'Chờ sạp nhận' }, { id: 'confirmed', label: 'Đã xác nhận tăng tồn' }, { id: 'short', label: 'Nhận thiếu' }];
const filtered = computed(() => filterPurchasePlans(purchasePlans, query.value, siteId.value, status.value));
const summary = computed(() => purchaseSummary(filtered.value));
const pages = computed(() => Math.max(1, Math.ceil(filtered.value.length / 4)));
const rows = computed(() => filtered.value.slice((page.value - 1) * 4, page.value * 4));
const range = computed(() => filtered.value.length ? `${(page.value - 1) * 4 + 1}–${Math.min(page.value * 4, filtered.value.length)}` : '0');
const quantity = (grams: number) => new Intl.NumberFormat('vi-VN', { minimumFractionDigits: 3, maximumFractionDigits: 3 }).format(grams / 1000);
watch([query, siteId, status], () => { page.value = 1; });
function badge(row: PurchasePlan) {
    if (row.status === 'draft') return 'Nháp · Chưa tăng tồn';
    if (row.status === 'waiting') return 'Chờ sạp nhận';
    if (row.status === 'short') return `Nhận thiếu ${new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 3 }).format((row.planned - (row.received ?? 0)) / 1000)} kg`;
    return row.direct ? 'Admin nhập trực tiếp · Đã tăng tồn' : 'Sạp nhận · Đã tăng tồn';
}
function action(row: PurchasePlan) { return row.status === 'draft' ? 'Sửa / Phát hành' : row.status === 'short' ? 'Đóng thiếu' : 'Xem chi tiết'; }
</script>

<template>
    <main id="crm-main" tabindex="-1" class="flex-1 p-xl flex flex-col gap-lg ui-main crm-purchases">
        <div class="crm-purchases__heading dash-reveal">
            <div class="flex flex-col gap-xs min-w-0 flex-1"><h1 class="font-headline text-headline-lg text-on-surface">Kế hoạch &amp; Danh sách phiếu nhập</h1><p class="font-body text-body-md text-on-surface-variant">Phân biệt rõ kế hoạch nháp (chưa tăng tồn) với phiếu nhập đã xác nhận (mới tăng tồn FIFO). Admin có thể lập kế hoạch chờ sạp nhận hoặc nhập kho trực tiếp không cần mở ca.</p></div>
            <div class="crm-purchases__actions"><RouterLink class="crm-purchases__button" :to="screenLocation('ST-011')"><span class="material-symbols-outlined text-title-md" aria-hidden="true">add_business</span>Nhập kho trực tiếp (Admin)</RouterLink><RouterLink class="crm-purchases__button crm-purchases__button--primary" :to="screenLocation('ST-009')"><span class="material-symbols-outlined text-title-md" aria-hidden="true">add</span>Lập kế hoạch nhập</RouterLink></div>
        </div>
        <section aria-label="Tổng hợp phiếu nhập" class="grid grid-cols-4 gap-lg items-stretch dash-reveal dash-delay-1">
            <article class="bg-surface-container-lowest border border-outline-variant rounded-md p-lg flex flex-col gap-sm"><span class="font-label text-label-md text-on-surface-variant">Kế hoạch nháp</span><span class="font-mono text-mono-lg text-on-surface-variant tabular-nums">{{ summary.drafts }} nháp</span><span class="font-body text-body-md text-on-surface-variant">Chưa phát hành · Chưa tăng tồn</span></article>
            <article class="bg-surface-container-lowest border border-outline-variant rounded-md p-lg flex flex-col gap-sm"><span class="font-label text-label-md text-on-surface-variant">Chờ sạp nhận</span><span class="font-mono text-mono-lg text-warning tabular-nums">{{ summary.waiting }} phiếu</span><span class="font-body text-body-md text-on-surface-variant">Dự kiến {{ quantity(summary.planned) }} kg</span></article>
            <article class="bg-surface-container-lowest border border-outline-variant rounded-md p-lg flex flex-col gap-sm"><span class="font-label text-label-md text-on-surface-variant">Đã xác nhận tăng tồn</span><span class="font-mono text-mono-lg text-primary tabular-nums">{{ summary.confirmed }} phiếu</span><span class="font-body text-body-md text-on-surface-variant">{{ summary.field }} sạp nhận + {{ summary.direct }} Admin nhập trực tiếp</span></article>
            <article class="bg-surface-container-lowest border border-outline-variant rounded-md p-lg flex flex-col gap-sm"><span class="font-label text-label-md text-on-surface-variant">Nhận thiếu cần đóng</span><span class="font-mono text-mono-lg text-error tabular-nums">{{ summary.short }} phiếu</span><span class="font-body text-body-md text-on-surface-variant">{{ summary.short ? `${summary.shortCode}${summary.short > 1 ? ' và phiếu khác' : ''} thiếu ${quantity(summary.missing)} kg` : 'Không có phiếu nhận thiếu cần đóng' }}</span></article>
        </section>
        <section aria-label="Danh sách kế hoạch và phiếu nhập" class="bg-surface-container-lowest border border-outline-variant rounded-md p-lg flex flex-col gap-md dash-reveal dash-delay-2">
            <div class="crm-purchases__filters"><div class="crm-purchases__controls"><label class="crm-purchases__search"><span class="material-symbols-outlined" aria-hidden="true">search</span><input v-model="query" type="search" aria-label="Tìm mã phiếu, mã lần giao hoặc nhà cung cấp" placeholder="Tìm mã phiếu, mã lần giao, NCC..." maxlength="120" /></label><UiSelect id="purchase-site" v-model="siteId" label="Sạp nhận" :options="siteOptions" search-placeholder="Tìm sạp hoặc khu…" /><UiSelect id="purchase-status" v-model="status" label="Trạng thái phiếu" :options="statuses" search-placeholder="Tìm trạng thái…" /></div><span class="font-body text-body-md text-on-surface-variant whitespace-nowrap" aria-live="polite">Hiển thị {{ rows.length }} / {{ filtered.length }} phiếu</span></div>
            <div class="crm-purchases__table-scroll" role="region" aria-label="Bảng phiếu nhập, có thể cuộn ngang" tabindex="0"><table class="crm-purchases__table"><thead><tr><th scope="col">Mã phiếu &amp; Lần giao</th><th scope="col">Nhà cung cấp</th><th scope="col">Sạp nhận</th><th scope="col" class="crm-purchases__numeric">Dự kiến / Thực nhận</th><th scope="col">Trạng thái tồn</th><th scope="col" class="crm-purchases__numeric">Thao tác</th></tr></thead><tbody>
                <tr v-for="row in rows" :key="row.code"><th scope="row"><div class="flex flex-col"><span class="font-mono text-mono-md text-on-surface tabular-nums">{{ row.code }}</span><span class="font-body text-body-md text-on-surface-variant">{{ row.detail }}</span></div></th><td class="crm-purchases__supplier">{{ row.supplier }}</td><td>{{ row.siteLabel }}</td><td class="crm-purchases__numeric font-mono text-mono-md tabular-nums" :class="row.status === 'short' ? 'text-error' : row.status === 'draft' ? 'text-on-surface-variant' : 'text-on-surface'">{{ quantity(row.planned) }} / {{ row.received === null ? '—' : `${quantity(row.received)} kg` }}</td><td><span class="crm-purchases__badge" :class="`crm-purchases__badge--${row.status}`">{{ badge(row) }}</span></td><td class="crm-purchases__numeric"><RouterLink class="crm-purchases__row-button" :aria-label="`${action(row)} ${row.code}`" :to="row.status === 'draft' ? { name: 'ST-009', query: { code: row.code } } : { name: 'ST-010', params: { code: row.code }, query: row.status === 'short' ? { action: 'close-short' } : {} }"><span class="material-symbols-outlined text-body-md" aria-hidden="true">{{ row.status === 'draft' ? 'publish' : row.status === 'short' ? 'warning' : 'visibility' }}</span>{{ action(row) }}</RouterLink></td></tr>
                <tr v-if="!rows.length"><td colspan="6" class="crm-purchases__empty"><p role="status">Không tìm thấy phiếu phù hợp với bộ lọc.</p><button type="button" class="crm-purchases__row-button" @click="query = ''; siteId = 'all'; status = 'all'">Xóa bộ lọc</button></td></tr>
            </tbody></table></div>
            <footer class="pt-sm border-t border-outline-variant flex items-center justify-between gap-sm"><span class="font-body text-body-md text-on-surface-variant" aria-live="polite">Hiển thị {{ range }} / {{ filtered.length }} kế hoạch &amp; phiếu nhập</span><nav class="flex items-center gap-xs" aria-label="Phân trang phiếu nhập"><button type="button" class="crm-purchases__page-button" :disabled="page === 1" @click="page--"><span class="material-symbols-outlined text-body-md" aria-hidden="true">chevron_left</span>Trước</button><button type="button" class="crm-purchases__page-button" :disabled="page >= pages" @click="page++">Sau<span class="material-symbols-outlined text-body-md" aria-hidden="true">chevron_right</span></button></nav></footer>
        </section>
    </main>
</template>
