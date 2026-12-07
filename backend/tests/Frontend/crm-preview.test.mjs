import test from 'node:test';
import assert from 'node:assert/strict';
import { fileURLToPath } from 'node:url';
import { preview } from 'vite';

// Run after npm run ui:build: verifies the actual compiled entry and asset base.
test('built preview serves root URLs and their compiled scripts', async () => {
    const server = await preview({ configFile: fileURLToPath(new URL('../../vite.ui.config.ts', import.meta.url)), preview: { host: '127.0.0.1', port: 0, strictPort: false }, logLevel: 'error' });
    try {
        const base = `http://127.0.0.1:${server.httpServer.address().port}`;
        for (const path of ['/dashboard', '/purchase-plans', '/purchase-plans/details/PN-0312-01?action=close-short']) {
            const response = await fetch(base + path, { headers: { Accept: 'text/html' } });
            assert.equal(response.status, 200, path);
            const html = await response.text();
            const script = html.match(/src="([^\"]+\.js)"/)[1];
            assert.ok(script.startsWith('/crm-ui/assets/'));
            const asset = await fetch(base + script);
            assert.equal(asset.status, 200, script);
            assert.match(asset.headers.get('content-type'), /javascript/);
        }
    } finally { await new Promise(resolve => server.httpServer.close(resolve)); }
});
