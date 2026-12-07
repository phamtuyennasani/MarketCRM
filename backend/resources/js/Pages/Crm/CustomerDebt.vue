<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue';
import StitchLayout from '../../Layouts/StitchLayout.vue';
import SearchSelect from '../../Components/Stitch/SearchSelect.vue';
import { ApiError, api, clearToast, message, notify, queryString } from '../../crm/api';
import { decimal, localDate, money, timestamp } from '../../crm/dashboard';
import { object, type Option } from '../../crm/types';
import { compactDebtFlow, compactDebtPurchasePair, isCreditUsageWarning, type CustomerDebtAmounts, type CustomerDebtData, type CustomerDebtFilters, type CustomerDebtRow, type CustomerDebtSiteRow } from '../../crm/customer-debt';
import '../../../css/stitch-customer-debt.css';

const props = defineProps<{
    user: { id?: string; name: string; username?: string | null }; navigationKeys?: string[];
    initialFilters?: Partial<CustomerDebtFilters>; initialSiteOption?: Option | null; canManageCustomers?: boolean;
}>();
const data = ref<CustomerDebtData | null>(null), loading = ref(true), failure = ref(''), exporting = ref(false);
const search = ref(props.initialFilters?.search ?? ''), siteId = ref(props.initialFilters?.site_id ?? ''), page = ref(props.initialFilters?.page ?? 1), customerId = ref(props.initialFilters?.customer_id ?? '');
const selectedSite = ref(props.initialSiteOption ?? null), selecting = ref(false);
const main = ref<HTMLElement>(), retryButton = ref<HTMLButtonElement>();
let request: AbortController | undefined, generation = 0, searchTimer: ReturnType<typeof setTimeout> | undefined;
let exportRequest: AbortController | undefined, exportGeneration = 0;
const rows = computed(() => data.value?.customers.rows ?? []);
const canManage = computed(() => data.value?.capabilities.manage ?? props.canManageCustomers ?? false);
const pagination = computed(() => data.value?.customers.pagination ?? { page: page.value, last_page: 1, total: 0, per_page: 3 });
const range = computed(() => pagination.value.total ? `${(pagination.value.page - 1) * pagination.value.per_page + 1}–${Math.min(pagination.value.page * pagination.value.per_page, pagination.value.total)}` : '0');
const profile = computed(() => loading.value || failure.value ? null : data.value?.profile ?? null);
const profileCustomer = computed(() => profile.value?.customer ?? null);
const periodTitle = computed(() => data.value?.period.available ? `Kỳ phát sinh: ${[data.value.period.code, data.value.period.label].filter(Boolean).join(' · ')}.` : `Kỳ phát sinh chưa sẵn sàng: ${data.value?.period.reason ?? 'Đang chờ dữ liệu kỳ vận hành.'}`);
const snapshotTitle = computed(() => data.value ? `${data.value.scope.label}. Cập nhật ${timestamp(data.value.captured_at)}. ${periodTitle.value}` : 'Số liệu công nợ theo các sạp được phân quyền.');
const limitsTitle = computed(() => data.value?.semantics.limits ?? 'Chưa có dữ liệu hạn mức được xác nhận; không tính tỷ lệ sử dụng hoặc cảnh báo vượt hạn mức.');
function amount(value: string | null | undefined, available = true) { return available ? money(value) : '—'; }
function unavailable() { return loading.value ? 'Đang tải số liệu…' : failure.value ? 'Chưa tải được số liệu' : 'Chưa đủ dữ liệu được phép hiển thị'; }
const kpis = computed(() => {
    const summary = data.value?.summary, semantics = data.value?.semantics;
    return [
        { label: 'Tổng dư nợ toàn chợ', value: amount(summary?.current_debt.amount, summary?.current_debt.available ?? false), caption: summary?.current_debt.caption ?? unavailable(), tone: 'debt', title: semantics?.debt },
        { label: 'Phát sinh mua thiếu', value: amount(summary?.deferred_purchases.amount, summary?.deferred_purchases.available ?? false), caption: summary?.deferred_purchases.caption ?? unavailable(), tone: '', title: semantics ? periodTitle.value + ' ' + semantics.purchases + ' ' + semantics.period : undefined },
        { label: 'Thu nợ & Cấn trừ trả', value: amount(summary?.repayment_and_returns.amount, summary?.repayment_and_returns.available ?? false), caption: repaymentCaption(), tone: 'repayment', title: semantics ? periodTitle.value + ' ' + semantics.collection + ' ' + semantics.return_adjustment : undefined },
        { label: 'Cảnh báo sát hạn mức', value: summary?.credit_warnings.available && summary.credit_warnings.count !== null ? `${decimal(String(summary.credit_warnings.count))} khách sỉ` : '—', caption: summary?.credit_warnings.caption ?? unavailable(), tone: 'warning', title: limitsTitle.value },
    ];
});
function repaymentCaption() { const metric = data.value?.summary.repayment_and_returns; return metric?.available && metric.collection_amount !== null && metric.return_offset_amount !== null ? `Thu nợ ${compactDebtFlow(metric.collection_amount)} + Cấn trả ${compactDebtFlow(metric.return_offset_amount)}` : metric?.caption ?? unavailable(); }
function failed(error: unknown) { return error instanceof TypeError ? 'Không thể kết nối. Vui lòng thử lại.' : message(error); }
function filters() { return { search: search.value, site_id: siteId.value, page: page.value, customer_id: customerId.value }; }
function cancelExport() { exportRequest?.abort(); exportRequest = undefined; exportGeneration++; exporting.value = false; }
async function load(preserveList = false) {
    clearTimeout(searchTimer); cancelExport(); clearToast(); request?.abort();
    const current = ++generation, controller = new AbortController(); request = controller;
    loading.value = true; selecting.value = preserveList; failure.value = ''; if (!preserveList) data.value = null;
    try {
        const payload = await api('/crm/customers/data?' + queryString(filters()), { signal: controller.signal });
        if (current !== generation) return;
        const result = object(payload.data ?? payload) as unknown as CustomerDebtData;
        if (!result.summary || !Array.isArray(result.customers?.rows) || !Array.isArray(result.profile?.rows) || !result.profile.total || !result.scope || !result.capabilities || !result.period || !result.semantics) throw new Error('Không đọc được khách hàng và công nợ. Vui lòng tải lại.');
        data.value = result; page.value = result.customers.pagination.page; customerId.value = result.selected_customer_id ?? ''; selectedSite.value = result.scope.selected_site;
    } catch (error) { if (current === generation && !controller.signal.aborted) { data.value = null; failure.value = failed(error); } }
    finally { if (current === generation) { loading.value = false; selecting.value = false; } }
}
function fromFirstPage() { page.value = 1; customerId.value = ''; load(); }
function searchChanged() {
    clearTimeout(searchTimer); request?.abort(); generation++; cancelExport(); clearToast();
    page.value = 1; customerId.value = ''; loading.value = true; selecting.value = false; failure.value = ''; data.value = null;
    searchTimer = setTimeout(load, 300);
}
function siteChosen(option: Option | null) { selectedSite.value = option; fromFirstPage(); }
async function selectCustomer(row: CustomerDebtRow) {
    if (row.id === customerId.value && !failure.value) return;
    customerId.value = row.id; const work = load(true), current = generation; await work;
    if (current !== generation) return; await nextTick();
    if (failure.value) retryButton.value?.focus(); else document.getElementById('st-customer-' + customerId.value)?.focus();
}
async function pageTo(value: number) {
    if (loading.value || value < 1 || value > pagination.value.last_page) return;
    page.value = value; customerId.value = ''; const work = load(), current = generation; await work;
    if (current !== generation) return; await nextTick(); if (failure.value) retryButton.value?.focus(); else main.value?.focus();
}
async function retry() { const work = load(), current = generation; await work; if (current !== generation) return; await nextTick(); if (failure.value) retryButton.value?.focus(); else main.value?.focus(); }
function profileUrl(id: string | null) { const query = queryString({ site_id: siteId.value }); return '/crm/customers/' + (id ?? 'create') + (query ? '?' + query : ''); }
function openProfile(id: string | null) { if (loading.value || failure.value || id === null && !canManage.value) return; router.visit(profileUrl(id)); }
function debtTitle(row: CustomerDebtRow) { return row.debt_available ? data.value?.semantics.debt : 'Chưa có số dư đầy đủ được phép hiển thị; tài khoản chưa xác minh không được coi là nợ 0.'; }
function customerMeta(row: CustomerDebtRow) { return (row.phone ?? 'Chưa có SĐT') + (row.site_labels.length ? ' · ' + row.site_labels.join(', ') : ''); }
function hasLimitWarning(row: CustomerDebtRow) { return row.debt_available && row.credit_limit !== null && isCreditUsageWarning(row.credit_usage_pct); }
function limitBadge(row: CustomerDebtRow) { const percent = decimal(row.credit_usage_pct); return row.credit_limit === null || percent === '—' ? 'Chưa có hạn mức' : hasLimitWarning(row) ? `Sát hạn mức (${percent}%)` : `Đã dùng ${percent}% hạn mức`; }
function siteAmount(row: CustomerDebtSiteRow | (CustomerDebtAmounts & { available: boolean; flows_available: boolean }), field: keyof CustomerDebtAmounts) { return amount(row[field], field === 'current_debt' ? row.available : row.flows_available); }
function siteTitle(row: CustomerDebtSiteRow) { return !row.available ? row.initialization_status === 'READY' ? 'Chưa đủ bằng chứng hoặc quyền để xác minh số dư.' : 'Tài khoản công nợ chưa được xác minh tại sạp này.' : data.value?.semantics.debt; }
function purchasePair(row: CustomerDebtAmounts & { flows_available: boolean }) { return row.flows_available ? compactDebtPurchasePair(row.purchase_amount, row.paid_at_sale_amount) : '— / —'; }
function purchaseTitle(row: CustomerDebtAmounts & { flows_available: boolean }) { return row.flows_available ? `${periodTitle.value} Mua: ${amount(row.purchase_amount)}. Đã thu khi mua: ${amount(row.paid_at_sale_amount)}. ${data.value?.semantics.purchases ?? ''}` : `${periodTitle.value} Chưa đủ dữ liệu phát sinh trong kỳ được phép hiển thị.`; }
async function exportCsv() {
    if (!data.value || loading.value || failure.value || exporting.value) return;
    const snapshot = data.value, current = ++exportGeneration, controller = new AbortController(); exportRequest = controller; exporting.value = true;
    try {
        const response = await fetch('/crm/customers/export?' + queryString({ ...snapshot.filters, expected_source_fingerprint: snapshot.source_fingerprint }), { signal: controller.signal, credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
        if (current !== exportGeneration) return;
        if (!response.ok || response.redirected || !(response.headers.get('Content-Type') ?? '').includes('text/csv')) {
            const body = object(await response.json().catch(() => ({}))); if (current !== exportGeneration) return;
            if (response.status === 409) { failure.value = 'Khách hàng hoặc số liệu công nợ đã thay đổi. Tải lại trước khi xuất CSV.'; clearToast(); await nextTick(); retryButton.value?.focus(); return; }
            if (!response.ok || response.redirected) throw new ApiError(response.redirected ? 401 : response.status, { ...body, message: 'Chưa thể xuất CSV. Vui lòng thử lại.' });
            throw new Error('Chưa thể xuất CSV. Vui lòng thử lại.');
        }
        const blob = await response.blob(); if (current !== exportGeneration || controller.signal.aborted) return;
        const url = URL.createObjectURL(blob);
        try { const link = document.createElement('a'); link.href = url; link.download = 'khach-si-cong-no-' + localDate(snapshot.captured_at) + '.csv'; link.click(); }
        finally { URL.revokeObjectURL(url); }
        notify('Đã xuất CSV khách hàng và công nợ theo phạm vi đang xem.', 'success');
    } catch (error) { if (current === exportGeneration && !controller.signal.aborted) notify(failed(error)); }
    finally { if (current === exportGeneration) { exporting.value = false; exportRequest = undefined; } }
}
onMounted(() => load());
onUnmounted(() => { clearTimeout(searchTimer); request?.abort(); generation++; cancelExport(); clearToast(); });
</script>

<template>
    <Head title="Khách sỉ & Công nợ theo Sạp" />
    <StitchLayout class="st-customer-debt" :user="user" active-key="customers" :navigation-keys="navigationKeys ?? []" :loading="loading" :failure="failure" :exporting="exporting" :export-disabled="loading || !!failure || !data || exporting" main-id="st-customers-main" @export="exportCsv">
        <main id="st-customers-main" ref="main" class="st-main" tabindex="-1" :aria-busy="loading">
            <div class="st-page-heading"><div><h1>Khách sỉ &amp; Công nợ theo Sạp</h1><p class="st-page-description">Theo dõi hồ sơ công nợ tổng hợp và chi tiết phát sinh mua, thu khi mua, thu nợ, cấn trừ trả hàng, điều chỉnh theo từng sạp. (Thu nợ thực hiện tại POS sạp).</p></div><button v-if="canManage" type="button" class="st-btn st-btn--primary st-debt-add" :disabled="loading || !!failure" @click="openProfile(null)"><span class="st-icon" aria-hidden="true">person_add</span>Thêm khách sỉ</button></div>
            <section class="st-debt-kpis" aria-label="Tổng hợp công nợ trong phạm vi quyền" :title="snapshotTitle" :aria-describedby="data ? 'st-debt-basis' : undefined"><article v-for="item in kpis" :key="item.label" class="st-debt-kpi" :title="item.title"><span class="st-debt-kpi-label">{{ item.label }}</span><span class="st-debt-kpi-value" :class="item.tone ? 'st-debt-kpi-value--' + item.tone : undefined">{{ item.value }}</span><span class="st-debt-kpi-caption">{{ item.caption }}</span></article></section>
            <div v-if="failure" class="st-notice" role="alert">{{ failure }} <button ref="retryButton" type="button" class="st-inline-link" @click="retry">Thử lại</button></div>
            <p v-if="data" id="st-debt-basis" class="st-sr-only">{{ data.scope.label }}. {{ periodTitle }} {{ data.semantics.debt }} {{ data.semantics.period }} {{ data.semantics.collection }} {{ data.semantics.return_adjustment }} {{ data.semantics.limits }}</p>
            <div class="st-debt-grid">
                <section class="st-debt-card" aria-label="Danh sách khách sỉ"><div class="st-debt-filters"><label class="st-debt-search"><span class="st-icon" aria-hidden="true">search</span><input v-model="search" type="search" maxlength="200" aria-label="Tìm tên khách sỉ hoặc số điện thoại" placeholder="Tìm tên khách sỉ hoặc SĐT..." @input="searchChanged" @keydown.enter.prevent="fromFirstPage" /></label><SearchSelect id="st-debt-site" v-model="siteId" class="st-debt-site" label="sạp" endpoint="/crm/customers/sites" placeholder="Tất cả sạp" :initial="selectedSite" allow-clear @chosen="siteChosen" /></div>
                    <div class="st-debt-table-wrap"><div class="st-debt-table-scroll" tabindex="0" role="region" aria-label="Bảng khách sỉ và số dư, có thể cuộn ngang" :aria-describedby="data ? 'st-debt-basis' : undefined"><table class="st-debt-customers"><colgroup><col style="width:202.979167px" /><col style="width:121.166667px" /><col style="width:121.1875px" /></colgroup><thead><tr><th scope="col">Khách sỉ &amp; SĐT</th><th scope="col">Số dư hiện tại</th><th scope="col" :title="limitsTitle">Hạn mức</th></tr></thead><tbody><tr v-for="row in rows" :key="row.id" :class="{ 'is-selected': row.id === customerId }"><td><button :id="'st-customer-' + row.id" type="button" class="st-debt-customer-name" :aria-pressed="row.id === customerId" :disabled="loading && !selecting" :aria-label="'Xem công nợ theo sạp của ' + row.name" @click="selectCustomer(row)">{{ row.name }}</button><span class="st-debt-customer-meta">{{ customerMeta(row) }}</span></td><td class="st-debt-customer-amount" :class="{ 'is-warning': hasLimitWarning(row) }" :title="debtTitle(row)">{{ amount(row.current_debt, row.debt_available) }}</td><td class="st-debt-customer-amount" :title="limitsTitle">{{ amount(row.credit_limit) }}</td></tr><tr v-if="!rows.length"><td colspan="3" class="st-debt-empty" role="status">{{ loading ? 'Đang tải khách sỉ…' : failure ? 'Chưa tải được danh sách khách sỉ.' : 'Không có khách sỉ phù hợp với bộ lọc.' }}</td></tr></tbody></table></div></div>
                    <footer class="st-debt-list-footer"><span>Hiển thị {{ range }} / {{ pagination.total }} khách sỉ</span><nav class="st-debt-pagination" aria-label="Phân trang khách sỉ"><button type="button" class="st-btn st-btn--small st-debt-page-button" :disabled="loading || pagination.page <= 1" @click="pageTo(pagination.page - 1)">Trước</button><button type="button" class="st-btn st-btn--small st-debt-page-button" :disabled="loading || pagination.page >= pagination.last_page" @click="pageTo(pagination.page + 1)">Sau</button></nav></footer>
                </section>
                <section class="st-debt-card" aria-label="Hồ sơ công nợ theo sạp" :aria-busy="loading">
                    <template v-if="profileCustomer && profile"><div class="st-debt-profile-heading"><div><h2>{{ profileCustomer.name }} (Tổng hợp)</h2><span class="st-debt-profile-meta">SĐT: {{ profileCustomer.phone ?? '—' }} · Hạn mức: {{ amount(profileCustomer.credit_limit) }}</span></div><span class="st-debt-limit-badge" :class="{ 'is-warning': hasLimitWarning(profileCustomer) }" :title="limitsTitle">{{ limitBadge(profileCustomer) }}</span></div>
                        <div class="st-debt-table-wrap"><div class="st-debt-table-scroll" tabindex="0" role="region" aria-label="Bảng công nợ theo từng sạp, có thể cuộn ngang" aria-describedby="st-debt-basis"><table class="st-debt-sites"><colgroup><col style="width:59.020833px" /><col style="width:95.208333px" /><col style="width:88.6875px" /><col style="width:95.208333px" /><col style="width:87.927083px" /><col style="width:108.40625px" /></colgroup><thead><tr><th scope="col">Sạp</th><th scope="col">Nợ đầu</th><th scope="col" :title="data?.semantics.purchases">Mua / Đã thu</th><th scope="col" :title="data?.semantics.collection">Thu nợ</th><th scope="col" :title="data?.semantics.return_adjustment">Cấn trả / ĐC</th><th scope="col" :title="data?.semantics.debt">Số dư</th></tr></thead><tbody><tr v-for="row in profile.rows" :key="row.site_id"><td class="st-debt-site-name" :title="siteTitle(row)">{{ row.site_name }}</td><td>{{ siteAmount(row, 'opening_amount') }}</td><td :title="purchaseTitle(row)">{{ purchasePair(row) }}</td><td class="st-debt-flow-positive" :title="row.flows_available ? data?.semantics.collection : purchaseTitle(row)">{{ siteAmount(row, 'collection_amount') }}</td><td class="st-debt-flow-net" :title="row.flows_available ? data?.semantics.return_adjustment : purchaseTitle(row)">{{ siteAmount(row, 'return_adjustment_amount') }}</td><td class="st-debt-site-balance" :title="siteTitle(row)">{{ siteAmount(row, 'current_debt') }}</td></tr><tr v-if="!profile.rows.length"><td colspan="6" class="st-debt-empty">Chưa có số liệu theo sạp trong phạm vi quyền.</td></tr></tbody><tfoot v-if="profile.rows.length"><tr><td>Tổng cộng</td><td>{{ siteAmount(profile.total, 'opening_amount') }}</td><td :title="purchaseTitle(profile.total)">{{ purchasePair(profile.total) }}</td><td class="st-debt-flow-positive">{{ siteAmount(profile.total, 'collection_amount') }}</td><td class="st-debt-flow-net">{{ siteAmount(profile.total, 'return_adjustment_amount') }}</td><td class="st-debt-site-balance">{{ siteAmount(profile.total, 'current_debt') }}</td></tr></tfoot></table></div></div>
                        <footer class="st-debt-profile-footer"><span>Thu nợ khách sỉ thực hiện trực tiếp tại POS sạp.</span><button type="button" class="st-debt-profile-link" @click="openProfile(profileCustomer.id)">Hồ sơ &amp; Sổ cái →</button></footer></template>
                    <div v-else class="st-debt-profile-empty" role="status"><h2>Chi tiết công nợ theo sạp</h2><p>{{ loading ? 'Đang tải hồ sơ công nợ…' : failure ? 'Chưa tải được hồ sơ công nợ.' : 'Chọn một khách sỉ để xem công nợ theo sạp.' }}</p></div>
                </section>
            </div>
        </main>
    </StitchLayout>
</template>
