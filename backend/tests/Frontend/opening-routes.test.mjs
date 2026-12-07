import test from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'vite';
import { fileURLToPath } from 'node:url';
import { createMemoryHistory } from 'vue-router';
import { createRenderer, createSSRApp, nextTick, ssrContextKey } from 'vue';
import { renderToString } from '@vue/server-renderer';
test('opening routes implement six Stitch frames and a guarded draft-review-result sequence', async t => {
    const vite = await createServer({ configFile: fileURLToPath(new URL('../../vite.ui.config.ts', import.meta.url)), server: { middlewareMode: true, hmr: false }, logLevel: 'error' });
    try {
        const { createCrmRouter } = await vite.ssrLoadModule('/resources/js/ui/router.ts');
        const state = await vite.ssrLoadModule('/resources/js/ui/opening-review.ts');
        const { dismissToast } = await vite.ssrLoadModule('/resources/js/ui/state.ts');
        const router = createCrmRouter(createMemoryHistory());
        const render = async path => { await router.push(path); return renderToString(createSSRApp(router.currentRoute.value.matched.at(-1).components.default).use(router)); };
        await t.test('draft aliases show the same full layout, missing cost, eight columns and three documents', async () => {
            for (const path of ['/opening-stock', '/opening-stock/wizard']) {
                const html = await render(path);
                assert.equal(router.currentRoute.value.meta.ready, true); assert.equal(router.currentRoute.value.meta.navigationId, 'ST-032');
                for (const text of ['TD-SAP4-01','TD-SAP5-01','TD-SAP1-01','1.250 kg','Chờ giá','12.000đ/kg','opening-meta-at','Thêm dòng hàng']) assert.ok(html.includes(text), text);
                assert.equal((html.match(/scope="col"/g) ?? []).length, 8);
            }
            assert.ok((await render('/opening-stock?code=UNKNOWN')).includes('Không tìm thấy phiếu tồn đầu'));
        });
        await t.test('line frame previews 1450 without changing the draft and disables duplicate condition or shared metadata', async () => {
            const html = await render('/opening-stock/line');
            for (const text of ['1.450 kg','Đang thêm','Thông tin SP/NCC/FIFO/Giá tự khóa chỉ đọc','Lưu dòng vào phiếu nháp','opening-line-quantity','Hẹn chốt giá theo lô gốc']) assert.ok(html.includes(text), text);
            assert.equal(state.openingRecords.value[0].lines.length, 3);
            assert.ok((await render('/opening-stock/line?code=TD-SAP4-01&line=UNKNOWN')).includes('Không tìm thấy dòng đang sửa'));
        });
        await t.test('review begins unchecked and the result URL cannot create or imply an unposted success', async () => {
            const html = await render('/opening-stock/review?code=TD-SAP4-01');
            assert.ok(html.includes('1.250 kg') && html.includes('value="1250"'));
            assert.ok(!html.match(/id="opening-review-verified"[^>]*\schecked/));
            assert.ok((await render('/opening-stock/result?code=TD-SAP4-01')).includes('Phiếu chưa ghi sổ'));
            assert.ok((await render('/opening-stock/result?code=UNKNOWN')).includes('Không tìm thấy phiếu tồn đầu'));
        });
        await t.test('readonly ledger uses current quantities, cutoff context, filters and empty results without changing inventory', async () => {
            const warehouse = await vite.ssrLoadModule('/resources/js/ui/inventory-review.ts'); const before = JSON.stringify(warehouse.inventoryLotRecords.value);
            const html = await render('/inventory/ledger?lot=CR-041226-002');
            for (const text of ['22,500','27,000','4,500','DC-0512-03','DC-0512-04','stock-ledger-site']) assert.ok(html.includes(text), text);
            assert.ok((await render('/inventory/ledger?lot=UNKNOWN')).includes('Không có lô trong phạm vi'));
            const losses = await render('/inventory/ledger?date=2026-12-04&lot=LOT-CT-01');
            assert.ok(losses.includes('HH-0412-01') && losses.includes('Hao hụt'));
            assert.ok((await render('/inventory/ledger?before=invalid&date=bad')).includes('Sổ kho theo lô'));
            assert.equal(JSON.stringify(warehouse.inventoryLotRecords.value), before);
        });
        await t.test('live review blocks mismatch, posts once, changes site readiness and resets verification when context changes', async () => {
            await router.push('/opening-stock/review?code=TD-SAP4-01');
            const { default: Screen } = await vite.ssrLoadModule('/resources/js/ui/screens/OpeningReview.vue');
            let context;
            const renderer = createRenderer({ createElement: () => ({}), createText: () => ({}), createComment: () => ({}), setText() {}, setElementText() {}, insert() {}, remove() {}, patchProp() {}, parentNode: () => null, nextSibling: () => null });
            const app = renderer.createApp({ setup() { context = Screen.setup({}, { expose() {} }); return () => null; } }).use(router).provide(ssrContextKey, { modules: new Set() }); app.mount({});
            const previous = globalThis.document; globalThis.document = { getElementById: () => null };
            try {
                assert.equal(context.locked.value, true); context.counted.value = '1200'; context.verified.value = true; assert.equal(context.locked.value, true);
                await context.confirm(); assert.equal(state.openingRecords.value[0].status, 'draft');
                context.counted.value = '1250'; assert.equal(context.locked.value, false); await context.confirm();
                assert.equal(router.currentRoute.value.name, 'ST-044'); assert.equal(state.openingSiteRecords.value.find(site => site.id === '4').ready, true);
                const posted = JSON.stringify(state.openingRecords.value); await context.confirm(); assert.equal(JSON.stringify(state.openingRecords.value), posted);
                const result = await render('/opening-stock/result?code=TD-SAP4-01'); assert.ok(result.includes('1.250 kg') && result.includes('3 dòng / 3 lô'));
                const ledger = await render('/inventory/ledger?opening=TD-SAP4-01'); assert.ok(ledger.includes('550,000') && ledger.includes('450,000') && ledger.includes('250,000'));
                const nextDay = await render('/inventory/ledger?opening=TD-SAP4-01&date=2026-12-05'); assert.ok(!nextDay.includes('+550,000'), 'stock posted yesterday must not appear as a new receipt today');
                await router.push('/opening-stock/review?code=TD-SAP5-01'); await nextTick(); assert.equal(context.counted.value, '0'); assert.equal(context.verified.value, false); assert.equal(context.locked.value, true);
                context.verified.value = true; await context.confirm(); assert.equal(state.openingRecords.value[1].status, 'posted'); assert.equal(state.openingRecords.value[1].lines.length, 0);
                const emptyResult = await render('/opening-stock/result?code=TD-SAP5-01'); assert.ok(emptyResult.includes('không tạo lô tồn kho'));
                await router.push('/opening-stock/review?code=UNKNOWN'); await nextTick(); assert.equal(context.selected.value, undefined); assert.equal(context.verified.value, false);
            } finally { globalThis.document = previous; app.unmount(); dismissToast(); }
        });
    } finally { await vite.close(); }
});
