import test from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'vite';
import { createMemoryHistory } from 'vue-router';
import { createRenderer, nextTick, ssrContextKey } from 'vue';
import { fileURLToPath } from 'node:url';

test('bulk pricing confirms the reviewed values once and dismisses review when route or filters change', async () => {
    const vite = await createServer({ configFile: fileURLToPath(new URL('../../vite.ui.config.ts', import.meta.url)), server: { middlewareMode: true, hmr: false }, logLevel: 'error' });
    let app;
    try {
        const { createCrmRouter } = await vite.ssrLoadModule('/resources/js/ui/router.ts');
        const state = await vite.ssrLoadModule('/resources/js/ui/purchase-review.ts');
        const { default: Screen } = await vite.ssrLoadModule('/resources/js/ui/screens/PurchasePricing.vue');
        const router = createCrmRouter(createMemoryHistory());
        await router.push({ name: 'ST-003', query: { code: 'PN-0512-05' } });
        let context;
        const renderer = createRenderer({ createElement: () => ({}), createText: () => ({}), createComment: () => ({}), setText() {}, setElementText() {}, insert() {}, remove() {}, patchProp() {}, parentNode: () => null, nextSibling: () => null });
        app = renderer.createApp({ setup() { context = Screen.setup({}, { expose() {} }); return () => null; } }).use(router).provide(ssrContextKey, { modules: new Set() });
        app.mount({});
        const row = context.visible.value[0];
        context.toggle(row.key);
        Object.assign(context.drafts.value[row.key], { cost: '8000', sale: '12000', notes: 'Reviewed price' });
        await context.review();
        assert.equal(context.reviewLines.value[0].productName, row.line.productName);
        assert.equal(context.reviewLines.value[0].supplierName, row.line.supplierName);
        context.drafts.value[row.key].sale = '99999';
        context.save();
        assert.equal(state.purchasePricingHistory.value[0].sale, '12000.0000', 'confirmation applies precisely the values shown in review');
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
