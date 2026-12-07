import test from 'node:test';
import assert from 'node:assert/strict';
import { fileURLToPath } from 'node:url';
import { createServer } from 'vite';
import { createMemoryHistory } from 'vue-router';
import { createServer as createHttpServer } from 'node:http';
import { once } from 'node:events';
import { createSSRApp } from 'vue';
import { renderToString } from '@vue/server-renderer';

test('frontend routes resolve real URLs, context, browser history and missing screens', async t => {
    const server = await createServer({ configFile: fileURLToPath(new URL('../../vite.ui.config.ts', import.meta.url)), server: { middlewareMode: true, hmr: false }, logLevel: 'error' });
    try {
        const { createCrmRouter } = await server.ssrLoadModule('/resources/js/ui/router.ts');
        const router = createCrmRouter(createMemoryHistory());
        await t.test('every catalog screen has a unique named URL', () => {
            const records = router.getRoutes().filter(route => route.meta.screenId);
            assert.equal(records.length, 91);
            assert.equal(new Set(records.map(route => route.path)).size, 91);
            for (const route of records) {
                const resolved = router.resolve({ name: route.name });
                assert.ok(resolved.path.startsWith('/'));
                assert.ok(!resolved.path.startsWith('/crm/'));
                assert.equal(router.resolve(resolved.path).name, route.name);
                assert.ok(!resolved.href.includes('#'));
            }
        });
        await t.test('Dashboard and purchase plans resolve to implemented components', async () => {
            await router.push('/dashboard');
            assert.equal(router.currentRoute.value.name, 'ST-001');
            assert.equal(router.currentRoute.value.meta.ready, true);
            await router.push('/purchase-plans');
            assert.equal(router.currentRoute.value.name, 'ST-002');
            assert.equal(router.currentRoute.value.meta.ready, true);
        });
        await t.test('detail links preserve the document code and requested action', async () => {
            await router.push({ name: 'ST-010', params: { code: 'PN-0312-01' }, query: { action: 'close-short' } });
            assert.equal(router.currentRoute.value.fullPath, '/purchase-plans/details/PN-0312-01?action=close-short');
            assert.equal(router.currentRoute.value.meta.navigationId, 'ST-002');
            assert.equal(router.currentRoute.value.meta.ready, true);
        });
        await t.test('bulk pricing route renders received lines, search filters and document links', async () => {
            const pricingRouter = createCrmRouter(createMemoryHistory());
            await pricingRouter.push('/lot-costs?code=PN-0312-01');
            assert.equal(pricingRouter.currentRoute.value.name, 'ST-003');
            assert.equal(pricingRouter.currentRoute.value.meta.ready, true);
            const html = await renderToString(createSSRApp(pricingRouter.currentRoute.value.matched.at(-1).components.default).use(pricingRouter));
            assert.ok(html.includes('Chờ chốt giá phiếu nhập'));
            assert.ok(html.includes('Chọn tất cả dòng đang hiển thị'));
            assert.ok(html.includes('pricing-supplier') && html.includes('pricing-site'));
            assert.ok(html.includes('/purchase-plans/details/PN-0312-01'));
            assert.ok(!html.includes('KH-0512-06'));
        });
        await t.test('Back and Forward restore the route and document context', async () => {
            const moved = () => new Promise(resolve => { const remove = router.afterEach(() => { remove(); resolve(); }); });
            const back = moved(); router.back(); await back;
            assert.equal(router.currentRoute.value.name, 'ST-002');
            const forward = moved(); router.forward(); await forward;
            assert.equal(router.currentRoute.value.params.code, 'PN-0312-01');
            assert.equal(router.currentRoute.value.query.action, 'close-short');
        });
        await t.test('legacy entry URLs redirect and unknown paths have an explicit fallback', async () => {
            await router.push('/crm.html#ST-002');
            assert.equal(router.currentRoute.value.path, '/purchase-plans');
            await router.push('/no-such-screen');
            assert.equal(router.currentRoute.value.name, 'not-found');
            assert.equal(router.currentRoute.value.meta.ready, false);
        });
        await t.test('received UI exposes price editing while unreceived UI exposes product actions', async () => {
            const renderCurrent = () => renderToString(createSSRApp(router.currentRoute.value.matched.at(-1).components.default).use(router));
            await router.push('/purchase-plans');
            const list = await renderCurrent();
            assert.ok(list.includes('Xóa phiếu KH-0512-06'));
            assert.ok(!list.includes('Xóa phiếu PN-0512-05'));
            assert.ok(list.includes('Sửa / Phát hành') && list.includes('Đóng thiếu'));
            const header = list.match(/<thead>([\s\S]*?)<\/thead>/)[1];
            assert.equal((header.match(/scope="col"/g) ?? []).length, 7);
            assert.ok(header.includes('NCC theo mặt hàng') && header.includes('Dự kiến / Nhận') && header.includes('Chốt cước'));
            assert.ok(list.includes('Hiển thị 1–5 / 14'));
            assert.ok(list.includes('Vốn: Đã chốt (3/3)'));
            assert.ok(list.includes('Bán: Chưa chốt (2/3)'));
            assert.ok(list.includes('aria-label="Trang 3"'));
            assert.ok(!list.includes('crm-purchase-kpi__icon'));
            await router.push('/purchase-plans/create');
            assert.equal(router.currentRoute.value.meta.ready, true);
            const create = await renderCurrent();
            assert.ok(create.includes('Nhà cung cấp dòng 1'));
            assert.ok(create.includes('Xem lại &amp; Phát hành'));
            await router.push('/purchase-plans/details/KH-0512-06');
            const draft = await renderCurrent();
            assert.ok(draft.includes('crm-purchase-product-actions'));
            assert.ok(draft.includes('Phát hành chờ sạp nhận'));
            assert.ok(!draft.includes('Cập nhật giá vốn / giá bán'));
            await router.push('/purchase-plans/details/PN-0512-05');
            const received = await renderCurrent();
            assert.ok(received.includes('Cập nhật giá vốn / giá bán'));
            assert.ok(!received.includes('crm-purchase-product-actions'));
            assert.ok(!received.includes('Phát hành chờ sạp nhận'));
        });
        await t.test('purchase group routes render real forms, explicit empty states and receipt result only after confirmation', async () => {
            const renderCurrent = () => renderToString(createSSRApp(router.currentRoute.value.matched.at(-1).components.default).use(router));
            await router.push('/goods-receipts/create');
            assert.equal(router.currentRoute.value.meta.ready, true);
            const direct = await renderCurrent();
            assert.ok(direct.includes('Biểu mẫu nhập kho trực tiếp') && direct.includes('Mã lần giao'));
            await router.push('/purchase-plans/receive');
            assert.equal(router.currentRoute.value.meta.ready, true);
            assert.ok((await renderCurrent()).includes('Chọn kế hoạch cần nhận'));
            await router.push('/purchase-plans/receive?code=missing');
            assert.ok((await renderCurrent()).includes('Không tìm thấy phiếu nhập'));
            await router.push('/purchase-plans/receive?code=PN-0312-01');
            const receive = await renderCurrent();
            assert.ok(receive.includes('Kg thực nhận Su su') || receive.includes('Kg thực nhận'));
            assert.ok(receive.includes('Xem lại trước khi ghi sổ'));
            await router.push('/purchase-plans/receive/review?code=PN-0312-01');
            assert.equal(router.currentRoute.value.meta.ready, true);
            assert.ok((await renderCurrent()).includes('Chưa có lần nhận để xem lại'));
        });
        await t.test('receipt review route carries the exact document and never displays an early success', async () => {
            const state = await server.ssrLoadModule('/resources/js/ui/purchase-review.ts');
            const oldRows = state.purchaseRecords.value, oldEvents = state.purchaseReceipts.value, oldReview = state.receiptReview.value;
            const renderCurrent = () => renderToString(createSSRApp(router.currentRoute.value.matched.at(-1).components.default).use(router));
            try {
                const plan = oldRows.find(row => row.status === 'waiting' && row.siteId === '2');
                state.prepareReceiptReview(plan.code, { deliveryRef: 'LG-SSR-REVIEW', notes: 'Nhận từng phần', excessReason: '', lines: plan.lines.map((line, index) => ({ id: line.id, selected: index === 0, quantity: '1', condition: 'HOLD', cost: '' })) });
                await router.push({ name: 'ST-050', query: { code: plan.code } });
                const before = await renderCurrent();
                assert.ok(before.includes(plan.code) && before.includes('LG-SSR-REVIEW'));
                assert.ok(before.includes('Chưa ghi sổ'));
                assert.ok(!before.includes('PTN-DEMO-'));
                const result = state.confirmReceiptReview(state.receiptReview.value);
                const after = await renderCurrent();
                assert.ok(after.includes(result.code));
                assert.ok(after.includes('Đã xác nhận · Mô phỏng'));
                assert.equal(state.purchaseRecords.value.find(row => row.code === plan.code).lines[0].received, 1000);
            } finally {
                state.purchaseRecords.value = oldRows; state.purchaseReceipts.value = oldEvents; state.receiptReview.value = oldReview;
            }
        });
    } finally { await server.close(); }
});

