import { createRouter, createWebHistory, type RouterHistory, type RouteRecordRaw } from 'vue-router';
import { screenRoutes, screenNavigationId } from './screen-routes';
import Dashboard from './screens/Dashboard.vue';
import PurchasePlans from './screens/PurchasePlans.vue';
const PurchaseDetails = () => import('./screens/PurchaseDetails.vue');
const PurchasePricing = () => import('./screens/PurchasePricing.vue');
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
        component: screen.id === 'ST-001' ? Dashboard : screen.id === 'ST-002' ? PurchasePlans : screen.id === 'ST-003' ? PurchasePricing : screen.id === 'ST-009' ? PurchaseCreate : screen.id === 'ST-010' ? PurchaseDetails : screen.id === 'ST-011' ? PurchaseDirect : screen.id === 'ST-049' ? PurchaseReceive : screen.id === 'ST-050' ? PurchaseReceiveReview : PendingScreen,
        meta: { screenId: screen.id, navigationId: screenNavigationId(screen.id), title: screen.id === 'ST-010' ? 'Chi tiết phiếu nhập' : screen.id === 'ST-009' ? 'Tạo phiếu nhập' : screen.label, ready: ['ST-001', 'ST-002', 'ST-003', 'ST-009', 'ST-010', 'ST-011', 'ST-049', 'ST-050'].includes(screen.id) },
    })),
    { path: '/:pathMatch(.*)*', name: 'not-found', component: PendingScreen, meta: { title: 'Không tìm thấy màn hình', ready: false } },
];

export function createCrmRouter(history: RouterHistory = createWebHistory()) {
    return createRouter({ history, routes, scrollBehavior: () => ({ top: 0 }) });
}
