<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { api, clearToast, notify, toast } from '../crm/api';
import { object } from '../crm/types';
import '@fontsource/plus-jakarta-sans/600.css';
import '@fontsource/plus-jakarta-sans/700.css';
import '@fontsource/source-code-pro/400.css';
import '@fontsource/source-code-pro/500.css';
import '@fontsource/source-code-pro/600.css';
import '@fontsource/source-code-pro/700.css';
import '@fontsource-variable/material-symbols-outlined';
import '../../css/stitch-dashboard.css';
import '../../css/stitch-compact.css';

const props = defineProps<{
    user: { name: string; username?: string | null };
    activeKey: string;
    activeHref?: string;
    navigationKeys: string[];
    loading: boolean;
    failure: string;
    exporting: boolean;
    exportDisabled: boolean;
    pendingCostCount?: number | null;
    mainId: string;
    shellVariant?: 'standard' | 'compact';
    dialogOpen?: boolean;
}>();
const emit = defineEmits<{ export: [] }>();
const page = usePage();
const directReceiptHref = computed(() => page.props.directReceiptCreateUrl === '/crm/goods-receipts/create' ? '/crm/goods-receipts/create' : null);
const stockAdjustmentHref = computed(() => page.props.stockAdjustmentCreateUrl === '/crm/stock-adjustments/create' ? '/crm/stock-adjustments/create' : null);
function keepOverlayFocus(event: PointerEvent) { if (props.dialogOpen || isMobile.value && menuOpen.value) event.preventDefault(); }
const menuOpen = ref(false), isMobile = ref(false), menuTrigger = ref<HTMLButtonElement>(), navigation = ref<HTMLElement>(), sidebar = ref<HTMLElement>();
let mobileQuery: MediaQueryList | undefined;
const currentPendingCostCount = ref<number | null>(null);
let costRequest: AbortController | undefined, costGeneration = 0, mounted = false, menuFocusFrame: number | undefined;

