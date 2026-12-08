import { createRouter, createWebHistory, type RouterHistory, type RouteRecordRaw } from 'vue-router';
import { screenRoutes, screenNavigationId } from './screen-routes';
import Dashboard from './screens/Dashboard.vue';
import PurchasePlans from './screens/PurchasePlans.vue';
const PurchaseDetails = () => import('./screens/PurchaseDetails.vue');
const PurchasePricing = () => import('./screens/PurchasePricing.vue');
const Cutover = () => import('./screens/Cutover.vue');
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
const Receipts = () => import('./screens/Receipts.vue');
const CashFunds = () => import('./screens/CashFunds.vue');
const Handoffs = () => import('./screens/Handoffs.vue');
const HandoffActivity = () => import('./screens/HandoffActivity.vue');
const HandoffResolution = () => import('./screens/HandoffResolution.vue');
const DebtLedger = () => import('./screens/DebtLedger.vue');
const DebtOpening = () => import('./screens/DebtOpening.vue');
const DebtAdjustment = () => import('./screens/DebtAdjustment.vue');
const ReceiptAmountCorrection = () => import('./screens/ReceiptAmountCorrection.vue');
const ReceiptCustomerCorrection = () => import('./screens/ReceiptCustomerCorrection.vue');
const ReceiptCorrectionReview = () => import('./screens/ReceiptCorrectionReview.vue');
const Sales = () => import('./screens/Sales.vue');
const Returns = () => import('./screens/Returns.vue');
const SaleReversal = () => import('./screens/SaleReversal.vue');
const SalePriceCorrection = () => import('./screens/SalePriceCorrection.vue');
const SaleLegacyReview = () => import('./screens/SaleLegacyReview.vue');
const AdminSites = () => import('./screens/AdminSites.vue');
const AdminSuppliers = () => import('./screens/AdminSuppliers.vue');
const AdminReasons = () => import('./screens/AdminReasons.vue');
const AdminRoles = () => import('./screens/AdminRoles.vue');
const AdminEmployees = () => import('./screens/AdminEmployees.vue');
const OpeningStock = () => import('./screens/OpeningStock.vue');
const OpeningReview = () => import('./screens/OpeningReview.vue');
const OpeningResult = () => import('./screens/OpeningResult.vue');
const OpeningLine = () => import('./screens/OpeningLine.vue');
const InventoryLedger = () => import('./screens/InventoryLedger.vue');
const AccountPassword = () => import('./screens/AccountPassword.vue');
const UiStates = () => import('./screens/UiStates.vue');
const HeaderPreview = () => import('./screens/HeaderPreview.vue');
const NotificationInbox = () => import('./screens/NotificationInbox.vue');
const NotificationPreferences = () => import('./screens/NotificationPreferences.vue');
const NotificationStatus = () => import('./screens/NotificationStatus.vue');
const NotificationConnection = () => import('./screens/NotificationConnection.vue');
const NotificationDelivery = () => import('./screens/NotificationDelivery.vue');
const BroadcastList = () => import('./screens/BroadcastList.vue');
const BroadcastCompose = () => import('./screens/BroadcastCompose.vue');
const BroadcastReview = () => import('./screens/BroadcastReview.vue');
const BroadcastDetails = () => import('./screens/BroadcastDetails.vue');
const OperationalReport = () => import('./screens/OperationalReport.vue');
const ReportsHome = () => import('./screens/ReportsHome.vue');
const FinancialReport = () => import('./screens/FinancialReport.vue');
const ReportTimeFilter = () => import('./screens/ReportTimeFilter.vue');
const ReportExport = () => import('./screens/ReportExport.vue');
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
            : ['ST-031', 'ST-041', 'ST-042', 'ST-081'].includes(screen.id) ? Cutover
            : ['ST-004', 'ST-087'].includes(screen.id) ? BusinessPeriods : screen.id === 'ST-045' ? BusinessPeriodActions
            : ['ST-005', 'ST-092'].includes(screen.id) ? ProductCatalog : screen.id === 'ST-020' ? ProductDetails
            : screen.id === 'ST-006' ? Customers : screen.id === 'ST-019' ? CustomerDetails
            : ['ST-023','ST-047'].includes(screen.id) ? AccountPassword : screen.id === 'ST-038' ? UiStates : ['ST-090','ST-091'].includes(screen.id) ? HeaderPreview
            : ['ST-034','ST-072'].includes(screen.id) ? NotificationInbox : ['ST-035','ST-071'].includes(screen.id) ? NotificationPreferences : screen.id === 'ST-070' ? NotificationStatus : screen.id === 'ST-037' ? NotificationConnection : screen.id === 'ST-036' ? NotificationDelivery : screen.id === 'ST-066' ? BroadcastList : screen.id === 'ST-067' ? BroadcastCompose : screen.id === 'ST-068' ? BroadcastReview : screen.id === 'ST-069' ? BroadcastDetails
            : ['ST-048','ST-057','ST-058','ST-059','ST-060','ST-061'].includes(screen.id) ? OperationalReport : screen.id === 'ST-033' ? ReportsHome : ['ST-052','ST-053','ST-054','ST-055','ST-056','ST-089'].includes(screen.id) ? FinancialReport : screen.id === 'ST-063' ? ReportTimeFilter : screen.id === 'ST-062' ? ReportExport
            : screen.id === 'ST-028' ? Handoffs : screen.id === 'ST-064' ? HandoffActivity : screen.id === 'ST-084' ? HandoffResolution
            : screen.id === 'ST-026' ? CashFunds : screen.id === 'ST-030' ? DebtLedger : screen.id === 'ST-079' ? DebtOpening : screen.id === 'ST-080' ? DebtAdjustment
            : screen.id === 'ST-025' ? Receipts : screen.id === 'ST-073' ? ReceiptAmountCorrection : screen.id === 'ST-074' ? ReceiptCustomerCorrection : ['ST-039','ST-040','ST-075'].includes(screen.id) ? ReceiptCorrectionReview
            : screen.id === 'ST-024' ? Sales : screen.id === 'ST-014' ? Returns : screen.id === 'ST-076' ? SaleReversal : screen.id === 'ST-077' ? SalePriceCorrection : screen.id === 'ST-078' ? SaleLegacyReview
            : screen.id === 'ST-015' ? AdminSites : screen.id === 'ST-018' ? AdminSuppliers : screen.id === 'ST-021' ? AdminReasons : screen.id === 'ST-017' ? AdminRoles : ['ST-016', 'ST-046', 'ST-088'].includes(screen.id) ? AdminEmployees
            : ['ST-032', 'ST-085'].includes(screen.id) ? OpeningStock : screen.id === 'ST-043' ? OpeningReview : screen.id === 'ST-044' ? OpeningResult : screen.id === 'ST-051' ? OpeningLine : screen.id === 'ST-086' ? InventoryLedger
            : screen.id === 'ST-008' ? Inventory : screen.id === 'ST-012' ? InventoryAdjustment : screen.id === 'ST-013' ? InventoryAdjustmentHistory : screen.id === 'ST-065' ? InventoryLotMovements
            : screen.id === 'ST-007' ? CashReconciliation : screen.id === 'ST-027' ? CashCounts : ['ST-029', 'ST-082'].includes(screen.id) ? CashDeposits : screen.id === 'ST-083' ? CashDepositCancel
            : screen.id === 'ST-009' ? PurchaseCreate : screen.id === 'ST-010' ? PurchaseDetails : screen.id === 'ST-011' ? PurchaseDirect : screen.id === 'ST-049' ? PurchaseReceive : screen.id === 'ST-050' ? PurchaseReceiveReview : PendingScreen,
        meta: { screenId: screen.id, navigationId: screenNavigationId(screen.id), title: screen.id === 'ST-036' ? 'Trạng thái gửi thông báo hệ thống' : screen.id === 'ST-066' ? 'Thông báo tổng' : screen.id === 'ST-028' ? 'Bàn giao ca tại sạp' : screen.id === 'ST-064' ? 'Bàn giao · Hoạt động trong khoảng' : screen.id === 'ST-084' ? 'Giải quyết trách nhiệm bàn giao' : screen.id === 'ST-026' ? 'Quỹ tiền & Nguồn tiền' : screen.id === 'ST-030' ? 'Sổ nợ & Đối soát công nợ' : screen.id === 'ST-079' ? 'Khởi tạo nợ đầu khách sỉ' : screen.id === 'ST-080' ? 'Điều chỉnh công nợ' : screen.id === 'ST-025' ? 'Phiếu thu & Chi hoàn' : screen.id === 'ST-073' ? 'Sửa số tiền phiếu thu' : screen.id === 'ST-074' ? 'Sửa khách phần thu nợ' : ['ST-039','ST-040','ST-075'].includes(screen.id) ? 'Xem lại & Duyệt sửa phiếu thu' : screen.id === 'ST-024' ? 'Đơn bán toàn chợ' : screen.id === 'ST-014' ? 'Trả hàng & Cấn nợ' : screen.id === 'ST-076' ? 'Đảo toàn bộ đơn bán' : screen.id === 'ST-077' ? 'Sửa giá đơn ca kho cũ' : screen.id === 'ST-078' ? 'Hồ sơ cũ & Đối soát hủy đơn' : screen.id === 'ST-015' ? 'Quản trị Sạp' : screen.id === 'ST-018' ? 'Nhà cung cấp' : screen.id === 'ST-021' ? 'Danh mục Lý do' : screen.id === 'ST-017' ? 'Vai trò & Phân quyền' : screen.id === 'ST-088' ? 'Tạo tài khoản nhân viên' : ['ST-016', 'ST-046'].includes(screen.id) ? 'Sửa tài khoản & Đổi sạp' : ['ST-032', 'ST-085'].includes(screen.id) ? 'Tồn đầu sổ kho' : screen.id === 'ST-043' ? 'Xem lại tồn đầu' : screen.id === 'ST-044' ? 'Kết quả tồn đầu' : screen.id === 'ST-051' ? 'Thêm / Sửa dòng tồn đầu' : screen.id === 'ST-086' ? 'Sổ kho và lịch sử' : screen.id === 'ST-008' ? 'Tồn kho toàn chợ' : screen.id === 'ST-012' ? 'Điều chỉnh tồn' : screen.id === 'ST-013' ? 'Lịch sử điều chỉnh tồn' : screen.id === 'ST-065' ? 'Chi tiết biến động lô' : screen.id === 'ST-007' ? 'Đối soát quỹ & Phiếu thu' : screen.id === 'ST-027' ? 'Duyệt kiểm quỹ' : ['ST-029', 'ST-082'].includes(screen.id) ? 'Xác nhận tiền nộp' : screen.id === 'ST-083' ? 'Hủy phiếu nộp chưa giao' : screen.id === 'ST-006' ? 'Khách sỉ & Công nợ' : screen.id === 'ST-019' ? 'Hồ sơ khách hàng' : screen.id === 'ST-004' ? 'Quản lý kỳ vận hành' : screen.id === 'ST-045' ? 'Thao tác kỳ vận hành' : screen.id === 'ST-087' ? 'Chi tiết kỳ vận hành' : screen.id === 'ST-020' ? 'Chi tiết sản phẩm' : screen.id === 'ST-092' ? 'Thêm sản phẩm' : screen.id === 'ST-010' ? 'Chi tiết phiếu nhập' : screen.id === 'ST-009' ? 'Tạo phiếu nhập' : screen.label, ready: ['ST-031','ST-041','ST-042','ST-081','ST-023','ST-047','ST-038','ST-090','ST-091','ST-034','ST-035','ST-036','ST-037','ST-066','ST-067','ST-068','ST-069','ST-070','ST-071','ST-072','ST-048','ST-057','ST-058','ST-059','ST-060','ST-061','ST-033','ST-052','ST-053','ST-054','ST-055','ST-056','ST-089','ST-062','ST-063','ST-028','ST-064','ST-084','ST-026','ST-030','ST-079','ST-080','ST-025','ST-039','ST-040','ST-073','ST-074','ST-075','ST-014', 'ST-024', 'ST-076', 'ST-077', 'ST-078', 'ST-015', 'ST-016', 'ST-017', 'ST-018', 'ST-021', 'ST-046', 'ST-088', 'ST-032', 'ST-043', 'ST-044', 'ST-051', 'ST-085', 'ST-086', 'ST-008', 'ST-012', 'ST-013', 'ST-065', 'ST-001', 'ST-002', 'ST-003', 'ST-004', 'ST-005', 'ST-006', 'ST-007', 'ST-027', 'ST-029', 'ST-082', 'ST-083', 'ST-019', 'ST-009', 'ST-010', 'ST-011', 'ST-020', 'ST-045', 'ST-049', 'ST-050', 'ST-087', 'ST-092'].includes(screen.id) },
    })),
    { path: '/:pathMatch(.*)*', name: 'not-found', component: PendingScreen, meta: { title: 'Không tìm thấy màn hình', ready: false } },
];

export function createCrmRouter(history: RouterHistory = createWebHistory()) {
    return createRouter({ history, routes, scrollBehavior: () => ({ top: 0 }) });
}
