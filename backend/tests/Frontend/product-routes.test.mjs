import test from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'vite';
import { fileURLToPath } from 'node:url';
import { createMemoryHistory } from 'vue-router';
import { createSSRApp } from 'vue';
import { renderToString } from '@vue/server-renderer';
test('product screens resolve approved layouts, exact product context and mock catalog integration', async t => {
    const vite = await createServer({ configFile: fileURLToPath(new URL('../../vite.ui.config.ts', import.meta.url)), server: { middlewareMode: true, hmr: false }, logLevel: 'error' });
    try {
        const { createCrmRouter } = await vite.ssrLoadModule('/resources/js/ui/router.ts');
        const router = createCrmRouter(createMemoryHistory());
        const render = async path => { await router.push(path); return renderToString(createSSRApp(router.currentRoute.value.matched.at(-1).components.default).use(router)); };
        await t.test('catalog has four KPIs and six columns, products have no lot price fields', async () => {
            const html = await render('/products');
            assert.equal(router.currentRoute.value.meta.ready, true);
            for (const label of ['Mặt hàng đang bán', '4.046,5 kg', '2.185,5 kg', '18,5 kg', '0,46%', 'Hiển thị 1–4 / 6 sản phẩm']) assert.ok(html.includes(label), label);
            const header = html.match(/<thead>([\s\S]*?)<\/thead>/)[1];
            assert.equal((header.match(/scope="col"/g) ?? []).length, 6);
            assert.ok(!header.includes('Giá vốn') && !header.includes('Giá bán'));
            assert.ok(html.includes('/products/details/product-2') && html.includes('/products/create'));
            assert.ok(!html.includes('id="product-create-name"'));
        });
        await t.test('create route renders the modal fields from the new MCP frame', async () => {
            const html = await render('/products/create');
            assert.equal(router.currentRoute.value.name, 'ST-092');
            assert.equal(router.currentRoute.value.meta.navigationId, 'ST-005');
            assert.equal(router.currentRoute.value.meta.ready, true);
            for (const id of ['product-create-name', 'product-create-code', 'product-create-supplier', 'product-create-status', 'product-create-image']) assert.ok(html.includes(id), id);
            assert.ok(html.includes('Khai báo mặt hàng mới vào danh mục toàn chợ'));
            assert.ok(!html.includes('product-create-price'));
        });
        await t.test('detail form uses exact ID, kg readonly, category/status/image without supplier or price editor', async () => {
            const html = await render('/products/details/product-2');
            assert.equal(router.currentRoute.value.name, 'ST-020');
            assert.equal(router.currentRoute.value.meta.navigationId, 'ST-005');
            assert.ok(html.includes('value="SP-CAROT-02"') && html.includes('value="Cà rốt Đà Lạt"'));
            assert.ok(html.includes('id="product-edit-unit"') && html.includes('readonly'));
            for (const label of ['product-edit-category', 'product-edit-status', 'Tải ảnh / Thay ảnh', 'Bỏ ảnh', 'Lưu sản phẩm']) assert.ok(html.includes(label), label);
            assert.ok(!html.includes('product-edit-supplier') && !html.includes('product-edit-price'));
        });
        await t.test('missing or unknown product never silently selects the first row', async () => {
            assert.ok((await render('/products/details')).includes('Chọn sản phẩm để xem chi tiết'));
            const html = await render('/products/details/no-such-product');
            assert.ok(html.includes('Không tìm thấy sản phẩm'));
            assert.ok(!html.includes('id="product-edit-code"'));
        });
        await t.test('creating and archiving updates catalog and purchase selectors while preserving historical receipt snapshots', async () => {
            const catalog = await vite.ssrLoadModule('/resources/js/ui/product-review.ts');
            const purchases = await vite.ssrLoadModule('/resources/js/ui/purchase-review.ts');
            const { blankProduct, productDraft } = await vite.ssrLoadModule('/resources/js/ui/products.ts');
            const oldCatalog = catalog.productRecords.value, oldPurchases = purchases.purchaseRecords.value;
            const historical = JSON.stringify(oldPurchases.find(row => row.status === 'confirmed'));
            try {
                const created = catalog.createProductReview({ ...blankProduct(), code: 'SP-SSR-NEW', name: 'Rau thử nghiệm', defaultSupplierId: 'supplier-4' });
                assert.ok(catalog.activeProductOptions.value.some(option => option.id === created.id));
                purchases.saveProductReview('KH-0512-06', { productId: created.id, supplierId: 'supplier-4', quantity: '4,125', notes: '' });
                const line = purchases.purchaseRecords.value.find(row => row.code === 'KH-0512-06').lines.at(-1);
                assert.equal(line.productName, 'Rau thử nghiệm'); assert.equal(line.planned, 4125);
                const html = await render('/products'); assert.ok(html.includes('SP-SSR-NEW') && html.includes('5 sản phẩm'));
                const form = await render('/purchase-plans/create'); assert.ok(form.includes('doc-product-1'));
                catalog.saveProductReview(created.id, 1, { ...productDraft(created), active: false });
                assert.ok(!catalog.activeProductOptions.value.some(option => option.id === created.id));
                assert.throws(() => purchases.saveProductReview('KH-0512-06', { productId: created.id, supplierId: 'supplier-4', quantity: '1', notes: '' }));
                purchases.saveProductReview('KH-0512-06', { id: line.id, productId: created.id, supplierId: 'supplier-4', quantity: '2', notes: '' });
                assert.equal(JSON.stringify(purchases.purchaseRecords.value.find(row => row.status === 'confirmed')), historical);
            } finally { catalog.productRecords.value = oldCatalog; purchases.purchaseRecords.value = oldPurchases; }
        });
    } finally { await vite.close(); }
});
