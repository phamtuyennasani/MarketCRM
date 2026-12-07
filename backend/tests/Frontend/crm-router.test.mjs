import test from 'node:test';
import assert from 'node:assert/strict';
import { fileURLToPath } from 'node:url';
import { createServer } from 'vite';
import { createMemoryHistory } from 'vue-router';
import { createServer as createHttpServer } from 'node:http';
import { once } from 'node:events';

test('frontend routes resolve real URLs, context, browser history and missing screens', async t => {
    const server = await createServer({ configFile: fileURLToPath(new URL('../../vite.ui.config.ts', import.meta.url)), server: { middlewareMode: true, hmr: false }, logLevel: 'error' });
    try {
        const { createCrmRouter } = await server.ssrLoadModule('/resources/js/ui/router.ts');
        const router = createCrmRouter(createMemoryHistory());
        await t.test('every catalog screen has a unique named URL', () => {
            const records = router.getRoutes().filter(route => route.meta.screenId);
            assert.equal(records.length, 90);
            assert.equal(new Set(records.map(route => route.path)).size, 90);
            for (const route of records) {
                const resolved = router.resolve({ name: route.name });
                assert.ok(resolved.path.startsWith('/'));
                assert.ok(!resolved.path.startsWith('/crm/'));
                assert.equal(router.resolve(resolved.path).name, route.name);
                assert.ok(!resolved.href.includes('#'));
            }
        });
        await t.test('Dashboard and purchase plans resolve to implemented components', async () => {
            await router.push('/dashboard');
            assert.equal(router.currentRoute.value.name, 'ST-001');
            assert.equal(router.currentRoute.value.meta.ready, true);
            await router.push('/purchase-plans');
            assert.equal(router.currentRoute.value.name, 'ST-002');
            assert.equal(router.currentRoute.value.meta.ready, true);
        });
        await t.test('detail links preserve the document code and requested action', async () => {
            await router.push({ name: 'ST-010', params: { code: 'PN-0312-01' }, query: { action: 'close-short' } });
            assert.equal(router.currentRoute.value.fullPath, '/purchase-plans/details/PN-0312-01?action=close-short');
            assert.equal(router.currentRoute.value.meta.navigationId, 'ST-002');
            assert.equal(router.currentRoute.value.meta.ready, false);
        });
        await t.test('Back and Forward restore the route and document context', async () => {
            const moved = () => new Promise(resolve => { const remove = router.afterEach(() => { remove(); resolve(); }); });
            const back = moved(); router.back(); await back;
            assert.equal(router.currentRoute.value.name, 'ST-002');
            const forward = moved(); router.forward(); await forward;
            assert.equal(router.currentRoute.value.params.code, 'PN-0312-01');
            assert.equal(router.currentRoute.value.query.action, 'close-short');
        });
        await t.test('legacy entry URLs redirect and unknown paths have an explicit fallback', async () => {
            await router.push('/crm.html#ST-002');
            assert.equal(router.currentRoute.value.path, '/purchase-plans');
            await router.push('/no-such-screen');
            assert.equal(router.currentRoute.value.name, 'not-found');
            assert.equal(router.currentRoute.value.meta.ready, false);
        });
    } finally { await server.close(); }
});

test('direct entry and reload URLs receive the frontend HTML without a backend', async () => {
    const vite = await createServer({ configFile: fileURLToPath(new URL('../../vite.ui.config.ts', import.meta.url)), server: { middlewareMode: true, hmr: false }, logLevel: 'error' });
    const http = createHttpServer(vite.middlewares);
    try {
        http.listen(0, '127.0.0.1');
        await once(http, 'listening');
        const base = `http://127.0.0.1:${http.address().port}`;
        for (const path of ['/dashboard', '/purchase-plans', '/purchase-plans/details/PN-0312-01?action=close-short', '/no-such-screen']) {
            const response = await fetch(base + path, { headers: { Accept: 'text/html' } });
            assert.equal(response.status, 200, path);
            assert.match(await response.text(), /resources\/js\/ui\/main.ts/);
        }
        const module = await fetch(base + '/resources/js/ui/main.ts');
        assert.equal(module.status, 200);
        assert.match(await module.text(), /createCrmRouter/);
    } finally {
        http.closeAllConnections();
        await new Promise(resolve => http.close(resolve));
        await vite.close();
    }
});
