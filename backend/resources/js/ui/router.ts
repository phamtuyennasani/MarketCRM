import { createRouter, createWebHistory, type RouterHistory, type RouteRecordRaw } from 'vue-router';
import { screenRoutes, screenNavigationId } from './screen-routes';
import Dashboard from './screens/Dashboard.vue';
import PurchasePlans from './screens/PurchasePlans.vue';
import PendingScreen from './screens/PendingScreen.vue';

export const routes: RouteRecordRaw[] = [
    { path: '/', redirect: { name: 'ST-001' } },
    { path: '/crm', redirect: { name: 'ST-001' } },
    ...['/crm.html', '/crm-ui/crm.html'].map(path => ({ path, redirect: (to: { hash: string }) => ({ name: screenRoutes.find(screen => `#${screen.id}` === to.hash)?.id ?? 'ST-001' }) })),
    ...screenRoutes.map(screen => ({
        path: screen.path, name: screen.id,
        component: screen.id === 'ST-001' ? Dashboard : screen.id === 'ST-002' ? PurchasePlans : PendingScreen,
        meta: { screenId: screen.id, navigationId: screenNavigationId(screen.id), title: screen.label, ready: screen.id === 'ST-001' || screen.id === 'ST-002' },
    })),
    { path: '/:pathMatch(.*)*', name: 'not-found', component: PendingScreen, meta: { title: 'Không tìm thấy màn hình', ready: false } },
];

export function createCrmRouter(history: RouterHistory = createWebHistory()) {
    return createRouter({ history, routes, scrollBehavior: () => ({ top: 0 }) });
}
