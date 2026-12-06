<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue';
import SearchSelect from '../../Components/Stitch/SearchSelect.vue';
import { ApiError, api, clearToast, message, notify, queryString, toast } from '../../crm/api';
import { object } from '../../crm/types';
import { localDate, money, quantity, timestamp, type DashboardData, type DashboardFilters, type DashboardMetric, type DashboardOption, type DashboardSite } from '../../crm/dashboard';
import '@fontsource/plus-jakarta-sans/600.css';
import '@fontsource/plus-jakarta-sans/700.css';
import '@fontsource/source-code-pro/500.css';
import '@fontsource/source-code-pro/600.css';
import '@fontsource/source-code-pro/700.css';
import '@fontsource-variable/material-symbols-outlined';
import '../../../css/stitch-dashboard.css';

const props = defineProps<{
    user: { name: string; username?: string | null };
    initialFilters?: Partial<DashboardFilters>; initialSite?: DashboardOption | null; initialPeriod?: DashboardOption | null;
    dashboardNavigation?: string[]; dashboardSiteCount?: number; canViewStock?: boolean;
    canCreateDirectReceipt?: boolean; canCreatePlan?: boolean;
}>();
const inertia = usePage<{ navigation?: string[] }>();
const data = ref<DashboardData | null>(null), loading = ref(true), failure = ref(''), exporting = ref(false);
const siteId = ref(props.initialFilters?.site_id ?? ''), periodId = ref(props.initialFilters?.business_period_id ?? '');
const asOf = ref(props.initialFilters?.as_of ?? new Date().toISOString());
const date = ref(localDate(asOf.value)), today = ref(localDate(new Date().toISOString())), currentPage = ref(props.initialFilters?.page ?? 1);
const dateField = ref<HTMLInputElement>(), dateError = ref('');
const main = ref<HTMLElement>(), retryButton = ref<HTMLButtonElement>();
const selectedSite = ref(props.initialSite ?? null), selectedPeriod = ref(props.initialPeriod ?? null);
const periodTrigger = computed(() => {
    const period = data.value?.selected_period;
    if (!period) return selectedPeriod.value;
    const start = period.start_date.slice(0, 10).split('-'), end = period.end_date.slice(0, 10).split('-');
    const range = start.length === 3 && end.length === 3 ? `${start[2]}/${start[1]} → ${end[2]}/${end[1]}/${end[0]}` : period.label;
    return { id: period.id, label: `${period.status === 'ACTIVE' ? 'Kỳ hiện tại' : 'Kỳ'}: ${range}` };
});
const menuOpen = ref(false), isMobile = ref(false), menuTrigger = ref<HTMLButtonElement>(), navigation = ref<HTMLElement>(), sidebar = ref<HTMLElement>();
let mobileQuery: MediaQueryList | undefined;
const failedImages = ref(new Set<string>());
let request: AbortController | undefined, generation = 0;
let exportRequest: AbortController | undefined, exportGeneration = 0;

