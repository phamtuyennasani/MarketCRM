import test, { after, beforeEach } from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'vite';
import { fileURLToPath } from 'node:url';
import { createSSRApp, createRenderer, ssrContextKey, nextTick } from 'vue';
import { renderToString } from '@vue/server-renderer';
import { createMemoryHistory } from 'vue-router';
const vite = await createServer({ configFile: fileURLToPath(new URL('../../vite.ui.config.ts', import.meta.url)), server: { middlewareMode: true, hmr: false }, logLevel: 'error' });
after(() => vite.close());
const { createCrmRouter } = await vite.ssrLoadModule('/resources/js/ui/router.ts');
const state = await vite.ssrLoadModule('/resources/js/ui/cutover-review.ts');
const { cutoverFixture } = await vite.ssrLoadModule('/resources/js/ui/fixtures/cutover.ts');
const { periodRecords } = await vite.ssrLoadModule('/resources/js/ui/business-period-review.ts');
const { businessPeriods } = await vite.ssrLoadModule('/resources/js/ui/fixtures/business-periods.ts');
const { activateBusinessPeriod } = await vite.ssrLoadModule('/resources/js/ui/business-periods.ts');
const ledger = await vite.ssrLoadModule('/resources/js/ui/debt-fund-review.ts');
const { dismissToast } = await vite.ssrLoadModule('/resources/js/ui/state.ts');
const { default: Cutover } = await vite.ssrLoadModule('/resources/js/ui/screens/Cutover.vue');
const { default: DebtOpening } = await vite.ssrLoadModule('/resources/js/ui/screens/DebtOpening.vue');
beforeEach(() => { state.cutoverWorld.value = cutoverFixture(); periodRecords.value = structuredClone(businessPeriods); });
const renderer = createRenderer({ createElement: () => ({}), createText: () => ({}), createComment: () => ({}), setText() {}, setElementText() {}, insert() {}, remove() {}, patchProp() {}, parentNode: () => null, nextSibling: () => null });
async function mount(Screen, path) {
    const router = createCrmRouter(createMemoryHistory()); await router.push(path); let screen;
    const app = renderer.createApp({ setup() { screen = Screen.setup({}, { expose() {} }); return () => null; } }).use(router).provide(ssrContextKey, { modules: new Set() }); app.mount({});
    return { router, screen, close: () => { dismissToast(); app.unmount(); } };
}
const render = router => renderToString(createSSRApp(router.currentRoute.value.matched.at(-1).components.default).use(router));

test('all four Stitch frames render real source with shared navigation and explicit wrong-code states', async () => {
    const router = createCrmRouter(createMemoryHistory());
    for (const [name, heading] of [['ST-031','Bước 3: Kích hoạt'], ['ST-041','Bước 1: Chuẩn bị'], ['ST-042','Bước 2: Đóng băng'], ['ST-081','Bước 3: Kích hoạt']]) {
        await router.push({ name }); const html = await render(router);
        assert.equal(router.currentRoute.value.meta.ready, true); assert.equal(router.currentRoute.value.meta.navigationId, 'ST-031');
        assert.match(html, new RegExp(heading)); assert.doesNotMatch(html, /Màn hình đang được triển khai/);
        assert.equal((html.match(/<main\b/g) ?? []).length, 1);
    }
    await router.push('/accounting-periods'); let html = await render(router);
    assert.match(html, /8 \/ 12 khách/); assert.match(html, /CS-SAP1-2026/); assert.match(html, /Đợt đã hoàn tất khác/);
    assert.doesNotMatch(html, /Thiếu Kỳ đang hoạt động|CA-0412-S3|KK-0412-02/);
    for (const path of ['/accounting-periods?code=unknown', '/accounting-periods/freeze?code=CS-SAP2-2026&site=1', '/accounting-periods/wizard?code=CS-SAP1-2026&code=CS-SAP2-2026', '/accounting-periods/prepare?code=']) {
        await router.push(path); html = await render(router); assert.match(html, /Không tìm thấy đợt chuyển đổi/); assert.doesNotMatch(html, /8 \/ 12|Xem lại &amp; Kích hoạt/);
    }
});

