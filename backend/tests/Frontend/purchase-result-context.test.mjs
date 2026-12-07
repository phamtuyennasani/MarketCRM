import test from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'vite';
import { createMemoryHistory } from 'vue-router';
import { createRenderer, nextTick, ssrContextKey } from 'vue';
import { fileURLToPath } from 'node:url';
import { createSSRApp } from 'vue';
import { renderToString } from '@vue/server-renderer';

test('bulk pricing confirms the reviewed values once and dismisses review when route or filters change', async () => {
    const vite = await createServer({ configFile: fileURLToPath(new URL('../../vite.ui.config.ts', import.meta.url)), server: { middlewareMode: true, hmr: false }, logLevel: 'error' });
    let app;
    try {
        const { createCrmRouter } = await vite.ssrLoadModule('/resources/js/ui/router.ts');
        const state = await vite.ssrLoadModule('/resources/js/ui/purchase-review.ts');
        // Exercise two pending rows in one document, independently of the
        // approved example which has only one remaining price to close.
        const source = state.purchaseRecords.value.find(row => row.code === 'PN-0512-05');
        source.lines[0].salePrice = null;
        source.lines[0].salesFreightClosed = false;
        const { default: Screen } = await vite.ssrLoadModule('/resources/js/ui/screens/PurchasePricing.vue');
        const router = createCrmRouter(createMemoryHistory());
        await router.push({ name: 'ST-003', query: { code: 'PN-0512-05' } });
        let context;
        const renderer = createRenderer({ createElement: () => ({}), createText: () => ({}), createComment: () => ({}), setText() {}, setElementText() {}, insert() {}, remove() {}, patchProp() {}, parentNode: () => null, nextSibling: () => null });
        app = renderer.createApp({ setup() { context = Screen.setup({}, { expose() {} }); return () => null; } }).use(router).provide(ssrContextKey, { modules: new Set() });
        app.mount({});
        const row = context.visible.value[0];
        context.toggle(row.key);
        Object.assign(context.drafts.value[row.key], { cost: '8.000,1234', sale: '12.000', notes: 'Reviewed price' });
        await context.review();
        assert.equal(context.reviewLines.value[0].productName, row.line.productName);
        assert.equal(context.reviewLines.value[0].supplierName, row.line.supplierName);
        assert.equal(context.reviewLines.value[0].cost, '8000,1234');
        assert.equal(context.reviewLines.value[0].sale, '12000,0000');
        context.drafts.value[row.key].sale = '99999';
        context.save();
        assert.equal(state.purchasePricingHistory.value[0].sale, '12000.0000', 'confirmation applies precisely the values shown in review');
        assert.equal(state.purchasePricingHistory.value[0].cost, '8000.1234');
        const count = state.purchasePricingHistory.value.length;
        context.save();
        assert.equal(state.purchasePricingHistory.value.length, count);
        await nextTick();
        const next = context.visible.value[0];
        context.toggle(next.key);
        Object.assign(context.drafts.value[next.key], { cost: '0', sale: '1' });
        await context.review();
        assert.equal(context.confirm.value, true);
        context.site.value = '2';
        assert.equal(context.confirm.value, false);
        assert.deepEqual(context.reviewLines.value, []);
        context.site.value = 'all';
        await context.review();
        assert.equal(context.confirm.value, true);
        await router.push({ name: 'ST-003', query: { code: 'PN-0312-01' } });
        assert.equal(context.confirm.value, false);
        context.save();
        assert.equal(state.purchasePricingHistory.value.length, count, 'a dismissed review cannot save another document');
    } finally { app?.unmount(); await vite.close(); }
});

test('a reused receipt review screen shows only the result of the current review and document', async () => {
    const vite = await createServer({ configFile: fileURLToPath(new URL('../../vite.ui.config.ts', import.meta.url)), server: { middlewareMode: true, hmr: false }, logLevel: 'error' });
    let app;
    try {
        const { createCrmRouter } = await vite.ssrLoadModule('/resources/js/ui/router.ts');
        const reviewState = await vite.ssrLoadModule('/resources/js/ui/purchase-review.ts');
        const { default: Screen } = await vite.ssrLoadModule('/resources/js/ui/screens/PurchaseReceiveReview.vue');
        const router = createCrmRouter(createMemoryHistory());
        const plan = reviewState.purchaseRecords.value.find(row => row.status === 'short' && row.siteId === '1');
        const line = plan.lines.find(row => row.planned > (row.received ?? 0));
        const prepare = ref => reviewState.prepareReceiptReview(plan.code, { deliveryRef: ref, notes: '', excessReason: '', lines: [{ id: line.id, selected: true, quantity: '1', condition: 'SELLABLE', cost: '' }] });
        await router.push({ name: 'ST-050', query: { code: plan.code } });
        prepare('LG-CONTEXT-TEST-A');
        let context;
        const renderer = createRenderer({
            createElement: () => ({}), createText: () => ({}), createComment: () => ({}),
            setText() {}, setElementText() {}, insert() {}, remove() {}, patchProp() {},
            parentNode: () => null, nextSibling: () => null,
        });
        app = renderer.createApp({ setup() { context = Screen.setup({}, { expose() {} }); return () => null; } }).use(router).provide(ssrContextKey, { modules: new Set() });
        app.mount({});
        assert.equal(context.posted.value, undefined);
        context.confirm();
        assert.equal(context.posted.value.deliveryRef, 'LG-CONTEXT-TEST-A');
        const count = reviewState.purchaseReceipts.value.length;
        context.confirm();
        assert.equal(reviewState.purchaseReceipts.value.length, count, 'repeat confirmation cannot create another receipt');
        context.error.value = 'Previous review error';
        prepare('LG-CONTEXT-TEST-B');
        await nextTick();
        assert.equal(context.posted.value, undefined, 'new review must not display the preceding receipt result');
        assert.equal(context.error.value, '');
        await router.push({ name: 'ST-050', query: { code: 'UNKNOWN' } });
        assert.equal(context.current.value, null);
        assert.equal(context.posted.value, undefined, 'a different URL must not expose another document result');
    } finally { app?.unmount(); await vite.close(); }
});