type NavItem = { key: string; label: string; icon: string; href?: string; badge?: number | null };
const menu = [
    { label: 'Tổng quan', items: [
        { key: 'dashboard', label: 'Dashboard toàn chợ', icon: 'dashboard' },
        { key: 'business-periods', label: 'Kỳ vận hành & Kiểm kê', icon: 'event_available' },
        { key: 'report-sales', label: 'Báo cáo & Tổng hợp', icon: 'bar_chart' },
    ] },
    { label: 'Kho & Nhập hàng', items: [
        { key: 'purchase-plans', label: 'Kế hoạch & Phiếu nhập', icon: 'receipt_long' },
        { key: 'goods-receipts', label: 'Nhập kho trực tiếp', icon: 'add_business' },
        { key: 'lot-costs', label: 'Lô chờ giá & Tất cả lô', icon: 'price_change' },
        { key: 'products', label: 'Quản lý sản phẩm', icon: 'category' },
        { key: 'inventory', label: 'Tồn kho toàn chợ', icon: 'inventory_2' },
        { key: 'opening-balances', label: 'Tồn đầu sổ kho', icon: 'inventory' },
        { key: 'stock-adjustments', label: 'Điều chỉnh tồn', icon: 'tune', href: '/crm/stock-adjustments/create' },
        { key: 'stock-movements', label: 'Lịch sử điều chỉnh', icon: 'history', href: '/crm/stock-adjustments' },
    ] },
    { label: 'Bán hàng & Tài chính', items: [
        { key: 'sales', label: 'Đơn bán toàn chợ', icon: 'shopping_bag' },
        { key: 'customers', label: 'Khách sỉ & Công nợ', icon: 'group' },
        { key: 'customer-accounts', label: 'Sổ nợ & Đối soát nợ', icon: 'menu_book' },
        { key: 'payment-receipts', label: 'Phiếu thu & Chi hoàn', icon: 'payments' },
        { key: 'returns', label: 'Trả hàng & Cấn nợ', icon: 'assignment_return' },
        { key: 'cash-sources', label: 'Quỹ tiền & Nguồn tiền', icon: 'account_balance_wallet' },
        { key: 'cash-counts', label: 'Duyệt kiểm quỹ', icon: 'fact_check' },
        { key: 'cash-handovers', label: 'Bàn giao ca', icon: 'handshake' },
        { key: 'cash-fund-movements', label: 'Nộp tiền về chủ', icon: 'savings' },
        { key: 'receivable-cutovers', label: 'Chuyển sổ đầu kỳ', icon: 'published_with_changes' },
    ] },
    { label: 'Thông báo & Hệ thống', items: [
        { key: 'notifications', label: 'Hộp thư thông báo', icon: 'notifications' },
        { key: 'notification-preferences', label: 'Tùy chọn Push', icon: 'notifications_active' },
    ] },
    { label: 'Quản trị', items: [
        { key: 'sites', label: 'Sạp', icon: 'store' }, { key: 'users', label: 'Nhân viên', icon: 'badge' },
        { key: 'roles', label: 'Vai trò & Quyền', icon: 'admin_panel_settings' },
        { key: 'suppliers', label: 'Nhà cung cấp', icon: 'local_shipping' },
        { key: 'reasons', label: 'Danh mục lý do', icon: 'rule' }, { key: 'account', label: 'Tài khoản', icon: 'manage_accounts' },
    ] },
];
const permitted = computed(() => new Set(['dashboard', 'account', ...(props.dashboardNavigation ?? inertia.props.navigation ?? []), ...(props.canViewStock ? ['inventory'] : [])]));
const groups = computed(() => menu.map(group => ({ ...group, items: group.items.filter(item => permitted.value.has(item.key)) })).filter(group => group.items.length));
// These screens exist in the committed baseline; remaining links become available as each Stitch screen is delivered.
const delivered = new Set(['dashboard', 'inventory', 'sites', 'users', 'roles', 'products', 'suppliers', 'customers', 'reasons']);
const siteCount = computed(() => props.dashboardSiteCount ?? data.value?.scope.site_ids.length ?? 0);
const scopeLabel = computed(() => siteId.value ? 'Đang hiển thị số liệu 1 sạp' : `Đang hiển thị số liệu tổng ${siteCount.value} sạp`);
const initials = computed(() => props.user.name.trim().split(/\s+/).slice(-2).map(value => value[0]).join('').toUpperCase());
const pagination = computed(() => data.value?.sites.pagination ?? { page: currentPage.value, per_page: 4, last_page: 1, total: 0 });
const siteRange = computed(() => pagination.value.total ? `${(pagination.value.page - 1) * 4 + 1}–${Math.min(pagination.value.page * 4, pagination.value.total)}` : '0');
const operationTime = computed(() => data.value?.operational_as_of ? `Trạng thái vận hành hiện tại, cập nhật ${timestamp(data.value.operational_as_of)}; số liệu tài chính và kho theo mốc dữ liệu đã chọn.` : 'Trạng thái vận hành hiện tại; số liệu tài chính và kho theo mốc dữ liệu đã chọn.');
const stockExplanation = computed(() => data.value?.scope.stock_unavailable_reason === 'UNPROVEN_STOCK_CUTOFF'
    ? 'Chưa đủ căn cứ tại mốc dữ liệu; dữ liệu kho lịch sử vẫn được giữ nguyên để đối chiếu.'
    : 'Tồn tại sạp gồm SELLABLE và HOLD tại mốc dữ liệu; lịch sử trung chuyển được xem riêng trong báo cáo.');