test('create, freeze and activate use the same batch through routes, review before writes and keep frozen results readonly', async () => {
    const oldDocument = globalThis.document; const focused = [];
    globalThis.document = { getElementById: id => ({ focus() { focused.push(id); } }) };
    const { router, screen, close } = await mount(Cutover, '/accounting-periods/prepare');
    try {
        await screen.prepare(); assert.equal(screen.field.value, 'site'); assert.equal(focused.at(-1), 'cutover-site');
        screen.siteId.value = '4'; screen.draftCode.value = 'CS-UI-4'; screen.source.value = 'Biên bản 04';
        const ledgerBefore = JSON.stringify(ledger.debtWorld.value);
        await screen.prepare();
        assert.equal(router.currentRoute.value.name, 'ST-042'); assert.equal(router.currentRoute.value.query.code, 'CS-UI-4');
        assert.equal(state.cutoverWorld.value.batches[0].state, 'preparing');
        screen.evidence.value = 'Đã đối chiếu tồn cuối ca'; await screen.prepareFreeze();
        assert.ok(screen.review.value); assert.equal(state.cutoverWorld.value.batches[0].frozen, undefined);
        await screen.confirm(); assert.equal(router.currentRoute.value.name, 'ST-081'); assert.equal(router.currentRoute.value.query.site, '4');
        assert.equal(state.cutoverWorld.value.batches[0].state, 'frozen'); assert.equal(state.cutoverWorld.value.sites[3].finance, false);
        assert.match(await render(router), /Thiếu Kỳ đang hoạt động/); assert.equal(screen.eligible.value.length, 0);
        periodRecords.value = activateBusinessPeriod(periodRecords.value, 'KY-0512', 1); await nextTick();
        assert.equal(screen.eligible.value[0].code, 'KY-0512'); screen.periodCode.value = 'KY-0512';
        await screen.prepareActivation(); assert.ok(screen.review.value); assert.equal(state.cutoverWorld.value.sites[3].finance, false);
        const selectedPeriod = periodRecords.value.find(row => row.code === 'KY-0512'); selectedPeriod.version++;
        await screen.confirm(); assert.equal(state.cutoverWorld.value.batches[0].state, 'frozen'); assert.match(screen.error.value, /đã thay đổi/);
        await screen.prepareActivation(); await screen.confirm();
        assert.equal(state.cutoverWorld.value.batches[0].state, 'active'); assert.equal(state.cutoverWorld.value.sites[3].finance, true);
        assert.equal(state.cutoverWorld.value.debt.accounts.filter(row => row.siteId === '4' && row.debt === null).length, 4);
        const saved = JSON.stringify(state.cutoverWorld.value); await screen.confirm(); assert.equal(JSON.stringify(state.cutoverWorld.value), saved);
        assert.match(await render(router), /Kết quả sau kích hoạt \(Chỉ đọc\)/);
        await router.push('/accounting-periods/freeze?code=CS-UI-4&site=4');
        const frozenHtml = await render(router); assert.match(frozenHtml, /Cơ sở cũ đã khóa/); assert.doesNotMatch(frozenHtml, /id="cutover-evidence"/);
        assert.equal(JSON.stringify(ledger.debtWorld.value), ledgerBefore);
    } finally { close(); globalThis.document = oldDocument; }
});

test('route changes clear an activation review and never confirm a different batch', async () => {
    const { router, screen, close } = await mount(Cutover, '/accounting-periods?code=CS-SAP2-2026&site=2');
    try {
        await screen.prepareActivation(); assert.ok(screen.review.value);
        const before = JSON.stringify(state.cutoverWorld.value);
        await router.push('/accounting-periods/wizard?code=CS-SAP1-2026&site=1');
        assert.equal(screen.review.value, null); await screen.confirm(); assert.equal(JSON.stringify(state.cutoverWorld.value), before);
        const html = await render(router); assert.match(html, /KY-0112/); assert.doesNotMatch(html, /id="cutover-period"/);
    } finally { close(); }
});

test('opening route updates the same frozen batch before activation and does not fall back to other debt contexts', async () => {
    const { router, screen, close } = await mount(DebtOpening, '/debt-ledger/opening?cutover=CS-SAP2-2026&site=2');
    try {
        const original = JSON.stringify(ledger.debtWorld.value);
        assert.equal(screen.world.value.accounts.length, 12); assert.equal(screen.blocked.value, ''); assert.equal(screen.code.value, '');
        screen.code.value = 'ND-UI-CUTOVER-2'; screen.evidence.value = 'Khách xác nhận không có nợ cũ';
        await screen.prepare(); assert.ok(screen.review.value); await screen.confirm();
        assert.equal(state.cutoverWorld.value.debt.accounts.filter(row => row.siteId === '2' && row.initialized).length, 9);
        assert.equal(state.cutoverWorld.value.sites[1].finance, false); assert.equal(screen.openingEvent.value.amount, '0');
        await router.push('/accounting-periods/wizard?code=CS-SAP2-2026&site=2');
        assert.match(await render(router), /9 \/ 12 khách/);
        for (const path of ['/debt-ledger/opening?cutover=CS-SAP2-2026&site=1', '/debt-ledger/opening?cutover=missing', '/debt-ledger/opening?cutover=CS-SAP2-2026&cutover=CS-SAP1-2026', '/debt-ledger/opening?cutover=CS-SAP2-2026&context=refund']) {
            await router.push(path); assert.equal(screen.world.value, null); assert.equal(screen.openingEvent.value, undefined); assert.equal(screen.review.value, null);
            assert.match(await render(router), /Đợt chuyển đổi chưa đóng băng/);
        }
        assert.equal(JSON.stringify(ledger.debtWorld.value), original);
    } finally { close(); }
});
