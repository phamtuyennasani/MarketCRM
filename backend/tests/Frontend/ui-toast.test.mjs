import test, { after } from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'vite';
import { fileURLToPath } from 'node:url';
const vite = await createServer({ configFile: fileURLToPath(new URL('../../vite.ui.config.ts', import.meta.url)), server: { middlewareMode: true, hmr: false }, logLevel: 'error' });
after(() => vite.close());
const { notify, toast, dismissToast, registerDialog, unregisterDialog, dialogHost } = await vite.ssrLoadModule('/resources/js/ui/state.ts');
test('a new toast replaces the old message and restarts its five-second lifetime', t => {
    t.mock.timers.enable({ apis: ['setTimeout'] });
    try {
        notify('Thiếu tên', 'error');
        const first = toast.value.id;
        t.mock.timers.tick(4999);
        assert.equal(toast.value.message, 'Thiếu tên');
        notify('Thiếu mã', 'error');
        assert.notEqual(toast.value.id, first);
        t.mock.timers.tick(4999);
        assert.equal(toast.value.message, 'Thiếu mã');
        t.mock.timers.tick(1);
        assert.equal(toast.value, null);
        notify('Đã lưu'); dismissToast(); t.mock.timers.tick(5000);
        assert.equal(toast.value, null);
    } finally { dismissToast(); }
});
test('toast host follows nested dialogs and drops closed or detached hosts', () => {
    const parent = { isConnected: true, open: true }, child = { isConnected: true, open: true };
    registerDialog(parent); registerDialog(child);
    assert.equal(dialogHost.value, child);
    unregisterDialog(child); assert.equal(dialogHost.value, parent);
    registerDialog(child); parent.open = false;
    unregisterDialog(child); assert.equal(dialogHost.value, null);
    parent.open = true; registerDialog(parent); parent.isConnected = false;
    unregisterDialog(parent); assert.equal(dialogHost.value, null);
});
