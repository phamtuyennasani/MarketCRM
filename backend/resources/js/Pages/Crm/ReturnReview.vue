<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import StitchLayout from '../../Layouts/StitchLayout.vue';
import SearchSelect from '../../Components/Stitch/SearchSelect.vue';
import { api, ApiError, clearToast, message, notify, queryString } from '../../crm/api';
import { timestamp } from '../../crm/dashboard';
import { object, type Option } from '../../crm/types';
import { positiveReturnAmount, returnAuditFacts, returnCardBadge, returnCashHref, returnCaseCaption, returnCaseTitle, returnCustomerName, returnFooter, returnLedgerHref, returnMoney, returnPayoutReason, returnPolicyLabel, returnQuantity, returnQuantityFacts, returnStatus, validReturnReviewData, type ReturnReviewCase, type ReturnReviewData, type ReturnReviewFilters, type ReturnReviewGroup } from '../../crm/return-review';
import '../../../css/stitch-return-review.css';

const props = defineProps<{ user: { id: string; name: string; username?: string | null }; navigationKeys?: string[]; initialFilters?: Partial<ReturnReviewFilters> }>();
const owner = props.user.id;
const data = ref<ReturnReviewData | null>(null), loading = ref(true), failure = ref(''), selecting = ref(false), exporting = ref(false);
const group = ref<ReturnReviewGroup>(props.initialFilters?.group ?? 'all'), siteId = ref(props.initialFilters?.site_id ?? ''), page = ref(props.initialFilters?.page ?? 1), selectedId = ref(props.initialFilters?.selected_id ?? ''), selectedSite = ref<Option | null>(null);
const originalSaleCase = ref<ReturnReviewCase | null>(null);
const main = ref<HTMLElement>(), detailHeading = ref<HTMLElement>(), originalSaleHeading = ref<HTMLElement>(), retryButton = ref<HTMLButtonElement>(), identityNotice = ref<HTMLElement>();
let originalSaleTrigger: HTMLElement | null = null;
let mounted = false, generation = 0, request: AbortController | undefined, exportGeneration = 0, exportRequest: AbortController | undefined;
const identityMismatch = computed(() => props.user.id !== owner);
const rows = computed(() => data.value?.records.rows ?? []), detail = computed(() => loading.value || failure.value ? null : data.value?.detail ?? null);
const voidCase = computed(() => loading.value || failure.value ? null : data.value?.void_queue ?? null);
const pagination = computed(() => data.value?.records.pagination ?? { page: page.value, last_page: 1, total: 0, per_page: 3 });
const cashHref = computed(() => !loading.value && !failure.value && !identityMismatch.value ? returnCashHref(data.value?.cash_review_url) : '');
const ledgerHref = computed(() => detail.value ? returnLedgerHref(detail.value) : '');
const auditFacts = computed(() => detail.value ? returnAuditFacts(detail.value) : []);
const financial = computed(() => detail.value?.financial_available ? detail.value.financial : null);
const metrics = computed(() => {
    const df = detail.value?.policy === 'DEBT_FIRST', site = detail.value?.site.name ?? 'sạp gốc', f = financial.value;
    return [
        { key: 'R', label: detail.value?.kind === 'VOID' ? 'Giá trị hủy (R)' : 'Giá trị trả (R)', value: detail.value?.return_value ?? f?.R, tone: '' },
        { key: 'D', label: `Nợ trước tại ${site} (D)`, value: f?.D, tone: '' },
        { key: 'C', label: df ? 'Cấn nợ C = min(R, D)' : 'Cấn nợ đã ghi nhận (C)', value: f?.C, tone: 'is-offset' },
        { key: 'debt-after', label: df ? 'Nợ sau = D - C' : 'Nợ sau đã ghi nhận', value: f?.debt_after, tone: 'is-settled' },
        { key: 'F', label: df ? 'Phải hoàn F = R - C' : 'Phải hoàn đã ghi nhận (F)', value: f?.F, tone: '' },
        { key: 'paid', label: 'Đã thực chi', value: f?.paid, tone: 'is-settled' },
        { key: 'remaining', label: 'Còn phải hoàn tiền mặt', value: f?.remaining, tone: 'is-remaining' },
    ];
});
const tabs: { key: ReturnReviewGroup; label: string }[] = [{ key: 'all', label: 'Trả hàng & Cấn nợ' }, { key: 'legacy', label: 'Hồ sơ cũ · Chia thủ công' }, { key: 'void', label: 'Hủy đơn cần đối soát' }];
const originalSale = computed(() => !loading.value && !failure.value && originalSaleCase.value?.sales_available ? originalSaleCase.value.original_sale : null);
function filters() { return { group: group.value, site_id: siteId.value, page: page.value, selected_id: selectedId.value }; }
function failed(error: unknown) { return error instanceof TypeError ? 'Không thể kết nối. Vui lòng thử lại.' : message(error); }
function time(value: string) { return Number.isNaN(Date.parse(value)) ? 'Chưa rõ thời điểm' : timestamp(value); }
function shortTime(value: string) { return time(value).split(' · ')[1] ?? time(value); }
function detailTitle(doc: ReturnReviewCase) { const customer = returnCustomerName(doc); return (doc.kind === 'VOID' ? 'Đối soát hủy đơn ' : 'Phiếu trả ') + doc.code + (customer ? ' · ' + customer : '') + ' (' + doc.site.name + ')'; }
function badgeTone(doc: ReturnReviewCase) { return doc.kind === 'VOID' ? 'is-void' : positiveReturnAmount(doc.financial?.remaining) || returnStatus(doc) === 'Chờ đối soát' ? 'is-pending' : 'is-history'; }
function voidCaption(doc: ReturnReviewCase) { return [doc.sales_available && doc.sale ? 'Đơn ' + doc.sale.code : null, (doc.sales_available ? 'Đã hủy lúc ' : 'Ghi nhận lúc ') + shortTime(doc.occurred_at), doc.financial_available && positiveReturnAmount(doc.financial?.remaining) ? 'Cần đối soát hoàn ' + returnMoney(doc.financial?.remaining) : returnStatus(doc)].filter(Boolean).join(' · '); }
function cancelExport() { exportRequest?.abort(); exportRequest = undefined; exportGeneration++; exporting.value = false; }
async function load(preserveList = false) {
    if (!mounted || identityMismatch.value) return;
    cancelExport(); request?.abort(); clearToast(); originalSaleCase.value = null;
    const current = ++generation, controller = new AbortController(); request = controller; loading.value = true; selecting.value = preserveList; failure.value = ''; if (!preserveList) data.value = null;
    try {
        const payload = await api('/crm/returns/data?' + queryString(filters()), { signal: controller.signal });
        if (!mounted || current !== generation || controller.signal.aborted || identityMismatch.value) return;
        const value = payload.data ?? payload; if (!validReturnReviewData(value)) throw new Error('Không đọc được hồ sơ trả hàng. Vui lòng thử lại.');
        data.value = value; group.value = value.filters.group; siteId.value = value.filters.site_id ?? ''; page.value = value.records.pagination.page; selectedId.value = value.detail?.id ?? ''; selectedSite.value = value.scope.selected_site;
    } catch (error) { if (mounted && current === generation && !controller.signal.aborted && !identityMismatch.value) { data.value = null; failure.value = failed(error); } }
    finally { if (current === generation) { loading.value = false; selecting.value = false; request = undefined; } }
}
function siteChosen(option: Option | null) { selectedSite.value = option; page.value = 1; selectedId.value = ''; load(); }
async function changeGroup(value: ReturnReviewGroup, focusTab = false) {
    if (identityMismatch.value) return;
    group.value = value; page.value = 1; selectedId.value = ''; const work = load(), current = generation;
    if (focusTab) { await nextTick(); document.getElementById('st-return-tab-' + value)?.focus(); }
    await work; if (!mounted || current !== generation || identityMismatch.value) return; if (failure.value) { await nextTick(); retryButton.value?.focus(); }
}
function tabKey(event: KeyboardEvent, key: ReturnReviewGroup) { const index = tabs.findIndex(tab => tab.key === key); let next = index; if (event.key === 'ArrowRight') next = (index + 1) % tabs.length; else if (event.key === 'ArrowLeft') next = (index + tabs.length - 1) % tabs.length; else if (event.key === 'Home') next = 0; else if (event.key === 'End') next = tabs.length - 1; else return; event.preventDefault(); changeGroup(tabs[next]!.key, true); }
async function selectCase(doc: ReturnReviewCase) {
    if (identityMismatch.value || loading.value && !selecting.value) return;
    selectedId.value = doc.id; const work = load(true), current = generation; await work;
    if (!mounted || current !== generation || identityMismatch.value) return; await nextTick(); if (failure.value) retryButton.value?.focus(); else detailHeading.value?.focus();
}
async function pageTo(value: number) {
    if (loading.value || value < 1 || value > pagination.value.last_page) return;
    page.value = value; selectedId.value = ''; const work = load(), current = generation; await work;
    if (!mounted || current !== generation || identityMismatch.value) return; await nextTick(); if (failure.value) retryButton.value?.focus(); else main.value?.focus();
}
async function retry() { selectedId.value = ''; const work = load(), current = generation; await work; if (!mounted || current !== generation || identityMismatch.value) return; await nextTick(); if (failure.value) retryButton.value?.focus(); else main.value?.focus(); }
async function openSale(doc: ReturnReviewCase, event?: Event) { if (!doc.sales_available || !doc.original_sale || loading.value || failure.value || identityMismatch.value) return; originalSaleTrigger = event?.currentTarget instanceof HTMLElement ? event.currentTarget : null; originalSaleCase.value = doc; await nextTick(); originalSaleHeading.value?.focus(); }
async function closeSale() { originalSaleCase.value = null; await nextTick(); if (originalSaleTrigger?.isConnected) originalSaleTrigger.focus(); else detailHeading.value?.focus(); originalSaleTrigger = null; }
async function exportCsv() {
    if (identityMismatch.value || loading.value || failure.value || exporting.value || !data.value) return;
    const snapshot = data.value, current = ++exportGeneration, controller = new AbortController(); exportRequest = controller; exporting.value = true;
    try {
        const response = await fetch('/crm/returns/export?' + queryString({ site_id: snapshot.filters.site_id, group: snapshot.filters.group, expected_source_fingerprint: snapshot.source_fingerprint }), { signal: controller.signal, credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'text/csv' } });
        if (current !== exportGeneration || controller.signal.aborted || !mounted || identityMismatch.value) return;
        if (!response.ok || response.redirected) { const body = object(await response.json().catch(() => ({}))); throw new ApiError(response.redirected ? 401 : response.status, body); }
        if (!response.headers.get('Content-Type')?.toLowerCase().includes('text/csv')) throw new Error('Phản hồi xuất file chưa đúng định dạng CSV. Vui lòng thử lại.');
        const blob = await response.blob(); if (current !== exportGeneration || controller.signal.aborted || !mounted || identityMismatch.value) return;
        const url = URL.createObjectURL(blob), link = document.createElement('a'); link.href = url; link.download = 'tra-hang-can-no-doi-soat.csv'; document.body.appendChild(link); link.click(); link.remove(); URL.revokeObjectURL(url); notify('Đã xuất toàn bộ hồ sơ trong phạm vi đang lọc.', 'success');
    } catch (error) { if (current === exportGeneration && !controller.signal.aborted && mounted && !identityMismatch.value) { if (error instanceof ApiError && [401, 403, 409, 419].includes(error.status)) { request?.abort(); generation++; loading.value = false; selecting.value = false; data.value = null; originalSaleCase.value = null; failure.value = failed(error); await nextTick(); retryButton.value?.focus(); } else notify(failed(error)); } }
    finally { if (current === exportGeneration) { exporting.value = false; exportRequest = undefined; } }
}
watch(() => props.user.id, () => { if (!identityMismatch.value) return; request?.abort(); generation++; cancelExport(); data.value = null; originalSaleCase.value = null; loading.value = false; failure.value = ''; clearToast(); nextTick(() => identityNotice.value?.focus()); }, { flush: 'sync' });
onMounted(() => { mounted = true; load(); });
onUnmounted(() => { mounted = false; request?.abort(); generation++; cancelExport(); clearToast(); });
</script>