const siteSubtitle = computed(() => {
    const sites = data.value?.sites.totals;
    return sites && sites.open_count != null && sites.pending_stock_count != null && sites.closed_count != null
        ? `${sites.open_count} sạp đang mở ca · ${sites.pending_stock_count} sạp chờ duyệt kiểm kê · ${sites.closed_count} sạp đã chốt`
        : `${pagination.value.total} sạp trong quyền · Trạng thái ca hiện tại`;
});
const kpis = computed(() => [
    { label: 'Doanh thu bán ròng', value: money(data.value?.kpis.net_sales.amount), caption: data.value?.kpis.net_sales.available ? `${data.value.kpis.net_sales.orders_count ?? 0} đơn hợp lệ trong kỳ` : unavailable(data.value?.kpis.net_sales), tone: '' },
    { label: 'Thực thu bán hàng', value: money(data.value?.kpis.checkout_collected.amount), caption: data.value?.kpis.checkout_collected.available ? 'Tiền thu ngay khi bán' : unavailable(data.value?.kpis.checkout_collected), tone: 'primary' },
    { label: 'Phát sinh nợ mới', value: money(data.value?.kpis.new_debt.amount), caption: data.value?.kpis.new_debt.available ? `${data.value.kpis.new_debt.purchase_count ?? 0} lượt khách sỉ mua thiếu` : unavailable(data.value?.kpis.new_debt), tone: 'debt' },
    { label: 'Thu nợ khách sỉ', value: money(data.value?.kpis.debt_collected.amount), caption: data.value?.kpis.debt_collected.available ? `${data.value.kpis.debt_collected.receipt_count ?? 0} phiếu thu nợ tại sạp` : unavailable(data.value?.kpis.debt_collected), tone: 'secondary' },
    { label: 'Cấn nợ do trả hàng', value: money(data.value?.kpis.return_debt_offset.amount), caption: data.value?.kpis.return_debt_offset.available ? 'Tự động trừ nợ đúng sạp' : unavailable(data.value?.kpis.return_debt_offset), tone: '' },
]);
const alerts = computed(() => {
    const a = data.value?.alerts;
    const costs = a?.pending_costs, review = a?.pending_reviews.preview, held = a?.held_stock, refund = a?.refund_outstanding;
    const codes = costs?.overdue_lot_codes.join(', ') ?? '';
    const costsDetail = `${costs?.overdue_count ?? 0} lô quá hạn giá${codes ? ` (${codes}${costs?.overdue_more_count ? `; +${costs.overdue_more_count} lô` : ''})` : ''}`;
    const reviewDetail = review ? `${review.site_name}${review.variance_qty != null ? ` (Lệch ${quantity(review.variance_qty)} ${review.product_name ?? ''})` : review.kind === 'CASH' ? ' · Kiểm quỹ' : ' · Kiểm kê kho'} · Duyệt/Trả sửa` : 'Không có biên bản chờ duyệt';
    const heldSites = held?.site_names.join(' & ') ?? '';
    const moreSites = (held?.site_count ?? 0) - (held?.site_names.length ?? 0);
    const heldDetail = `${held?.lot_count ?? 0} lô đang giữ${heldSites ? ` tại ${heldSites}${moreSites > 0 ? ` (+${moreSites} sạp)` : ''}` : ''} · Kiểm tra hoặc điều chỉnh`;
    const firstRefund = refund?.preview;
    const refundDetail = firstRefund ? `${firstRefund.customer_name_available && firstRefund.customer_name ? firstRefund.customer_name : firstRefund.source_type === 'CORRECTION' ? 'Hoàn sửa phiếu thu' : 'Khoản hoàn'} · Phải hoàn ${money(firstRefund.obligation_amount)}, đã chi ${money(firstRefund.paid_amount)}, còn ${money(firstRefund.remaining_amount)}` : `Còn phải hoàn ${money(refund?.amount)}`;
    return [
        { key: 'lot-costs', title: costs?.available ? `${costs.count} lô chưa có giá vốn` : 'Lô chưa có giá vốn', detail: costs?.available ? costsDetail : data.value?.scope.stock_unavailable_reason ? 'Chưa đủ căn cứ tại mốc dữ liệu' : unavailable(), icon: 'arrow_forward', tone: 'error', available: costs?.available ?? false, active: (costs?.count ?? 0) > 0 },
        { key: 'business-periods', title: a?.pending_reviews.available ? `${a.pending_reviews.stock_count} kiểm kê kho & ${a.pending_reviews.cash_count} kiểm quỹ chờ duyệt` : 'Kiểm kê kho & kiểm quỹ chờ duyệt', detail: a?.pending_reviews.available ? reviewDetail : unavailable(), icon: 'arrow_forward', tone: 'warning', available: a?.pending_reviews.available ?? false, active: (a?.pending_reviews.count ?? 0) > 0 },
        { key: 'inventory', title: held?.available ? `${quantity(held.qty)} tồn HOLD cần xử lý` : 'Tồn HOLD cần xử lý', detail: held?.available ? heldDetail : data.value?.scope.stock_unavailable_reason ? 'Chưa đủ căn cứ tại mốc dữ liệu' : unavailable(), icon: 'arrow_forward', tone: '', available: held?.available ?? false, active: (held?.lot_count ?? 0) > 0 },
        { key: 'returns', title: refund?.available ? `${refund.count} khoản hoàn ${refund.return_only ? 'trả hàng' : 'tiền'} còn chưa chi` : 'Khoản hoàn tiền còn chưa chi', detail: refund?.available ? refundDetail : unavailable(), icon: 'arrow_forward', tone: '', available: refund?.available ?? false, active: (refund?.count ?? 0) > 0 },
    ];
});
const activeAlertCount = computed(() => alerts.value.filter(item => item.available && item.active).length);
function unavailable(metric?: DashboardMetric) {
    if (loading.value) return 'Đang tải số liệu…';
    if (failure.value) return 'Chưa tải được số liệu';
    if (!metric) return 'Chưa có dữ liệu khả dụng';
    if (!data.value?.selected_period) return 'Chưa có kỳ vận hành';
    if (metric?.unavailable_reason === 'MISSING_SETTLEMENT_COVERAGE') return 'Thiếu hồ sơ thu lúc bán';
    return data.value.scope.payments_available ? 'Chưa đủ hồ sơ xác minh' : 'Chưa có quyền xem chỉ số';
}
function state(site: DashboardSite) {
    if (!site.shift_available) return { label: 'Không có quyền xem', tone: '' };
    if (!site.shift) return { label: 'Chưa mở ca', tone: '' };
    if (site.shift.status === 'COUNTING') return { label: site.shift.stock_count_status === 'SUBMITTED' ? 'Chờ duyệt kiểm kê' : 'Đang kiểm kê', tone: 'warning' };
    const states: Record<string, { label: string; tone: string }> = {
        OPEN: { label: 'Đang bán', tone: '' }, COUNTING: { label: 'Chờ duyệt kiểm kê', tone: 'warning' }, CLOSING: { label: 'Chờ duyệt kiểm kê', tone: 'warning' },
        PENDING_APPROVAL: { label: 'Chờ duyệt kiểm kê', tone: 'warning' }, CLOSED: { label: 'Đã chốt ca', tone: 'success' },
    };
    return states[site.shift.status] ?? { label: site.shift.status, tone: '' };
}
async function load() {
    cancelExport(); clearToast();
    const requestDate = date.value;
    request?.abort(); const current = ++generation; request = new AbortController(); loading.value = true; failure.value = ''; data.value = null;
    try {
        const payload = await api(`/crm/dashboard/data?${queryString({ site_id: siteId.value, business_period_id: periodId.value, as_of: asOf.value, page: currentPage.value })}`, { signal: request.signal });
        if (current !== generation) return;
        const result = object(payload.data ?? payload) as unknown as DashboardData;
        if (!result.kpis || !Array.isArray(result.sites?.data)) throw new Error('Không đọc được số liệu tổng quan. Vui lòng tải lại.');
        data.value = result; selectedSite.value = result.selected_site; selectedPeriod.value = result.selected_period;
        periodId.value = result.selected_period?.id ?? ''; asOf.value = result.as_of; currentPage.value = result.sites.pagination.page;
        if (!dateError.value && date.value === requestDate) date.value = localDate(result.as_of);
    } catch (error) {
        if (current !== generation || error instanceof DOMException && error.name === 'AbortError') return;
        failure.value = failureMessage(error);
    } finally { if (current === generation) loading.value = false; }
}
async function retry() {
    const pending = load(), current = generation;
    await pending; if (current !== generation) return;
    await nextTick(); if (failure.value) retryButton.value?.focus(); else main.value?.focus();
}
function resetAndLoad() { currentPage.value = 1; load(); }
function clearPeriod() { periodId.value = ''; selectedPeriod.value = null; }
function periodChosen(option: DashboardOption | null) { selectedPeriod.value = option; resetAndLoad(); }
function siteChosen(option: DashboardOption | null) { selectedSite.value = option; clearPeriod(); resetAndLoad(); }
function dateInvalid() {
    dateError.value = 'Chọn ngày hợp lệ, không sau ngày hiện tại.';
    notify(dateError.value); nextTick(() => dateField.value?.focus());
}
function refreshToday() { today.value = localDate(new Date().toISOString()); }
function dateChanged() {
    const now = new Date().toISOString(); today.value = localDate(now);
    if (!/^\d{4}-\d{2}-\d{2}$/.test(date.value) || date.value > today.value) { cancelExport(); dateInvalid(); return; }
    dateError.value = ''; clearPeriod();
    asOf.value = date.value === today.value ? now : `${date.value}T23:59:59.999999+07:00`; resetAndLoad();
}
function planned(label: string) { notify(`Màn ${label} đang được hoàn thiện theo thiết kế Stitch.`, 'success'); }
function navigate(item: NavItem) {
    if (!delivered.has(item.key)) { if (isMobile.value) closeMenu(); planned(item.label); }
    else menuOpen.value = false;
}
function closeMenu() { menuOpen.value = false; nextTick(() => menuTrigger.value?.focus()); }
function mediaChanged() { isMobile.value = mobileQuery?.matches ?? false; if (!isMobile.value) menuOpen.value = false; }
function trapMenu(event: KeyboardEvent) {
    if (!isMobile.value || !menuOpen.value || event.key !== 'Tab') return;
    const controls = Array.from(sidebar.value?.querySelectorAll<HTMLElement>('a[href],button:not(:disabled)') ?? []);
    const first = controls[0], last = controls[controls.length - 1];
    if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last?.focus(); }
    else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first?.focus(); }
}
async function toggleMenu() { menuOpen.value = !menuOpen.value; if (menuOpen.value) { await nextTick(); navigation.value?.querySelector<HTMLElement>('a,button')?.focus(); } }
function pageTo(page: number) { currentPage.value = page; load(); }
function openHeldStock() { router.visit(`/crm/inventory?${queryString({ condition: 'HOLD', site_id: siteId.value })}`); }
function failureMessage(error: unknown): string { return error instanceof TypeError ? 'Không thể kết nối. Vui lòng thử lại.' : message(error); }
function cancelExport() { exportRequest?.abort(); exportRequest = undefined; exportGeneration++; exporting.value = false; }
async function exportCsv() {
    if (!data.value || exporting.value || loading.value || failure.value || dateError.value) return;
    const snapshot = data.value, downloadDate = localDate(snapshot.as_of);
    const current = ++exportGeneration, controller = new AbortController();
    exportRequest = controller; exporting.value = true;
    try {
        const query = queryString({ ...snapshot.filters, expected_source_fingerprint: snapshot.source_fingerprint });
        const response = await fetch(`/crm/dashboard/export?${query}`, { signal: controller.signal, credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
        if (current !== exportGeneration) return;
        if (!response.ok || response.redirected || !(response.headers.get('Content-Type') ?? '').includes('text/csv')) {
            const body = object(await response.json().catch(() => ({})));
            if (current !== exportGeneration) return;
            if (response.status === 409) {
                failure.value = 'Số liệu đã thay đổi. Tải lại tổng quan trước khi xuất CSV.'; data.value = null; clearToast(); return;
            }
            if (!response.ok || response.redirected) throw new ApiError(response.redirected ? 401 : response.status, { ...body, message: 'Chưa thể xuất CSV. Vui lòng thử lại.' });
            throw new Error('Chưa thể xuất CSV. Vui lòng thử lại.');
        }
        const blob = await response.blob();
        if (current !== exportGeneration || controller.signal.aborted) return;
        const url = URL.createObjectURL(blob);
        try { const link = document.createElement('a'); link.href = url; link.download = `tong-quan-toan-cho-${downloadDate}.csv`; link.click(); }
        finally { URL.revokeObjectURL(url); }
        notify('Đã xuất CSV theo bộ lọc đang xem.', 'success');
    } catch (error) {
        if (current === exportGeneration && !controller.signal.aborted) notify(failureMessage(error));
    } finally { if (current === exportGeneration) { exporting.value = false; exportRequest = undefined; } }
}
onMounted(() => { mobileQuery = window.matchMedia('(max-width: 900px)'); mediaChanged(); mobileQuery.addEventListener('change', mediaChanged); load(); });
onUnmounted(() => { request?.abort(); generation++; cancelExport(); mobileQuery?.removeEventListener('change', mediaChanged); clearToast(); });
</script>

<template>
    <Head title="Tổng quan toàn chợ" />
    <div class="st-dashboard">
        <a href="#dashboard-main" class="st-skip">Đến nội dung chính</a>
        <aside ref="sidebar" class="st-sidebar" :class="{ 'is-open': menuOpen }" :inert="isMobile && !menuOpen" :role="isMobile && menuOpen ? 'dialog' : undefined" :aria-modal="isMobile && menuOpen || undefined" aria-label="Điều hướng CRM" @keydown.esc="closeMenu" @keydown="trapMenu">
            <div class="st-sidebar-top">
                <Link href="/crm/dashboard" class="st-brand"><span class="st-brand-mark"><span class="st-icon" aria-hidden="true">storefront</span></span><span><strong class="st-brand-title">Chợ Đầu Mối CRM</strong><span class="st-brand-caption">Quản trị đa điểm bán</span></span></Link>
                <nav id="st-dashboard-navigation" ref="navigation" class="st-nav" aria-label="Điều hướng CRM Admin">
                    <div v-for="group in groups" :key="group.label" class="st-nav-group"><span class="st-nav-label">{{ group.label }}</span><template v-for="item in group.items" :key="item.key">
                        <Link v-if="delivered.has(item.key)" :href="item.href ?? '/crm/' + item.key" class="st-nav-link" :aria-current="item.key === 'dashboard' ? 'page' : undefined" @click="navigate(item)"><span><span class="st-icon" aria-hidden="true">{{ item.icon }}</span><span class="st-nav-text">{{ item.label }}</span></span><span v-if="item.key === 'lot-costs' && data?.alerts.pending_costs.available && data.alerts.pending_costs.count" class="st-nav-badge">{{ data.alerts.pending_costs.count }}</span></Link>
                        <button v-else type="button" class="st-nav-link" @click="navigate(item)"><span><span class="st-icon" aria-hidden="true">{{ item.icon }}</span><span class="st-nav-text">{{ item.label }}</span></span><span v-if="item.key === 'lot-costs' && data?.alerts.pending_costs.available && data.alerts.pending_costs.count" class="st-nav-badge">{{ data.alerts.pending_costs.count }}</span></button>
                    </template></div>
                </nav>
            </div>
            <button type="button" class="st-account" @click="planned('Tài khoản')"><span class="st-avatar" aria-hidden="true">{{ initials }}</span><span><strong>{{ user.name }}</strong><small>Quản trị trong phạm vi quyền</small></span></button>
        </aside>
        <button v-if="menuOpen" type="button" class="st-menu-backdrop" aria-label="Đóng điều hướng" @click="closeMenu"></button>
        <div class="st-workspace" :inert="isMobile && menuOpen">
            <header class="st-topbar"><span class="st-scope"><button ref="menuTrigger" type="button" class="st-menu-toggle st-icon-button" aria-label="Mở điều hướng" :aria-expanded="menuOpen" aria-controls="st-dashboard-navigation" @click="toggleMenu"><span class="st-icon" aria-hidden="true">menu</span></button><span class="st-icon st-scope-icon" aria-hidden="true">verified_user</span><span>Phạm vi quyền: Tất cả sạp được phân quyền</span></span><div class="st-topbar-tools"><span class="st-sync" role="status"><span class="st-icon" aria-hidden="true">{{ loading ? 'sync' : failure ? 'wifi_off' : 'wifi' }}</span>{{ loading ? 'Đang đồng bộ' : failure ? 'Chưa đồng bộ' : 'Đồng bộ trực tuyến' }}</span><button type="button" class="st-btn" :disabled="loading || !!failure || !!dateError || !data || exporting" @click="exportCsv"><span class="st-icon" aria-hidden="true">download</span>{{ exporting ? 'Đang xuất…' : 'Xuất CSV' }}</button></div></header>
            <main id="dashboard-main" ref="main" class="st-main" tabindex="-1" :aria-busy="loading">
                <div class="st-page-heading"><div><div class="st-page-title-row"><h1>Tổng quan toàn chợ</h1><span class="st-asof">Mốc dữ liệu: {{ data ? timestamp(data.as_of) : loading ? 'Đang tải…' : 'Chưa tải được dữ liệu' }}</span></div><p class="st-page-description">Tổng hợp trong quyền quản lý về doanh thu, thực thu, công nợ, cấn trừ trả hàng và các đầu việc cần Admin xử lý.</p></div><div class="st-page-actions"><button v-if="canCreateDirectReceipt" type="button" class="st-btn st-btn--primary" @click="planned('Nhập kho trực tiếp')"><span class="st-icon" aria-hidden="true">add_business</span>Nhập kho trực tiếp</button><button v-if="canCreatePlan" type="button" class="st-btn st-btn--tall" @click="planned('Lập kế hoạch nhập')"><span class="st-icon" aria-hidden="true">add</span>Lập kế hoạch nhập</button></div></div>
                <section class="st-filters" aria-label="Bộ lọc thống kê trên trang"><div class="st-filter-fields"><SearchSelect id="dashboard-site" v-model="siteId" label="sạp" endpoint="/crm/dashboard/sites" :placeholder="`Tất cả sạp trong quyền (${siteCount} sạp)`" :initial="selectedSite" allow-clear @chosen="siteChosen" /><SearchSelect id="dashboard-period" v-model="periodId" label="kỳ vận hành" endpoint="/crm/dashboard/periods" :params="{ site_id: siteId, as_of: asOf }" placeholder="Chọn kỳ vận hành" :initial="periodTrigger" @chosen="periodChosen" /><input ref="dateField" v-model="date" type="date" class="st-date" aria-label="Chọn ngày" :aria-invalid="dateError ? true : undefined" :aria-describedby="dateError ? 'dashboard-date-error' : undefined" :max="today" required @focus="refreshToday" @change="dateChanged" @invalid.prevent="dateInvalid" /><span v-if="dateError" id="dashboard-date-error" class="st-sr-only">{{ dateError }}</span></div><span class="st-filter-summary">{{ scopeLabel }}</span></section>
                <div v-if="failure" class="st-notice" role="alert">{{ failure }} <button ref="retryButton" type="button" class="st-inline-link" @click="retry">Thử lại</button></div>
                <section class="st-kpis" aria-label="Chỉ số tài chính và tồn kho"><article v-for="item in kpis" :key="item.label" class="st-kpi" :class="item.tone ? 'st-kpi--' + item.tone : undefined"><span class="st-kpi-label">{{ item.label }}</span><span class="st-kpi-amount">{{ loading ? '—' : item.value }}</span><span class="st-kpi-caption">{{ item.caption }}</span></article></section>
                <section class="st-overview" aria-label="Theo dõi điểm bán và đầu việc cần xử lý">
                    <div class="st-sites"><div><header class="st-panel-heading"><div><h2>Hoạt động các sạp trong kỳ</h2><p class="st-subtitle" :title="operationTime">{{ siteSubtitle }}</p></div><button type="button" class="st-inline-link" @click="planned('Kỳ vận hành & Kiểm kê')">Xem tất cả {{ pagination.total }} sạp →</button></header><div class="st-table-wrap" tabindex="0" role="region" aria-label="Hoạt động các sạp trong kỳ, có thể cuộn ngang"><table><thead><tr><th scope="col">Sạp</th><th scope="col" :title="operationTime">Trạng thái</th><th scope="col">Doanh thu</th><th scope="col">Thực thu</th><th scope="col">Tồn SELLABLE</th></tr></thead><tbody><tr v-for="site in data?.sites.data ?? []" :key="site.id"><td><strong class="st-site-name">{{ site.name }}</strong><span class="st-site-staff">{{ site.shift_available ? site.shift?.responsible_user ? `NV: ${site.shift.responsible_user.name}` : 'Chưa có người phụ trách ca' : 'Chưa có quyền xem nhân sự ca' }}</span></td><td :title="operationTime"><span class="st-status" :class="state(site).tone ? 'st-status--' + state(site).tone : undefined">{{ state(site).label }}</span></td><td class="st-table-number">{{ money(site.net_sales_amount) }}</td><td class="st-table-number st-amount-collected">{{ money(site.checkout_collected_amount) }}</td><td class="st-table-number" :title="stockExplanation">{{ quantity(site.sellable_qty) }}</td></tr><tr v-if="!data?.sites.data.length"><td colspan="5" class="st-empty" role="status">{{ loading ? 'Đang tải hoạt động các sạp…' : failure ? 'Chưa tải được dữ liệu.' : 'Không có sạp phù hợp trong phạm vi quyền.' }}</td></tr></tbody></table></div></div><footer class="st-sites-footer"><span>Hiển thị {{ siteRange }} / {{ pagination.total }} sạp trong quyền</span><div class="st-pagination"><button type="button" class="st-btn st-btn--small" :disabled="loading || pagination.page <= 1" @click="pageTo(pagination.page - 1)">Trước</button><button type="button" class="st-btn st-btn--small" :disabled="loading || pagination.page >= pagination.last_page" @click="pageTo(pagination.page + 1)">Sau</button></div></footer></div>
                    <div class="st-alerts"><header class="st-panel-heading"><h2>Cần Admin xử lý & theo dõi</h2><span class="st-alert-count">{{ activeAlertCount }} đầu việc</span></header><div class="st-alert-list"><button v-for="item in alerts" :key="item.key" type="button" class="st-alert" :class="item.tone ? 'st-alert--' + item.tone : undefined" :disabled="!item.available" :title="item.key === 'inventory' ? stockExplanation + ' Mở tồn HOLD hiện tại theo sạp đã chọn.' : item.key === 'returns' ? 'Các khoản hoàn còn phải chi của mọi kỳ tại mốc dữ liệu.' : item.key === 'lot-costs' ? 'Lô thiếu giá vốn tại mốc dữ liệu; hạn giá lưu tại lần nhập.' : operationTime" @click="item.key === 'inventory' ? openHeldStock() : planned(item.title)"><span><strong>{{ item.title }}</strong><p>{{ item.detail }}</p></span><span class="st-icon" aria-hidden="true">{{ item.icon }}</span></button></div></div>
                </section>
                <section class="st-products" aria-label="Sản lượng theo mặt hàng" :title="stockExplanation + ' Sản lượng bán ròng đã trừ đảo và trả hàng.'"><header class="st-panel-heading"><h2>Sản lượng bán & Tồn kho theo mặt hàng</h2><span class="st-product-total">Tổng bán: {{ quantity(data?.products.totals.sold_qty) }} · Tổng tồn: {{ quantity(data?.products.totals.stock_qty) }}</span></header><div v-if="data?.products.items.length" class="st-product-grid"><article v-for="product in data.products.items" :key="product.id" class="st-product"><img v-if="product.image_url && !failedImages.has(product.id)" :src="product.image_url" alt="" width="48" height="48" @error="failedImages.add(product.id)" /><span v-else class="st-product-image-fallback" aria-hidden="true"><span class="st-icon">inventory_2</span></span><div class="st-product-content"><strong class="st-product-name">{{ product.name }}</strong><span class="st-product-sold">{{ quantity(product.sold_qty) }}</span><span class="st-product-stock">Tồn: {{ quantity(product.stock_qty) }}</span></div></article></div><p v-else class="st-empty" role="status">{{ loading ? 'Đang tải sản lượng và tồn kho…' : failure ? 'Chưa tải được sản lượng và tồn kho.' : data?.products.available ? 'Chưa có mặt hàng trong kỳ đã chọn.' : 'Chưa có quyền xem sản lượng và tồn kho.' }}</p></section>
            </main>
        </div>
        <div class="st-toast-region" role="status" aria-atomic="true"><Transition name="st-pop"><div v-if="toast" :key="toast.sequence" class="st-toast" :class="{ 'st-toast--error': toast.kind === 'error' }"><span class="st-icon" aria-hidden="true">{{ toast.kind === 'error' ? 'error' : 'check_circle' }}</span><p>{{ toast.text }}</p><button type="button" class="st-icon-button" aria-label="Đóng thông báo" @click="clearToast"><span class="st-icon" aria-hidden="true">close</span></button></div></Transition></div>
    </div>
</template>
