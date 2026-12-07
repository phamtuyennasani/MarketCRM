import test from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'vite';
import { fileURLToPath } from 'node:url';
import { createMemoryHistory } from 'vue-router';
import { createRenderer, createSSRApp, nextTick, ssrContextKey } from 'vue';
import { renderToString } from '@vue/server-renderer';

test('cash routes render individual Stitch layouts and execute guarded mock decisions with exact document context', async t => {
    const vite = await createServer({ configFile: fileURLToPath(new URL('../../vite.ui.config.ts', import.meta.url)), server: { middlewareMode: true, hmr: false }, logLevel: 'error' });
    try {
        const { createCrmRouter } = await vite.ssrLoadModule('/resources/js/ui/router.ts');
        const state = await vite.ssrLoadModule('/resources/js/ui/cash-review.ts');
        const { dismissToast } = await vite.ssrLoadModule('/resources/js/ui/state.ts');
        const router = createCrmRouter(createMemoryHistory());
        const render = async path => { await router.push(path); return renderToString(createSSRApp(router.currentRoute.value.matched.at(-1).components.default).use(router)); };
        await t.test('overview uses four reconciled KPIs, two queues, four receipt columns and real management links', async () => {
            const html = await render('/cash-reconciliation');
            assert.equal(router.currentRoute.value.name, 'ST-007'); assert.equal(router.currentRoute.value.meta.ready, true);
            for (const text of ['46.200.000đ', '6.400.000đ', '20.000đ', '4 phiếu', '8 phiếu thu nợ', '1–3 / 24 phiếu', '/cash-counts?code=KQ-0512-03', '/cash-deposits/confirm?code=NT-0512-04', 'cash-receipt-type', 'cash-receipt-site']) assert.ok(html.includes(text), text);
            assert.equal((html.match(/scope="col"/g) ?? []).length, 4);
            assert.ok(!html.includes('Tạo phiếu thu') && !html.includes('Tạo phiếu nộp'));
        });
        await t.test('count detail contains readonly denominations, accurate mismatch and three management decisions', async () => {
            const html = await render('/cash-counts?code=KQ-0512-03');
            for (const text of ['8.650.000đ', '8.600.000đ', '−50.000đ', '5.000.000đ', 'Trả đếm lại', 'Hủy phiếu', 'cash-count-note']) assert.ok(html.includes(text), text);
            assert.ok(!html.includes('inputmode="numeric"'), 'CRM does not enter the cashier denomination count');
            assert.ok((await render('/cash-counts?code=UNKNOWN')).includes('Không tìm thấy phiếu kiểm quỹ'));
        });
        await t.test('deposit aliases use the same frame; partial confirmation starts unchecked and without a fake success', async () => {
            for (const path of ['/cash-deposits', '/cash-deposits/confirm?code=PN-0512-01']) {
                const html = await render(path);
                assert.equal(router.currentRoute.value.meta.navigationId, 'ST-029');
                for (const text of ['PN-0512-01', 'Cô Sáu', 'value="8.000.000"', '2.000.000đ', 'cash-deposit-verified', 'Chưa xác nhận']) assert.ok(html.includes(text), text);
                assert.ok(!html.includes('ĐÃ XÁC NHẬN'));
                assert.ok(!html.match(/id="cash-deposit-verified"[^>]*\schecked/));
            }
            const unknown = await render('/cash-deposits/confirm?code=UNKNOWN');
            assert.ok(unknown.includes('Không tìm thấy phiếu nộp') && !unknown.includes('id="cash-deposit-actual"'));
        });
        await t.test('cancel frame requires an explicit record and never reports early cancellation', async () => {
            const html = await render('/cash-deposits/cancel?code=NP-0512-04');
            assert.equal(router.currentRoute.value.meta.navigationId, 'ST-029');
            for (const text of ['6.000.000đ', 'Hoàng Nam', 'cash-cancel-verified', 'cash-cancel-note', 'Chưa hủy phiếu']) assert.ok(html.includes(text));
            assert.ok(!html.match(/id="cash-cancel-verified"[^>]*\schecked/));
            assert.ok((await render('/cash-deposits/cancel')).includes('cash-cancel-picker'));
        });
        await t.test('live deposit setup locks partial, confirms exactly once, and loses old results when switching documents', async () => {
            await router.push('/cash-deposits/confirm?code=PN-0512-01');
            const { default: Screen } = await vite.ssrLoadModule('/resources/js/ui/screens/CashDeposits.vue');
            let context;
            const renderer = createRenderer({ createElement: () => ({}), createText: () => ({}), createComment: () => ({}), setText() {}, setElementText() {}, insert() {}, remove() {}, patchProp() {}, parentNode: () => null, nextSibling: () => null });
            const app = renderer.createApp({ setup() { context = Screen.setup({}, { expose() {} }); return () => null; } }).use(router).provide(ssrContextKey, { modules: new Set() });
            app.mount({});
            const previousDocument = globalThis.document; globalThis.document = { getElementById: () => null };
            try {
                assert.equal(context.locked.value, true); assert.equal(context.posted.value, null);
                context.verified.value = true; context.note.value = 'Đã kiểm tra hai triệu chưa giao.';
                assert.equal(context.locked.value, false);
                await context.confirm();
                assert.equal(context.posted.value.actual, 8000000); assert.equal(context.posted.value.notDelivered, 2000000); assert.equal(context.locked.value, true);
                const before = JSON.stringify(state.cashDepositRecords.value);
                await context.confirm(); assert.equal(JSON.stringify(state.cashDepositRecords.value), before);
                await router.push('/cash-deposits/confirm?code=PN-0512-02'); await nextTick();
                assert.equal(context.posted.value, null); assert.equal(context.locked.value, true); assert.match(context.blocked.value, /người nhận/);
                assert.equal(context.actual.value, '', 'a readonly unconfirmed deposit must not imply actual money was received');
                assert.equal(context.remaining.value, null, 'unknown actual amount must not imply full receipt');
                await router.push('/cash-deposits/confirm?code=UNKNOWN'); await nextTick();
                assert.equal(context.selected.value, undefined); assert.equal(context.posted.value, null);
            } finally { globalThis.document = previousDocument; app.unmount(); dismissToast(); }
        });
        await t.test('a decision updates the shared queue without rewriting the cash count discrepancy', async () => {
            const { cashSnapshot, cashCountDifference } = await vite.ssrLoadModule('/resources/js/ui/cash-reconciliation.ts');
            const row = state.cashCountRecords.value[0];
            state.decideCountReview(row.code, cashSnapshot(row), 'return', 'Đếm lại tiền lẻ.');
            assert.equal(state.cashCountRecords.value[0].status, 'returned'); assert.equal(cashCountDifference(state.cashCountRecords.value[0]), -50000);
            const html = await render('/cash-reconciliation');
            assert.ok(html.includes('Không còn phiếu kiểm quỹ chờ duyệt'));
        });
    } finally { await vite.close(); }
});
