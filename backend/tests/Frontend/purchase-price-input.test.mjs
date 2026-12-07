import test from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'vite';
import { createMemoryHistory } from 'vue-router';
import { createRenderer, ssrContextKey } from 'vue';
import { fileURLToPath } from 'node:url';
import { purchasePriceFromInput, purchasePriceToInput, purchasePriceToDraft } from '../../resources/js/ui/purchase-price-input.ts';

test('Vietnamese purchase prices distinguish grouping, decimals, empty and zero without float rounding', () => {
    for (const [input, expected] of [['12.000', '12000.0000'], ['12000', '12000.0000'], ['12.000,1234', '12000.1234'], ['0', '0.0000'], ['0,0001', '0.0001'], ['99.999.999.999.999,9999', '99999999999999.9999']]) {
        assert.equal(purchasePriceFromInput(input), expected);
        assert.equal(purchasePriceFromInput(purchasePriceToInput(expected)), expected);
        assert.equal(purchasePriceToDraft(input), expected.replace('.', ','));
    }
    assert.equal(purchasePriceFromInput('  '), null);
    assert.equal(purchasePriceToInput(null), '');
    assert.equal(purchasePriceToDraft(''), '');
    for (const input of ['12.50', '1.23.000', '1,00000', '12,000.50', '-1', '1e4', 'NaN', '100.000.000.000.000', '0012']) assert.throws(() => purchasePriceFromInput(input), input);
});

test('all purchase entry points convert displayed prices before creating, receiving or saving a document', async () => {
    const vite = await createServer({ configFile: fileURLToPath(new URL('../../vite.ui.config.ts', import.meta.url)), server: { middlewareMode: true, hmr: false }, logLevel: 'error' });
    let app;
    const apps = [];
    const originalDocument = globalThis.document;
    globalThis.document = { getElementById: () => null, querySelector: () => null };
    try {
        const { createCrmRouter } = await vite.ssrLoadModule('/resources/js/ui/router.ts');
        const state = await vite.ssrLoadModule('/resources/js/ui/purchase-review.ts');
        const { activeProductOptions } = await vite.ssrLoadModule('/resources/js/ui/product-review.ts');
        const { productSuppliers } = await vite.ssrLoadModule('/resources/js/ui/fixtures/products.ts');
        const { dismissToast } = await vite.ssrLoadModule('/resources/js/ui/state.ts');
        const router = createCrmRouter(createMemoryHistory());
        const renderer = createRenderer({ createElement: () => ({}), createText: () => ({}), createComment: () => ({}), setText() {}, setElementText() {}, insert() {}, remove() {}, patchProp() {}, parentNode: () => null, nextSibling: () => null });
        const mount = async (file, props = {}) => {
            const { default: Screen } = await vite.ssrLoadModule(file);
            let context;
            app = renderer.createApp({ setup() { context = Screen.setup(props, { expose() {} }); return () => null; } }).use(router).provide(ssrContextKey, { modules: new Set() });
            app.mount({});
            apps.push(app);
            return context;
        };
        for (const direct of [false, true]) {
            await router.push(direct ? '/goods-receipts/create' : '/purchase-plans/create');
            const context = await mount('/resources/js/ui/components/PurchaseDocumentForm.vue', { direct });
            context.reference.value = direct ? 'LG-DEMO-LOCALIZED' : 'KH-DEMO-LOCALIZED';
            context.siteId.value = '1'; context.date.value = new Date(2026, 11, 8);
            const product = activeProductOptions.value[0], supplier = productSuppliers[0];
            Object.assign(context.lines.value[0], { productId: product.id, supplierId: supplier.id, quantity: '2,5', cost: '12.000,1234', sale: '15.000' });
            await context.submit(direct);
            if (direct) { assert.equal(context.preview.value.lines[0].costPrice, '12000.1234'); await context.save(context.preview.value); }
            const saved = state.purchaseRecords.value.find(row => row.code === router.currentRoute.value.params.code);
            assert.equal(saved.lines[0].costPrice, '12000.1234');
            assert.equal(saved.lines[0].salePrice, '15000.0000');
            assert.equal(saved.lines[0].planned, 2500);
        }
        await router.push('/purchase-plans/details/PN-0512-05');
        const detail = await mount('/resources/js/ui/screens/PurchaseDetails.vue');
        const original = JSON.parse(JSON.stringify(state.purchaseRecords.value.find(row => row.code === 'PN-0512-05')));
        for (const value of Object.values(detail.prices.value)) Object.assign(value, { cost: '18.000,0001', sale: '22.000' });
        await detail.savePrices();
        assert.equal(detail.priceError.value, false, detail.priceErrorText.value);
        const updated = state.purchaseRecords.value.find(row => row.code === original.code);
        updated.lines.forEach((line, index) => {
            assert.equal(line.costPrice, '18000.0001'); assert.equal(line.salePrice, '22000.0000');
            assert.equal(line.received, original.lines[index].received); assert.equal(line.productId, original.lines[index].productId);
        });
        await router.push('/purchase-plans/receive?code=PN-0312-01');
        const receive = await mount('/resources/js/ui/screens/PurchaseReceive.vue');
        receive.reference.value = 'LG-DEMO-LOCALIZED-RECEIVE';
        receive.inputs.value.filter(line => line.selected).forEach(line => { line.cost = '14.500,1234'; });
        const before = JSON.stringify(state.purchaseRecords.value);
        await receive.review();
        assert.equal(router.currentRoute.value.name, 'ST-050');
        assert.ok(state.receiptReview.value.lines.every(line => line.costPrice === '14500.1234'));
        assert.equal(JSON.stringify(state.purchaseRecords.value), before, 'review cannot receive stock');
        dismissToast();
    } finally { apps.forEach(app => app.unmount()); globalThis.document = originalDocument; await vite.close(); }
});