type NavItem = { key: string; label: string; icon: string; href?: string };
const menu: { label: string; items: NavItem[] }[] = [
    { label: 'Tổng quan', items: [
        { key: 'dashboard', label: 'Dashboard toàn chợ', icon: 'dashboard' },
        { key: 'business-periods', label: 'Kỳ vận hành & Kiểm kê', icon: 'event_available' },
        { key: 'report-sales', label: 'Báo cáo & Tổng hợp', icon: 'bar_chart' },
    ] },
    { label: 'Kho & Nhập hàng', items: [
        { key: 'purchase-plans', label: 'Kế hoạch & Phiếu nhập', icon: 'receipt_long', href: '/crm/purchase-plans' },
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
const permitted = computed(() => new Set(['account', props.activeKey, ...props.navigationKeys, ...(stockAdjustmentHref.value ? ['stock-adjustments'] : [])]));
const brandHref = computed(() => permitted.value.has('dashboard') ? '/crm/dashboard'
    : props.activeHref ?? menu.flatMap(group => group.items).find(item => item.key === props.activeKey)?.href ?? '/crm/' + props.activeKey);
function destination(item: NavItem) {
    if (item.key === props.activeKey && props.activeHref) return props.activeHref;
    if (item.key === 'goods-receipts') return directReceiptHref.value!;
    if (item.key === 'stock-adjustments') return stockAdjustmentHref.value!;
    return item.href ?? '/crm/' + item.key;
}
function isDelivered(item: NavItem) { return delivered.has(item.key) || item.key === 'goods-receipts' && directReceiptHref.value !== null || item.key === 'stock-adjustments' && stockAdjustmentHref.value !== null; }
const groups = computed(() => menu.map(group => ({ ...group, items: group.items.filter(item => permitted.value.has(item.key)) })).filter(group => group.items.length));
// Other destinations remain explicit placeholders until their Stitch screen is delivered.
const delivered = new Set(['dashboard', 'purchase-plans', 'lot-costs', 'business-periods', 'inventory', 'stock-movements', 'returns', 'sites', 'users', 'roles', 'products', 'suppliers', 'customers', 'payment-receipts', 'reasons']);
const initials = computed(() => {
    const name = props.shellVariant === 'compact' ? props.user.name.split(' · ')[0] ?? props.user.name : props.user.name;
    return name.trim().split(/\s+/).slice(-2).map(value => value[0]).join('').toUpperCase();
});
const pendingCostBadge = computed(() => props.pendingCostCount !== undefined ? props.pendingCostCount : currentPendingCostCount.value);

function cancelPendingCostCount() { costRequest?.abort(); costRequest = undefined; costGeneration++; currentPendingCostCount.value = null; }
async function loadPendingCostCount() {
    cancelPendingCostCount();
    if (props.pendingCostCount !== undefined || !props.navigationKeys.includes('lot-costs')) return;
    const current = costGeneration, controller = new AbortController(); costRequest = controller;
    try {
        const result = await api('/api/office/v1/lot-costs?status=PENDING&page=1&per_page=1', { signal: controller.signal });
        if (current !== costGeneration || controller.signal.aborted) return;
        const total = object(result.pagination).total;
        if (typeof total === 'number' && Number.isSafeInteger(total) && total >= 0) currentPendingCostCount.value = total;
    } catch {
        if (current === costGeneration) currentPendingCostCount.value = null;
    } finally { if (current === costGeneration) costRequest = undefined; }
}
watch([() => props.pendingCostCount, () => props.navigationKeys, () => props.activeKey, () => props.user], () => {
    if (mounted) loadPendingCostCount();
}, { deep: true });

function planned(label: string) { notify(`Màn ${label} đang được hoàn thiện theo thiết kế Stitch.`, 'success'); }
function navigate(item: NavItem) {
    if (!isDelivered(item)) { if (isMobile.value) closeMenu(); planned(item.label); }
    else { cancelMenuFocus(); menuOpen.value = false; }
}
function cancelMenuFocus() { if (menuFocusFrame !== undefined) cancelAnimationFrame(menuFocusFrame); menuFocusFrame = undefined; }
function closeMenu() { if (!menuOpen.value) return; cancelMenuFocus(); menuOpen.value = false; nextTick(() => { if (mounted) menuTrigger.value?.focus(); }); }
function mediaChanged() { isMobile.value = mobileQuery?.matches ?? false; if (!isMobile.value) { cancelMenuFocus(); menuOpen.value = false; } }
function trapMenu(event: KeyboardEvent) {
    if (!isMobile.value || !menuOpen.value || event.key !== 'Tab') return;
    const controls = Array.from(sidebar.value?.querySelectorAll<HTMLElement>('a[href],button:not(:disabled),summary') ?? [])
        .filter(control => control.tagName === 'SUMMARY' || !control.closest('details:not([open])'));
    const first = controls[0], last = controls[controls.length - 1];
    const outside = !controls.includes(document.activeElement as HTMLElement);
    if (event.shiftKey && (document.activeElement === first || outside)) { event.preventDefault(); last?.focus(); }
    else if (!event.shiftKey && (document.activeElement === last || outside)) { event.preventDefault(); first?.focus(); }
}
async function toggleMenu() {
    if (menuOpen.value) { closeMenu(); return; }
    menuOpen.value = true; await nextTick(); cancelMenuFocus();
    if (!mounted || !isMobile.value || !menuOpen.value || props.dialogOpen) return;
    // Visibility transitions and inert focus repair settle at the paint boundary.
    // Focus after that boundary, and cancel both frames if the menu closes.
    menuFocusFrame = requestAnimationFrame(() => {
        menuFocusFrame = requestAnimationFrame(() => {
            menuFocusFrame = undefined;
            if (mounted && isMobile.value && menuOpen.value && !props.dialogOpen) navigation.value?.querySelector<HTMLElement>('summary,a,button')?.focus({ preventScroll: true });
        });
    });
}
onMounted(() => { mounted = true; mobileQuery = window.matchMedia('(max-width: 900px)'); mediaChanged(); mobileQuery.addEventListener('change', mediaChanged); loadPendingCostCount(); });
onUnmounted(() => { mounted = false; cancelMenuFocus(); cancelPendingCostCount(); mobileQuery?.removeEventListener('change', mediaChanged); clearToast(); });
</script>

<template>
    <div class="st-dashboard" :class="{ 'st-shell-compact': shellVariant === 'compact', 'st-dialog-open': dialogOpen }">
        <a :href="'#' + mainId" class="st-skip" :inert="dialogOpen || isMobile && menuOpen">Đến nội dung chính</a>
        <aside ref="sidebar" class="st-sidebar" :class="{ 'is-open': menuOpen }" :inert="props.dialogOpen || isMobile && !menuOpen" :role="isMobile && menuOpen ? 'dialog' : undefined" :aria-modal="isMobile && menuOpen || undefined" aria-label="Điều hướng CRM" @keydown.esc="closeMenu" @keydown="trapMenu">
            <div class="st-sidebar-top">
                <Link :href="brandHref" class="st-brand"><span class="st-brand-mark"><span class="st-icon" aria-hidden="true">storefront</span></span><span><strong class="st-brand-title">Chợ Đầu Mối CRM</strong><span class="st-brand-caption">Quản trị đa điểm bán</span></span></Link>
                <nav id="st-dashboard-navigation" ref="navigation" class="st-nav" aria-label="Điều hướng CRM Admin">
                    <template v-for="group in groups" :key="group.label">
                    <details v-if="shellVariant === 'compact'" class="st-nav-disclosure" :open="group.items.some(item => item.key === activeKey)">
                        <summary class="st-nav-summary"><span class="st-nav-label">{{ group.label }}</span><span class="st-icon" aria-hidden="true">expand_more</span></summary>
                        <div class="st-nav-group"><template v-for="item in group.items" :key="item.key">
                            <Link v-if="isDelivered(item)" :href="destination(item)" class="st-nav-link" :aria-current="item.key === activeKey ? 'page' : undefined" @click="navigate(item)"><span><span class="st-icon" aria-hidden="true">{{ item.icon }}</span><span class="st-nav-text">{{ item.label }}</span></span><span v-if="item.key === 'lot-costs' && pendingCostBadge" class="st-nav-badge">{{ pendingCostBadge }}</span></Link>
                            <button v-else type="button" class="st-nav-link" @click="navigate(item)"><span><span class="st-icon" aria-hidden="true">{{ item.icon }}</span><span class="st-nav-text">{{ item.label }}</span></span><span v-if="item.key === 'lot-costs' && pendingCostBadge" class="st-nav-badge">{{ pendingCostBadge }}</span></button>
                        </template></div>
                    </details>
                    <div v-else class="st-nav-group"><span class="st-nav-label">{{ group.label }}</span><template v-for="item in group.items" :key="item.key">
                        <Link v-if="isDelivered(item)" :href="destination(item)" class="st-nav-link" :aria-current="item.key === activeKey ? 'page' : undefined" @click="navigate(item)"><span><span class="st-icon" aria-hidden="true">{{ item.icon }}</span><span class="st-nav-text">{{ item.label }}</span></span><span v-if="item.key === 'lot-costs' && pendingCostBadge" class="st-nav-badge">{{ pendingCostBadge }}</span></Link>
                        <button v-else type="button" class="st-nav-link" @click="navigate(item)"><span><span class="st-icon" aria-hidden="true">{{ item.icon }}</span><span class="st-nav-text">{{ item.label }}</span></span><span v-if="item.key === 'lot-costs' && pendingCostBadge" class="st-nav-badge">{{ pendingCostBadge }}</span></button>
                    </template></div>
                    </template>
                </nav>
            </div>
            <button type="button" class="st-account" @click="planned('Tài khoản')"><span class="st-avatar" aria-hidden="true">{{ initials }}</span><span><strong>{{ user.name }}</strong><small>Quản trị trong phạm vi quyền</small></span></button>
        </aside>
        <button v-if="menuOpen" type="button" class="st-menu-backdrop" :inert="dialogOpen" aria-label="Đóng điều hướng" @click="closeMenu"></button>
        <div class="st-workspace" :inert="props.dialogOpen || isMobile && menuOpen">
            <slot name="header">
            <header class="st-topbar"><span class="st-scope"><button ref="menuTrigger" type="button" class="st-menu-toggle st-icon-button" aria-label="Mở điều hướng" :aria-expanded="menuOpen" aria-controls="st-dashboard-navigation" @click="toggleMenu"><span class="st-icon" aria-hidden="true">menu</span></button><span class="st-icon st-scope-icon" aria-hidden="true">verified_user</span><span>Phạm vi quyền: Tất cả sạp được phân quyền</span></span><div class="st-topbar-tools"><span class="st-sync" role="status"><span class="st-icon" aria-hidden="true">{{ loading ? 'sync' : failure ? 'wifi_off' : 'wifi' }}</span>{{ loading ? 'Đang đồng bộ' : failure ? 'Chưa đồng bộ' : 'Đồng bộ trực tuyến' }}</span><slot name="topbar-action"><button v-if="shellVariant !== 'compact'" type="button" class="st-btn" :disabled="loading || !!failure || exporting || exportDisabled" @click="emit('export')"><span class="st-icon" aria-hidden="true">download</span>{{ exporting ? 'Đang xuất…' : 'Xuất CSV' }}</button></slot></div></header>
            </slot>
            <slot />
        </div>
        <div class="st-toast-region" role="status" aria-atomic="true"><Transition name="st-pop"><div v-if="toast" :key="toast.sequence" class="st-toast" :class="{ 'st-toast--error': toast.kind === 'error' }"><span class="st-icon" aria-hidden="true">{{ toast.kind === 'error' ? 'error' : 'check_circle' }}</span><p>{{ toast.text }}</p><button type="button" class="st-icon-button" aria-label="Đóng thông báo" @pointerdown="keepOverlayFocus" @click="clearToast"><span class="st-icon" aria-hidden="true">close</span></button></div></Transition></div>
    </div>
</template>
