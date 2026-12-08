import test from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'vite';
import { createRenderer, ssrContextKey } from 'vue';
import { createMemoryHistory } from 'vue-router';
import { fileURLToPath } from 'node:url';

test('purchase list restores routed filters, page and search through details, history and reload', async () => {
    const vite = await createServer({ configFile: fileURLToPath(new URL('../../vite.ui.config.ts', import.meta.url)), server: { middlewareMode: true, hmr: false }, logLevel: 'error' });
    const apps = [];
    try {
        const { createCrmRouter } = await vite.ssrLoadModule('/resources/js/ui/router.ts');
        const { default: Screen } = await vite.ssrLoadModule('/resources/js/ui/screens/PurchasePlans.vue');
        const state = await vite.ssrLoadModule('/resources/js/ui/purchase-review.ts');
        const original = JSON.stringify([state.purchaseRecords.value, state.purchaseReceipts.value]);
        const renderer = createRenderer({ createElement: () => ({}), createText: () => ({}), createComment: () => ({}), setText() {}, setElementText() {}, insert() {}, remove() {}, patchProp() {}, parentNode: () => null, nextSibling: () => null });
        const mount = async path => {
            const router = createCrmRouter(createMemoryHistory());
            await router.push(path);
            let screen;
            const app = renderer.createApp({ setup() { screen = Screen.setup({}, { expose() {} }); return () => null; } }).use(router).provide(ssrContextKey, { modules: new Set() });
            app.mount({}); apps.push(app);
            return { router, screen };
        };
        const { router, screen } = await mount('/purchase-plans?page=2');
        const waitForNavigation = () => new Promise(resolve => { const remove = router.afterEach(() => { remove(); resolve(); }); });
        assert.equal(screen.page.value, 2);
        const codes = screen.rows.value.map(row => row.code);
        assert.ok(codes.length > 0);
        await router.push({ name: 'ST-010', params: { code: codes[0] } });
        const back = waitForNavigation(); router.back(); await back;
        assert.equal(router.currentRoute.value.fullPath, '/purchase-plans?page=2');
        assert.deepEqual(screen.rows.value.map(row => row.code), codes);

        screen.deleteCode.value = codes[0];
        const filter = waitForNavigation(); screen.siteId.value = '1'; await filter;
        assert.equal(router.currentRoute.value.query.site, '1');
        assert.equal(router.currentRoute.value.query.page, undefined);
        assert.equal(screen.page.value, 1);
        assert.equal(screen.deleteCode.value, '', 'a scope change closes the old delete confirmation');
        assert.ok(screen.rows.value.every(row => row.siteId === '1'));
        const status = waitForNavigation(); screen.status.value = 'short'; await status;
        assert.ok(screen.rows.value.length > 0);
        assert.ok(screen.rows.value.every(row => row.status === 'short'));
        const search = waitForNavigation(); screen.query.value = 'PN-0312'; await search;
        assert.ok(screen.rows.value.every(row => row.code.includes('PN-0312')));
        const reloaded = await mount(router.currentRoute.value.fullPath);
        assert.equal(reloaded.screen.query.value, 'PN-0312');
        assert.equal(reloaded.screen.siteId.value, '1');
        assert.equal(reloaded.screen.status.value, 'short');
        assert.deepEqual(reloaded.screen.rows.value.map(row => row.code), screen.rows.value.map(row => row.code));

        const previous = waitForNavigation(); router.back(); await previous;
        assert.equal(screen.status.value, 'all');
        assert.equal(screen.query.value, '');
        assert.equal(screen.siteId.value, '1');
        const forward = waitForNavigation(); router.forward(); await forward;
        assert.equal(screen.status.value, 'short');
        assert.equal(screen.query.value, 'PN-0312');
        assert.equal(JSON.stringify([state.purchaseRecords.value, state.purchaseReceipts.value]), original);
    } finally { apps.reverse().forEach(app => app.unmount()); await vite.close(); }
});

test('malformed list filters never widen scope and can be cleared through the router', async () => {
    const vite = await createServer({ configFile: fileURLToPath(new URL('../../vite.ui.config.ts', import.meta.url)), server: { middlewareMode: true, hmr: false }, logLevel: 'error' });
    let app;
    try {
        const { createCrmRouter } = await vite.ssrLoadModule('/resources/js/ui/router.ts');
        const { default: Screen } = await vite.ssrLoadModule('/resources/js/ui/screens/PurchasePlans.vue');
        const router = createCrmRouter(createMemoryHistory()); await router.push('/purchase-plans');
        let screen;
        const renderer = createRenderer({ createElement: () => ({}), createText: () => ({}), createComment: () => ({}), setText() {}, setElementText() {}, insert() {}, remove() {}, patchProp() {}, parentNode: () => null, nextSibling: () => null });
        app = renderer.createApp({ setup() { screen = Screen.setup({}, { expose() {} }); return () => null; } }).use(router).provide(ssrContextKey, { modules: new Set() }); app.mount({});
        const total = screen.filtered.value.length;
        for (const query of [{ site: ['1', '2'] }, { status: ['short', 'waiting'] }, { q: ['PN-0312', 'PN-0512'] }, { site: 'unknown' }, { status: 'unknown' }, { page: '0' }, { page: '-1' }, { page: '1.5' }, { page: ['1', '2'] }, { q: 'x'.repeat(121) }]) {
            await router.push({ query });
            assert.equal(screen.invalidFilters.value, true, JSON.stringify(query));
            assert.equal(screen.filtered.value.length, 0);
            assert.equal(screen.rows.value.length, 0);
            assert.equal(screen.page.value, 1);
        }
        const cleared = new Promise(resolve => { const remove = router.afterEach(() => { remove(); resolve(); }); }); screen.resetFilters(); await cleared;
        assert.equal(router.currentRoute.value.fullPath, '/purchase-plans');
        assert.equal(screen.invalidFilters.value, false);
        assert.equal(screen.filtered.value.length, total);
        await router.push('/purchase-plans?page=999999');
        assert.equal(screen.page.value, screen.pages.value);
        assert.ok(screen.rows.value.length > 0);
    } finally { app?.unmount(); await vite.close(); }
});
