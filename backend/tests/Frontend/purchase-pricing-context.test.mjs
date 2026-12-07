import test from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'vite';
import { createMemoryHistory } from 'vue-router';
import { createRenderer, ssrContextKey } from 'vue';
import { fileURLToPath } from 'node:url';

test('pricing tabs, history and confirmation follow the document and routed filters', async () => {
    const vite = await createServer({ configFile: fileURLToPath(new URL('../../vite.ui.config.ts', import.meta.url)), server: { middlewareMode: true, hmr: false }, logLevel: 'error' });
    let app;
    const originalDocument = globalThis.document;
    globalThis.document = { getElementById: () => null };
    let dismissToast;
    try {
        const { createCrmRouter } = await vite.ssrLoadModule('/resources/js/ui/router.ts');
        const state = await vite.ssrLoadModule('/resources/js/ui/purchase-review.ts');
        ({ dismissToast } = await vite.ssrLoadModule('/resources/js/ui/state.ts'));
        const { default: Screen } = await vite.ssrLoadModule('/resources/js/ui/screens/PurchasePricing.vue');
        const router = createCrmRouter(createMemoryHistory());
        await router.push('/lot-costs?code=PN-0512-05');
        const renderer = createRenderer({ createElement: () => ({}), createText: () => ({}), createComment: () => ({}), setText() {}, setElementText() {}, insert() {}, remove() {}, patchProp() {}, parentNode: () => null, nextSibling: () => null });
        let context;
        app = renderer.createApp({ setup() { context = Screen.setup({}, { expose() {} }); return () => null; } }).use(router).provide(ssrContextKey, { modules: new Set() });
        app.mount({});
        assert.equal(context.pending.value.length, 1);
        assert.equal(context.closed.value.length, 1);
        assert.ok(context.scoped.value.every(row => row.plan.code === 'PN-0512-05'));
        const selected = context.visible.value[0];
        context.selected.value = new Set([selected.key]);
        Object.assign(context.drafts.value[selected.key], { cost: '12.000,1234', sale: '15.000', notes: 'Chốt theo NCC' });
        const before = JSON.stringify(state.purchaseRecords.value);
        await context.review();
        assert.equal(context.confirm.value, true);
        await router.push({ query: { code: 'PN-0512-05', site: '2' } });
        assert.equal(context.confirm.value, false, 'changing scope closes an obsolete confirmation');
        assert.equal(context.pending.value.length, 0);
        assert.equal(context.closed.value.length, 0);
        assert.equal(context.visible.value.length, 0);
        context.save();
        assert.equal(JSON.stringify(state.purchaseRecords.value), before);

        await router.push('/lot-costs?code=PN-0512-05');
        await context.review();
        context.save();
        assert.equal(context.pending.value.length, 0);
        assert.equal(context.closed.value.length, 2);
        assert.equal(context.scopedHistory.value.length, 1);
        assert.equal(context.scopedHistory.value[0].notes, 'Chốt theo NCC');
        const otherSupplier = context.closed.value.find(row => row.line.supplierId !== selected.line.supplierId).line.supplierId;
        await router.push({ query: { code: 'PN-0512-05', tab: 'closed', supplier: otherSupplier } });
        assert.equal(context.visible.value.length, 1);
        assert.equal(context.scopedHistory.value.length, 0, 'history cannot leak a different supplier into this view');
        assert.equal(context.allPlansLocation.value.query.supplier, otherSupplier);
        assert.equal(context.allPlansLocation.value.query.tab, 'closed');
        assert.equal(context.allPlansLocation.value.query.code, undefined);

        const navigate = () => new Promise(resolve => { const remove = router.afterEach(() => { remove(); resolve(); }); });
        const changed = navigate();
        context.site.value = '2';
        await changed;
        assert.equal(router.currentRoute.value.query.site, '2');
        assert.equal(router.currentRoute.value.query.code, 'PN-0512-05');
        assert.equal(context.visible.value.length, 0);
        const back = navigate(); router.back(); await back;
        assert.equal(context.site.value, 'all');
        assert.equal(context.supplier.value, otherSupplier);
        assert.equal(context.visible.value.length, 1);

        await router.push('/lot-costs?code=NO-SUCH-DOCUMENT&tab=closed');
        assert.equal(context.scoped.value.length, 0);
        assert.equal(context.scopedHistory.value.length, 0);
        await router.push('/lot-costs?code=PN-0512-05&code=PN-0312-01');
        assert.equal(context.scoped.value.length, 0, 'malformed repeated document query must not widen the scope');
        await router.push('/lot-costs?tab=unknown');
        assert.equal(context.visible.value.length, 0);
    } finally {
        dismissToast?.();
        app?.unmount();
        globalThis.document = originalDocument;
        await vite.close();
    }
});