<template>
    <Head title="Trả hàng, Cấn nợ & Đối soát hủy đơn" />
    <StitchLayout class="st-return-review" :user="user" :navigation-keys="navigationKeys ?? []" active-key="returns" active-href="/crm/returns" :loading="loading" :failure="failure" :exporting="exporting" :export-disabled="loading || !!failure || !data || identityMismatch" main-id="st-return-main" @export="exportCsv">
        <main id="st-return-main" ref="main" class="st-main" tabindex="-1" :aria-busy="loading" data-return-region="main">
            <p v-if="identityMismatch" ref="identityNotice" class="st-notice" role="alert" tabindex="-1">Tài khoản trên trang đã thay đổi. Tải lại để tiếp tục tra cứu.</p>
            <div class="st-return-heading" data-return-region="heading"><div data-return-region="heading-text"><h1 data-return-region="title">Trả hàng, Cấn nợ &amp; Đối soát hủy đơn</h1><p data-return-region="description">Theo dõi trả hàng cấn nợ tự động đúng khách/sạp gốc, hồ sơ cũ chia thủ công và các đơn hủy cần đối soát hoàn tiền mặt.</p></div><Link v-if="cashHref" :href="cashHref" class="st-btn st-return-cash-link" data-return-region="cash-link"><span class="st-icon" aria-hidden="true">account_balance_wallet</span><span>Đối soát quỹ &amp; Phiếu thu</span></Link></div>
            <div v-if="failure && !identityMismatch" class="st-notice" role="alert">{{ failure }} <button ref="retryButton" type="button" class="st-inline-link" @click="retry">Thử lại</button></div>
            <div v-if="!identityMismatch" class="st-return-tabs" role="tablist" aria-label="Phân nhóm trả hàng và đối soát" data-return-region="tabs"><button v-for="tab in tabs" :id="'st-return-tab-' + tab.key" :key="tab.key" type="button" role="tab" :aria-selected="group === tab.key" aria-controls="st-return-panel" :tabindex="group === tab.key ? 0 : -1" :data-return-region="'tab-' + tab.key" @click="changeGroup(tab.key)" @keydown="tabKey($event, tab.key)">{{ tab.label }} ({{ data?.tabs[tab.key] ?? '—' }})</button></div>
            <section v-if="!identityMismatch" id="st-return-panel" class="st-return-columns" role="tabpanel" :aria-labelledby="'st-return-tab-' + group" data-return-region="columns">
                <section class="st-return-card st-return-list" aria-labelledby="st-return-list-title" data-return-region="list-card">
                    <div class="st-return-list-header" data-return-region="list-header"><h2 id="st-return-list-title" data-return-region="list-title">Danh sách hồ sơ</h2><fieldset class="st-return-site-field" :disabled="loading && !selecting"><SearchSelect id="st-return-site" v-model="siteId" class="st-return-site" label="sạp" endpoint="/crm/returns/sites" placeholder="Tất cả sạp" :initial="selectedSite" allow-clear data-return-region="site" @chosen="siteChosen" /></fieldset></div>
                    <div class="st-return-records" data-return-region="records"><button v-for="(doc, index) in rows" :key="doc.id" type="button" class="st-return-record" :class="{ 'is-selected': doc.id === selectedId, 'is-void': doc.kind === 'VOID' }" :aria-pressed="doc.id === selectedId" :aria-label="'Xem hồ sơ ' + doc.code" :disabled="loading && !selecting" :data-return-region="'record-' + (index + 1)" @click="selectCase(doc)"><span class="st-return-record-heading" data-return-region="record-heading"><span class="st-return-record-code" data-return-region="record-code">{{ returnCaseTitle(doc) }}</span><span class="st-return-badge" :class="badgeTone(doc)" data-return-region="record-status">{{ returnCardBadge(doc) }}</span></span><span class="st-return-record-caption" data-return-region="record-caption">{{ returnCaseCaption(doc) }}</span></button><p v-if="!rows.length" class="st-return-empty" role="status">{{ loading ? 'Đang tải hồ sơ…' : failure ? 'Chưa tải được hồ sơ.' : 'Không có hồ sơ phù hợp trong phạm vi được phân quyền.' }}</p></div>
                    <footer v-if="pagination.last_page > 1" class="st-return-list-footer" data-return-region="list-footer"><span>Trang {{ pagination.page }} / {{ pagination.last_page }} · {{ pagination.total }} hồ sơ</span><nav aria-label="Phân trang hồ sơ"><button type="button" class="st-btn" :disabled="loading || pagination.page <= 1" @click="pageTo(pagination.page - 1)">Trước</button><button type="button" class="st-btn" :disabled="loading || pagination.page >= pagination.last_page" @click="pageTo(pagination.page + 1)">Sau</button></nav></footer>
                </section>
                <section class="st-return-card st-return-detail" aria-labelledby="st-return-detail-title" :aria-busy="loading" data-return-region="detail-card">
                    <template v-if="detail"><header class="st-return-detail-header" data-return-region="detail-header"><div><h2 id="st-return-detail-title" ref="detailHeading" tabindex="-1" data-return-region="detail-title">{{ detailTitle(detail) }}</h2><span v-if="detail.sales_available" class="st-return-facts" :title="detail.quantities?.basis" data-return-region="detail-facts"><span v-for="(fact, index) in returnQuantityFacts(detail)" :key="index"><button v-if="index === 0 && detail.sale && detail.original_sale" type="button" class="st-return-fact-sale" :aria-expanded="originalSaleCase?.id === detail.id" aria-controls="st-return-original-sale" @click="openSale(detail, $event)">{{ fact }}</button><template v-else>{{ fact }}</template>{{ index < returnQuantityFacts(detail).length - 1 ? ' · ' : '' }}</span></span><span v-else class="st-return-facts" data-return-region="detail-facts">Chi tiết đơn và dòng hàng được hiển thị theo quyền xem bán hàng.</span><span v-if="detail.policy !== 'DEBT_FIRST' || !detail.financial_available" class="st-return-policy">{{ detail.semantics || returnPolicyLabel(detail) }}</span></div><span class="st-return-badge" :class="badgeTone(detail)" data-return-region="detail-status">{{ returnStatus(detail) }}</span></header>
                        <div class="st-return-metrics-scroll" tabindex="0" role="region" aria-label="Bảy chỉ số tài chính của hồ sơ, có thể cuộn ngang khi cần"><div class="st-return-metrics" :title="'Kết quả tại hồ sơ gốc; nợ trước không phải số dư hiện tại. ' + (detail.semantics ?? '')" data-return-region="metrics"><div v-for="metric in metrics" :key="metric.key" class="st-return-metric" :class="metric.tone" :data-return-region="'metric-' + metric.key"><span class="st-return-metric-label" :data-return-region="'metric-' + metric.key + '-label'">{{ metric.label }}</span><span class="st-return-metric-value" :data-return-region="'metric-' + metric.key + '-value'">{{ returnMoney(metric.value) }}</span></div></div></div>
                        <section class="st-return-payouts" aria-labelledby="st-return-payout-title" data-return-region="payout-section"><h3 id="st-return-payout-title" data-return-region="payout-title">Lịch sử phiếu chi hoàn &amp; Chứng từ</h3><div class="st-return-table-wrap"><div class="st-return-table-scroll" tabindex="0" role="region" aria-label="Toàn bộ phiếu chi hoàn đã ghi nhận, có thể cuộn ngang"><table class="st-return-payout-table" data-return-region="payout-table"><thead data-return-region="payout-head"><tr><th scope="col">Mã phiếu chi</th><th scope="col">Người chi &amp; Giờ</th><th scope="col">Lý do / Chứng từ</th><th scope="col">Đã thực chi</th></tr></thead><tbody><tr v-for="(payout, index) in detail.payouts" :key="payout.id" :data-return-region="'payout-row-' + (index + 1)"><td>{{ payout.code }}</td><td :title="time(payout.paid_at)">{{ payout.cashier?.name ?? 'Chưa rõ người chi' }} ({{ detail.site.name }}) · {{ shortTime(payout.paid_at) }}</td><td>{{ returnPayoutReason(payout) }}</td><td>{{ returnMoney(payout.amount) }}</td></tr><tr v-if="!detail.payouts.length"><td colspan="4" class="st-return-empty">{{ detail.financial_available ? 'Chưa có khoản thực chi đã ghi nhận.' : 'Chưa có dữ liệu thực chi được phép xác nhận tại sạp này.' }}</td></tr></tbody></table></div></div></section>
                        <details v-if="auditFacts.length" class="st-return-audit" data-return-region="financial-audit"><summary>Lý do, căn cứ và nhật ký hồ sơ tài chính</summary><dl><template v-for="(fact, index) in auditFacts" :key="index"><dt>{{ fact.label }}</dt><dd>{{ fact.value }}</dd></template></dl></details>
                        <div v-if="voidCase" class="st-return-void-callout" data-return-region="void-callout"><div><span class="st-return-callout-title" data-return-region="void-title">{{ 'Đối soát hủy đơn chờ xử lý: ' + voidCase.code + ' (' + voidCase.site.name + ')' }}</span><span class="st-return-callout-caption" data-return-region="void-caption">{{ voidCaption(voidCase) }}</span></div><button v-if="voidCase.sales_available && voidCase.original_sale" type="button" class="st-btn st-return-open-sale" :aria-expanded="originalSaleCase?.id === voidCase.id" aria-controls="st-return-original-sale" data-return-region="open-sale" @click="openSale(voidCase, $event)"><span>Mở đơn gốc</span></button></div>
                        <section v-if="originalSale" id="st-return-original-sale" class="st-return-original-sale" aria-labelledby="st-return-original-title" data-return-region="original-sale"><header><h3 id="st-return-original-title" ref="originalSaleHeading" tabindex="-1">{{ 'Đơn gốc ' + originalSale.code + ' · Chỉ đọc' }}</h3><button type="button" class="st-btn" @click="closeSale">Thu gọn</button></header><div v-if="originalSaleCase?.source" class="st-return-source-facts" data-return-region="source-facts"><h3>{{ 'Chứng từ ' + originalSaleCase.source.code }}</h3><p>{{ originalSaleCase.source.posted_by?.name ?? 'Chưa rõ người lập' }} · {{ time(originalSaleCase.source.posted_at) }}</p><dl><template v-if="originalSaleCase.source.reason"><dt>Lý do</dt><dd>{{ originalSaleCase.source.reason }}</dd></template><template v-if="originalSaleCase.source.notes"><dt>Ghi chú</dt><dd>{{ originalSaleCase.source.notes }}</dd></template></dl></div><div v-if="originalSaleCase?.lines.length" class="st-return-table-wrap"><div class="st-return-table-scroll" tabindex="0" role="region" aria-label="Toàn bộ dòng trả hàng hoặc hủy đơn và giá trị gốc"><table class="st-return-original-table st-return-source-table"><thead><tr><th scope="col">Sản phẩm / Lô</th><th scope="col">Số lượng</th><th scope="col">Xử lý / Tình trạng</th><th scope="col">Giá trị phân bổ</th><th scope="col">Giá trị trả / hủy</th><th scope="col">Đối ứng doanh thu</th><th scope="col">Ghi chú</th></tr></thead><tbody><tr v-for="line in originalSaleCase.lines" :key="line.id"><td>{{ line.product.name }}<br /><span>{{ line.lot_code }}</span></td><td>{{ returnQuantity(line.qty) }}</td><td>{{ line.disposition }} / {{ line.condition }}</td><td>{{ returnMoney(line.allocated_return_amount) }}</td><td>{{ returnMoney(line.effective_return_amount) }}</td><td>{{ returnMoney(line.linked_revenue_delta) }}</td><td>{{ line.notes ?? '—' }}</td></tr></tbody></table></div></div><h3>Toàn bộ mặt hàng trên đơn gốc</h3><p>{{ time(originalSale.posted_at) }}<template v-if="originalSale.customer_available && originalSale.customer"> · {{ originalSale.customer.name }}</template> · {{ returnQuantity(originalSale.total_qty) }} · {{ returnMoney(originalSale.total_amount) }}</p><div class="st-return-table-wrap"><div class="st-return-table-scroll" tabindex="0" role="region" aria-label="Tất cả dòng hàng của đơn gốc"><table class="st-return-original-table"><thead><tr><th scope="col">Sản phẩm / Lô</th><th scope="col">Số lượng</th><th scope="col">Đơn giá</th><th scope="col">Thành tiền</th></tr></thead><tbody><tr v-for="item in originalSale.items" :key="item.id"><td>{{ item.product.name }}<br /><span>{{ item.lot_code }}</span></td><td>{{ returnQuantity(item.qty) }}</td><td>{{ returnMoney(item.unit_price) }}</td><td>{{ returnMoney(item.line_amount) }}</td></tr></tbody></table></div></div></section>
                        <footer class="st-return-detail-footer" data-return-region="detail-footer"><span data-return-region="footer-note">{{ returnFooter(detail) }}</span><Link v-if="ledgerHref" :href="ledgerHref" class="st-return-ledger" data-return-region="ledger-link">{{ 'Xem sổ nợ ' + (returnCustomerName(detail) || 'khách hàng') + ' →' }}</Link></footer>
                    </template><template v-else><h2 id="st-return-detail-title" ref="detailHeading" tabindex="-1" class="st-sr-only">Chi tiết trả hàng và cấn nợ</h2><p class="st-return-empty" role="status">{{ loading ? 'Đang tải chi tiết hồ sơ…' : failure ? 'Chưa tải được chi tiết. Tải lại để tiếp tục tra cứu.' : 'Chọn một hồ sơ trong danh sách để xem chi tiết.' }}</p></template>
                </section>
            </section>
        </main>
    </StitchLayout>
</template>