test('direct entry and reload URLs receive the frontend HTML without a backend', async () => {
    const vite = await createServer({ configFile: fileURLToPath(new URL('../../vite.ui.config.ts', import.meta.url)), server: { middlewareMode: true, hmr: false }, logLevel: 'error' });
    const http = createHttpServer(vite.middlewares);
    try {
        http.listen(0, '127.0.0.1');
        await once(http, 'listening');
        const base = `http://127.0.0.1:${http.address().port}`;
        for (const path of ['/dashboard', '/purchase-plans', '/purchase-plans/create', '/goods-receipts/create', '/purchase-plans/receive', '/purchase-plans/receive/review', '/purchase-plans/details/PN-0312-01?action=close-short', '/lot-costs', '/business-periods', '/business-periods/actions?period=KY-0312', '/business-periods/review?period=KY-0312&site=2', '/products', '/products/create', '/products/details/product-2', '/no-such-screen']) {
            const response = await fetch(base + path, { headers: { Accept: 'text/html' } });
            assert.equal(response.status, 200, path);
            assert.match(await response.text(), /resources\/js\/ui\/main.ts/);
        }
        const module = await fetch(base + '/resources/js/ui/main.ts');
        assert.equal(module.status, 200);
        assert.match(await module.text(), /createCrmRouter/);
    } finally {
        http.closeAllConnections();
        await new Promise(resolve => http.close(resolve));
        await vite.close();
    }
});
