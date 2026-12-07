import { createRouter, createWebHistory, type RouterHistory, type RouteRecordRaw } from 'vue-router';
import { screenRoutes, screenNavigationId } from './screen-routes';
import Dashboard from './screens/Dashboard.vue';
import PurchasePlans from './screens/PurchasePlans.vue';
const PurchaseDetails = () => import('./screens/PurchaseDetails.vue');
const PurchasePricing = () => import('./screens/PurchasePricing.vue');
const BusinessPeriods = () => import('./screens/BusinessPeriods.vue');
const BusinessPeriodActions = () => import('./screens/BusinessPeriodActions.vue');
const ProductCatalog = () => import('./screens/ProductCatalog.vue');
const ProductDetails = () => import('./screens/ProductDetails.vue');
const Customers = () => import('./screens/Customers.vue');
const CustomerDetails = () => import('./screens/CustomerDetails.vue');
const CashReconciliation = () => import('./screens/CashReconciliation.vue');
const CashCounts = () => import('./screens/CashCounts.vue');
const CashDeposits = () => import('./screens/CashDeposits.vue');
const CashDepositCancel = () => import('./screens/CashDepositCancel.vue');
const Inventory = () => import('./screens/Inventory.vue');
const InventoryAdjustment = () => import('./screens/InventoryAdjustment.vue');
const InventoryAdjustmentHistory = () => import('./screens/InventoryAdjustmentHistory.vue');
const InventoryLotMovements = () => import('./screens/InventoryLotMovements.vue');
const PurchaseCreate = () => import('./screens/PurchaseCreate.vue');
const PurchaseDirect = () => import('./screens/PurchaseDirect.vue');
const PurchaseReceive = () => import('./screens/PurchaseReceive.vue');
const PurchaseReceiveReview = () => import('./screens/PurchaseReceiveReview.vue');
import PendingScreen from './screens/PendingScreen.vue';

export const routes: RouteRecordRaw[] = [
    { path: '/', redirect: { name: 'ST-001' } },
    { path: '/crm', redirect: { name: 'ST-001' } },
    ...['/crm.html', '/crm-ui/crm.html'].map(path => ({ path, redirect: (to: { hash: string }) => ({ name: screenRoutes.find(screen => `#${screen.id}` === to.hash)?.id ?? 'ST-001' }) })),
    ...screenRoutes.map(screen => ({
        path: screen.path, name: screen.id,
        component: screen.id === 'ST-001' ? Dashboard : screen.id === 'ST-002' ? PurchasePlans : screen.id === 'ST-003' ? PurchasePricing
            : ['ST-004', 'ST-087'].includes(screen.id) ? BusinessPeriods : screen.id === 'ST-045' ? BusinessPeriodActions
            : ['ST-005', 'ST-092'].includes(screen.id) ? ProductCatalog : screen.id === 'ST-020' ? ProductDetails
            : screen.id === 'ST-006' ? Customers : screen.id === 'ST-019' ? CustomerDetails
            : screen.id === 'ST-008' ? Inventory : screen.id === 'ST-012' ? InventoryAdjustment : screen.id === 'ST-013' ? InventoryAdjustmentHistory : screen.id === 'ST-065' ? InventoryLotMovements
            : screen.id === 'ST-007' ? CashReconciliation : screen.id === 'ST-027' ? CashCounts : ['ST-029', 'ST-082'].includes(screen.id) ? CashDeposits : screen.id === 'ST-083' ? CashDepositCancel
            : screen.id === 'ST-009' ? PurchaseCreate : screen.id === 'ST-010' ? PurchaseDetails : screen.id === 'ST-011' ? PurchaseDirect : screen.id === 'ST-049' ? PurchaseReceive : screen.id === 'ST-050' ? PurchaseReceiveReview : PendingScreen,
        meta: { screenId: screen.id, navigationId: screenNavigationId(screen.id), title: screen.id === 'ST-008' ? 'Tồn kho toàn chợ' : screen.id === 'ST-012' ? 'Điều chỉnh tồn' : screen.id === 'ST-013' ? 'Lịch sử điều chỉnh tồn' : screen.id === 'ST-065' ? 'Chi tiết biến động lô' : screen.id === 'ST-007' ? 'Đối soát quỹ & Phiếu thu' : screen.id === 'ST-027' ? 'Duyệt kiểm quỹ' : ['ST-029', 'ST-082'].includes(screen.id) ? 'Xác nhận tiền nộp' : screen.id === 'ST-083' ? 'Hủy phiếu nộp chưa giao' : screen.id === 'ST-006' ? 'Khách sỉ & Công nợ' : screen.id === 'ST-019' ? 'Hồ sơ khách hàng' : screen.id === 'ST-004' ? 'Quản lý kỳ vận hành' : screen.id === 'ST-045' ? 'Thao tác kỳ vận hành' : screen.id === 'ST-087' ? 'Chi tiết kỳ vận hành' : screen.id === 'ST-020' ? 'Chi tiết sản phẩm' : screen.id === 'ST-092' ? 'Thêm sản phẩm' : screen.id === 'ST-010' ? 'Chi tiết phiếu nhập' : screen.id === 'ST-009' ? 'Tạo phiếu nhập' : screen.label, ready: ['ST-008', 'ST-012', 'ST-013', 'ST-065', 'ST-001', 'ST-002', 'ST-003', 'ST-004', 'ST-005', 'ST-006', 'ST-007', 'ST-027', 'ST-029', 'ST-082', 'ST-083', 'ST-019', 'ST-009', 'ST-010', 'ST-011', 'ST-020', 'ST-045', 'ST-049', 'ST-050', 'ST-087', 'ST-092'].includes(screen.id) },
    })),
    { path: '/:pathMatch(.*)*', name: 'not-found', component: PendingScreen, meta: { title: 'Không tìm thấy màn hình', ready: false } },
];

export function createCrmRouter(history: RouterHistory = createWebHistory()) {
    return createRouter({ history, routes, scrollBehavior: () => ({ top: 0 }) });
}
