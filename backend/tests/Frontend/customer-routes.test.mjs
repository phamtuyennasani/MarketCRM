import test from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'vite';
import { fileURLToPath } from 'node:url';
import { createMemoryHistory } from 'vue-router';
import { createRenderer, createSSRApp, nextTick, ssrContextKey } from 'vue';
import { renderToString } from '@vue/server-renderer';

test('customer routes render approved layouts and preserve exact customer, site and duplicate decision context', async t => {
    const vite = await createServer({ configFile: fileURLToPath(new URL('../../vite.ui.config.ts', import.meta.url)), server: { middlewareMode: true, hmr: false }, logLevel: 'error' });
    try {
        const { createCrmRouter } = await vite.ssrLoadModule('/resources/js/ui/router.ts');
        const state = await vite.ssrLoadModule('/resources/js/ui/customer-review.ts');
        const { customerAccounts, customerMovements } = await vite.ssrLoadModule('/resources/js/ui/fixtures/customers.ts');
        const { customerDuplicateKey } = await vite.ssrLoadModule('/resources/js/ui/customers.ts');
        const { dismissToast } = await vite.ssrLoadModule('/resources/js/ui/state.ts');
        const router = createCrmRouter(createMemoryHistory());
        const render = async path => { await router.push(path); return renderToString(createSSRApp(router.currentRoute.value.matched.at(-1).components.default).use(router)); };
        await t.test('list has four reconciled KPIs, three-column catalog, six-column per-site profile and real links', async () => {
            const html = await render('/customers');
            assert.equal(router.currentRoute.value.meta.ready, true);
            for (const text of ['48.650.000đ', '8.650.000đ', '6.550.000đ', '18 khách sỉ đang nợ', 'Hiển thị 1–3 / 18 khách sỉ', 'Bếp KCN Bình Dương (Tổng hợp)', '/customers/details/customer-1', 'mode=create']) assert.ok(html.includes(text), text);
            const headers = [...html.matchAll(/<thead>([\s\S]*?)<\/thead>/g)].map(match => (match[1].match(/scope="col"/g) ?? []).length);
            assert.deepEqual(headers, [3, 6]);
            assert.ok(!html.includes('Thu nợ</button>'));
        });
        await t.test('query selection and site filter select the requested customer and account only', async () => {
            const html = await render('/customers?customer=customer-1&site=2');
            assert.ok(html.includes('Bếp KCN Bình Dương (Sạp 2'));
            assert.ok(html.includes('5.200.000đ'));
            assert.ok(!html.includes('9.000.000đ'));
            assert.ok(html.includes('/customers/details/customer-1?site=2'));
            assert.ok((await render('/customers?customer=UNKNOWN')).includes('Không tìm thấy hồ sơ khách đang chọn'));
        });
        await t.test('profile has the source fields and readonly debt, distinguishing initialized zero from uninitialized', async () => {
            const html = await render('/customers/details/customer-108');
            assert.equal(router.currentRoute.value.name, 'ST-019');
            assert.equal(router.currentRoute.value.meta.navigationId, 'ST-006');
            for (const field of ['code', 'name', 'phone', 'kind', 'address', 'active', 'notes']) assert.ok(html.includes(`id="customer-edit-${field}"`));
            for (const text of ['value="KH-0108"', 'value="Chị Lan (Quán Cơm 88)"', '4.250.000đ', '0đ', 'Chưa khởi tạo', 'DB-0412-12', 'PT-0412-05']) assert.ok(html.includes(text), text);
            assert.ok(!html.includes('customer-edit-balance') && !html.includes('customer-edit-limit'));
        });
        await t.test('unknown customer/site does not silently open another profile; no-ID route is an explicit new form', async () => {
            assert.ok((await render('/customers/details/UNKNOWN')).includes('Không tìm thấy khách hàng'));
            assert.ok((await render('/customers/details/customer-108?site=UNKNOWN')).includes('Sạp trong URL không có'));
            const html = await render('/customers/details?mode=create');
            assert.ok(html.includes('Hồ sơ mới chưa có công nợ'));
            assert.ok(!html.includes('value="KH-0108"'));
        });
        await t.test('live form blocks duplicates, explicit separate-person decision creates a new profile, cancel restores saved fields', async () => {
            await router.push('/customers/details?mode=create');
            const { default: Screen } = await vite.ssrLoadModule('/resources/js/ui/screens/CustomerDetails.vue');
            let context;
            const renderer = createRenderer({ createElement: () => ({}), createText: () => ({}), createComment: () => ({}), setText() {}, setElementText() {}, insert() {}, remove() {}, patchProp() {}, parentNode: () => null, nextSibling: () => null });
            const app = renderer.createApp({ setup() { context = Screen.setup({}, { expose() {} }); return () => null; } }).use(router).provide(ssrContextKey, { modules: new Set() });
            app.mount({});
            const previousDocument = globalThis.document;
            globalThis.document = { getElementById: () => null };
            try {
                const readonly = JSON.stringify([customerAccounts, customerMovements]);
                context.draft.value = { code: 'KH-TEST', name: 'Chị Lan khác', phone: '0908112233', kind: 'wholesale', active: true, address: '', notes: '' };
                await nextTick();
                await context.save();
                assert.equal(context.field.value, 'phone');
                assert.equal(state.customerRecords.value.length, 18);
                context.duplicateAck.value = customerDuplicateKey(state.customerRecords.value, context.draft.value.phone);
                assert.equal(context.acknowledged.value, true);
                await context.save();
                assert.equal(state.customerRecords.value.length, 19);
                assert.equal(router.currentRoute.value.params.id, 'customer-demo-1');
                assert.equal(context.debt.value.balance, null);
                assert.equal(context.acknowledged.value, true, 'saved separate identity does not return to an unresolved red phone warning');
                context.draft.value.name = 'Chưa lưu';
                context.load();
                assert.equal(context.draft.value.name, 'Chị Lan khác');
                assert.equal(JSON.stringify([customerAccounts, customerMovements]), readonly);
            } finally { globalThis.document = previousDocument; app.unmount(); dismissToast(); }
        });
    } finally { await vite.close(); }
});