test('purchase screens keep unreceived, empty and received states distinct and focus invalid receipt costs', async () => {
    const vite = await createServer({ configFile: fileURLToPath(new URL('../../vite.ui.config.ts', import.meta.url)), server: { middlewareMode: true, hmr: false }, logLevel: 'error' });
    let app;
    const previousDocument = globalThis.document;
    let focused = '';
    globalThis.document = { getElementById: id => ({ focus() { focused = id; } }) };
    try {
        const { createCrmRouter } = await vite.ssrLoadModule('/resources/js/ui/router.ts');
        const state = await vite.ssrLoadModule('/resources/js/ui/purchase-review.ts');
        const { dismissToast } = await vite.ssrLoadModule('/resources/js/ui/state.ts');
        const router = createCrmRouter(createMemoryHistory());
        const renderCurrent = () => renderToString(createSSRApp(router.currentRoute.value.matched.at(-1).components.default).use(router));
        await router.push('/purchase-plans/details/KH-0512-06');
        assert.match(await renderCurrent(), /Chưa phát hành, chưa ghi nhận tồn kho/);
        const draft = state.purchaseRecords.value.find(plan => plan.code === 'KH-0512-06');
        draft.lines = [];
        const empty = await renderCurrent();
        assert.match(empty, /Thêm sản phẩm trước khi phát hành/);
        assert.doesNotMatch(empty, /Đã nhận đủ hàng trên phiếu/);
        await router.push('/purchase-plans/details/PN-0512-04');
        const waiting = await renderCurrent();
        assert.match(waiting, /Sạp chưa kiểm nhận hàng trên phiếu/);
        assert.doesNotMatch(waiting, /Chờ nhận bù hoặc đóng thiếu riêng/);
        await router.push('/purchase-plans/details/PN-0312-01');
        assert.match(await renderCurrent(), /Chờ nhận bù hoặc đóng thiếu riêng/);
        await router.push('/purchase-plans/details/PN-0512-05');
        assert.match(await renderCurrent(), /Đã nhận đủ hàng trên phiếu/);
        await router.push('/purchase-plans');
        state.purchaseRecords.value = state.purchaseRecords.value.filter(plan => plan.code === 'PN-0512-03');
        assert.match(await renderCurrent(), /Đã nhận đủ/);
        assert.doesNotMatch(await renderCurrent(), /Đã nhận hàng/);

        const { purchasePlans } = await vite.ssrLoadModule('/resources/js/ui/fixtures/purchase-plans.ts');
        state.purchaseRecords.value = structuredClone(purchasePlans);
        await router.push('/purchase-plans/receive?code=PN-0312-01');
        const { default: Screen } = await vite.ssrLoadModule('/resources/js/ui/screens/PurchaseReceive.vue');
        let context;
        const renderer = createRenderer({ createElement: () => ({}), createText: () => ({}), createComment: () => ({}), setText() {}, setElementText() {}, insert() {}, remove() {}, patchProp() {}, parentNode: () => null, nextSibling: () => null });
        app = renderer.createApp({ setup() { context = Screen.setup({}, { expose() {} }); return () => null; } }).use(router).provide(ssrContextKey, { modules: new Set() });
        app.mount({});
        const line = context.inputs.value.find(input => input.selected);
        context.reference.value = 'LG-UI-INVALID-COST';
        line.cost = '-1';
        const before = JSON.stringify(state.purchaseRecords.value);
        await context.review();
        assert.equal(focused, `receive-cost-${line.id}`);
        assert.equal(context.errorField.value, focused);
        assert.equal(router.currentRoute.value.name, 'ST-049');
        const invalid = await renderCurrent();
        assert.match(invalid, new RegExp(`id="receive-cost-${line.id}"`));
        assert.equal(JSON.stringify(state.purchaseRecords.value), before);
        dismissToast();
    } finally {
        app?.unmount();
        globalThis.document = previousDocument;
        await vite.close();
    }
});
