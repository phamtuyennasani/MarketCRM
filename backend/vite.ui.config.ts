import { defineConfig } from 'vite';
import vue from '@vitejs/plugin-vue';
import { fileURLToPath } from 'node:url';

// Frontend review entry: no Laravel, session, API, database or service worker.
export default defineConfig({
    plugins: [vue()],
    base: './',
    publicDir: false,
    server: { host: '127.0.0.1', port: 18032, strictPort: true },
    build: {
        outDir: 'public/crm-ui',
        emptyOutDir: true,
        rollupOptions: { input: fileURLToPath(new URL('./crm.html', import.meta.url)) },
    },
});
