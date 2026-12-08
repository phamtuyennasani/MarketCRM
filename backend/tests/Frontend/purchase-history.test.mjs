import test from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'vite';
import { createSSRApp, createRenderer, ssrContextKey } from 'vue';
import { renderToString } from '@vue/server-renderer';
import { createMemoryHistory } from 'vue-router';
import { fileURLToPath } from 'node:url';

test('receipt history preserves each delivery outcome and prices after a subsequent delivery and price change', async () => {
    const vite = await createServer({ configFile: fileURLToPath(new URL('../../vite.ui.config.ts', import.meta.url)), server: { middlewareMode: true, hmr: false }, logLevel: 'error' });
    let app;
    try {
        const state = await vite.ssrLoadModule('/resources/js/ui/purchase-review.ts');
        const context = await vite.ssrLoadModule('/resources/js/ui/purchase-receipt-context.ts');
        const { createCrmRouter } = await vite.ssrLoadModule('/resources/js/ui/router.ts');
        const { default: Screen } = await vite.ssrLoadModule('/resources/js/ui/screens/PurchaseReceiveReview.vue');
        const plan = state.purchaseRecords.value.find(row => row.code === 'PN-0312-01');
        const line = plan.lines.find(row => row.planned > (row.received ?? 0));
        const receive = (ref, quantity, cost) => {
            state.prepareReceiptReview(plan.code, { deliveryRef: ref, notes: 'Giữ nguyên chứng từ', excessReason: '', lines: [{ id: line.id, selected: true, quantity, cost, condition: 'HOLD' }] });
            return state.confirmReceiptReview(state.receiptReview.value);
        };
        const first = receive('LG-HISTORY-ONE', '1', '0');
        const second = receive('LG-HISTORY-TWO', '3', '14500.1234');
        assert.deepEqual(first.outcome, { remaining: 3000, excess: 0 });
        assert.deepEqual(second.outcome, { remaining: 0, excess: 0 });
        state.savePricesReview(plan.code, plan.lines.map(row => ({ id: row.id, cost: '19000', sale: '23000' })));
        const frozen = JSON.stringify([state.purchaseRecords.value, state.purchaseReceipts.value]);
        const router = createCrmRouter(createMemoryHistory());
        await router.push(context.duplicatePurchaseReceiptLink(plan.code, ' lg-history-one ', state.purchaseReceipts.value));
        const render = () => renderToString(createSSRApp(Screen).use(router));
        const html = await render();
        assert.match(html, /Chi tiết phiếu thực nhận/);
        assert.match(html, /Còn chờ 3 kg/);
        assert.match(html, /0đ/);
        assert.doesNotMatch(html, /14\.500|19\.000|Xác nhận Ghi sổ/);
        assert.match(html, new RegExp(first.lines[0].lotCode));
        assert.doesNotMatch(html, new RegExp(second.lines[0].lotCode));
        let screen;
        const renderer = createRenderer({ createElement: () => ({}), createText: () => ({}), createComment: () => ({}), setText() {}, setElementText() {}, insert() {}, remove() {}, patchProp() {}, parentNode: () => null, nextSibling: () => null });
        app = renderer.createApp({ setup() { screen = Screen.setup({}, { expose() {} }); return () => null; } }).use(router).provide(ssrContextKey, { modules: new Set() });
        app.mount({});
        screen.confirm();
        assert.equal(JSON.stringify([state.purchaseRecords.value, state.purchaseReceipts.value]), frozen, 'history cannot reapply an existing receipt');
        await router.push({ name: 'ST-050', query: { code: plan.code, receipt: second.code } });
        const secondHtml = await render();
        assert.match(secondHtml, /Đã nhận đủ/);
        assert.match(secondHtml, /14\.500,1234đ/);
        assert.doesNotMatch(secondHtml, /Còn chờ 3 kg/);
        assert.equal(JSON.stringify([state.purchaseRecords.value, state.purchaseReceipts.value]), frozen);
        await router.push({ name: 'ST-010', params: { code: plan.code } });
        const details = await renderToString(createSSRApp(router.currentRoute.value.matched.at(-1).components.default).use(router));
        assert.match(details, new RegExp(`receipt=${first.code}`));
        assert.match(details, new RegExp(`receipt=${second.code}`));
    } finally { app?.unmount(); await vite.close(); }
});

test('invalid historical URLs cannot reveal another document or fall back to a prepared review', async () => {
    const vite = await createServer({ configFile: fileURLToPath(new URL('../../vite.ui.config.ts', import.meta.url)), server: { middlewareMode: true, hmr: false }, logLevel: 'error' });
    try {
        const state = await vite.ssrLoadModule('/resources/js/ui/purchase-review.ts');
        const { historicalPurchaseReceipt } = await vite.ssrLoadModule('/resources/js/ui/purchase-receipt-context.ts');
        const { createCrmRouter } = await vite.ssrLoadModule('/resources/js/ui/router.ts');
        const router = createCrmRouter(createMemoryHistory());
        const plan = state.purchaseRecords.value.find(row => row.code === 'PN-0312-01');
        const line = plan.lines.find(row => row.planned > (row.received ?? 0));
        state.prepareReceiptReview(plan.code, { deliveryRef: 'LG-HISTORY-READY', notes: '', excessReason: '', lines: [{ id: line.id, selected: true, quantity: '1', cost: '', condition: 'SELLABLE' }] });
        const event = state.purchaseReceipts.value.find(row => row.planCode === plan.code);
        const before = JSON.stringify([state.purchaseRecords.value, state.purchaseReceipts.value]);
        for (const query of [
            { code: plan.code, receipt: 'UNKNOWN' }, { code: 'PN-0512-05', receipt: event.code },
            { code: [plan.code, 'PN-0512-05'], receipt: event.code }, { code: plan.code, receipt: [event.code, event.code] },
            { code: plan.code, receipt: '' },
        ]) {
            await router.push({ name: 'ST-050', query });
            const html = await renderToString(createSSRApp(router.currentRoute.value.matched.at(-1).components.default).use(router));
            assert.match(html, /Không tìm thấy phiếu thực nhận/);
            assert.doesNotMatch(html, /LG-HISTORY-READY|LO-DEMO|Xác nhận Ghi sổ/);
        }
        assert.equal(historicalPurchaseReceipt(plan.code, event.code, [{ ...event, siteId: '6' }], state.purchaseRecords.value), undefined);
        assert.equal(JSON.stringify([state.purchaseRecords.value, state.purchaseReceipts.value]), before);
        await router.push({ name: 'ST-050', query: { code: plan.code } });
        const html = await renderToString(createSSRApp(router.currentRoute.value.matched.at(-1).components.default).use(router));
        assert.match(html, /LG-HISTORY-READY/);
        assert.match(html, /Xác nhận Ghi sổ/);
    } finally { await vite.close(); }
});
