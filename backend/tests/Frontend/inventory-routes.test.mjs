import test from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'vite';
import { fileURLToPath } from 'node:url';
import { createMemoryHistory } from 'vue-router';
import { createRenderer, createSSRApp, nextTick, ssrContextKey } from 'vue';
import { renderToString } from '@vue/server-renderer';

test('inventory frames resolve exact context, separate readonly history and apply guarded review once', async t => {
    const vite = await createServer({ configFile: fileURLToPath(new URL('../../vite.ui.config.ts', import.meta.url)), server: { middlewareMode: true, hmr: false }, logLevel: 'error' });
    try {
        const { createCrmRouter } = await vite.ssrLoadModule('/resources/js/ui/router.ts');
        const router = createCrmRouter(createMemoryHistory());
        const state = await vite.ssrLoadModule('/resources/js/ui/inventory-review.ts');
        const { dismissToast } = await vite.ssrLoadModule('/resources/js/ui/state.ts');
        const render = async path => { await router.push(path); return renderToString(createSSRApp(router.currentRoute.value.matched.at(-1).components.default).use(router)); };
        await t.test('stock overview renders three computed KPIs, 12 pairs, all three carrot lots and correct drilldown', async () => {
            const html = await render('/inventory');
            for (const text of ['1.797,5 kg', '1.760 kg', '37,5 kg', '17 lô FIFO', '1–4 / 12', 'CR-041226-001', 'CR-041226-002', 'CR-041226-003', '/inventory/lots/movements?lot=', '/inventory/adjustments/create']) assert.ok(html.includes(text), text);
            assert.equal(router.currentRoute.value.meta.ready, true);
            const filtered = await render('/inventory?site=2&product=product-2');
            assert.ok(filtered.includes('262,5 kg') && filtered.includes('1–1 / 1'));
            assert.ok((await render('/inventory?site=UNKNOWN')).includes('Không có tồn kho phù hợp'));
        });
        await t.test('adjustment uses only existing matching lots, two input modes and a real review instead of early success', async () => {
            const html = await render('/inventory/adjustments/create');
            for (const text of ['inventory-adjust-amount', 'value="18"', '−4,5 kg', 'CR-041226-002', 'Phân bổ thủ công', 'Ghi chú bắt buộc', 'Nhập chênh lệch']) assert.ok(html.includes(text), text);
            assert.ok(!html.includes('CR-041226-001</th>') && !html.includes('Đã lưu chứng từ'));
            assert.ok((await render('/inventory/adjustments/create?lot=UNKNOWN')).includes('Không tìm thấy lô'));
        });
        await t.test('history has before/delta/after, immutable old values, references and explicit unknown record', async () => {
            const html = await render('/inventory/adjustments?code=DC-0512-03');
            for (const text of ['Đã khóa sổ (Bất biến)', '22,5 kg', '−4,5 kg', '18 kg', 'DC-0512-04', 'reference=DC-0512-03']) assert.ok(html.includes(text), text);
            assert.ok(!html.includes('Xóa chứng từ'));
            assert.ok((await render('/inventory/adjustments?code=UNKNOWN')).includes('Không tìm thấy chứng từ điều chỉnh'));
        });
        await t.test('lot movements preserve the two opening meanings, all 14 categories and exact current lot', async () => {
            const html = await render('/inventory/lots/movements');
            for (const text of ['LOT-CT-01', '100 kg', '0 kg', '+14 kg', '114 kg', 'Tồn đầu ghi sổ trong khoảng', '14. Tồn cuối', 'Điều chuyển cũ vào / ra']) assert.ok(html.includes(text), text);
            const contextual = await render('/inventory/lots/movements?lot=CR-041226-002&from=history&adjustment=DC-0512-03');
            assert.equal(router.currentRoute.value.meta.navigationId, 'ST-008');
            assert.ok(contextual.includes('22,5 kg') && contextual.includes('Quay lại Lịch sử điều chỉnh'));
            assert.ok((await render('/inventory/lots/movements?lot=UNKNOWN')).includes('Không tìm thấy lô'));
        });
        await t.test('live form reviews without writes, confirms once, and reloads exact context without leaking a prior draft', async () => {
            await router.push('/inventory/adjustments/create');
            const { default: Screen } = await vite.ssrLoadModule('/resources/js/ui/screens/InventoryAdjustment.vue');
            let context;
            const renderer = createRenderer({ createElement: () => ({}), createText: () => ({}), createComment: () => ({}), setText() {}, setElementText() {}, insert() {}, remove() {}, patchProp() {}, parentNode: () => null, nextSibling: () => null });
            const app = renderer.createApp({ setup() { context = Screen.setup({}, { expose() {} }); return () => null; } }).use(router).provide(ssrContextKey, { modules: new Set() });
            app.mount({});
            const previousDocument = globalThis.document; globalThis.document = { getElementById: () => null };
            try {
                const count = state.inventoryAdjustmentRecords.value.length;
                context.reason.value = 'damaged'; context.note.value = 'Loại bỏ cà rốt hỏng.';
                await context.review(); assert.ok(context.preview.value); assert.equal(state.inventoryAdjustmentRecords.value.length, count);
                await context.confirm(); assert.equal(state.inventoryAdjustmentRecords.value.length, count + 1);
                assert.equal(router.currentRoute.value.name, 'ST-013'); assert.ok(router.currentRoute.value.query.code.startsWith('DC-DEMO-'));
                await context.confirm(); assert.equal(state.inventoryAdjustmentRecords.value.length, count + 1);
                await router.push('/inventory/adjustments/create?lot=SS-041226-001'); await nextTick();
                assert.equal(context.product.value, 'product-1'); assert.equal(context.site.value, '1'); assert.equal(context.amount.value, ''); assert.equal(context.note.value, ''); assert.equal(context.preview.value, null);
                const lot = state.inventoryLotRecords.value.find(row => row.code === 'SS-041226-001'); lot.quantity -= 1;
                assert.equal(context.stale.value, true); context.resetAmounts(); assert.equal(context.stale.value, false);
                await router.push('/inventory/adjustments/create?reference=UNKNOWN'); await nextTick(); assert.ok(context.contextError.value); assert.equal(context.blocked.value, true);
            } finally { globalThis.document = previousDocument; app.unmount(); dismissToast(); }
        });
    } finally { await vite.close(); }
});
