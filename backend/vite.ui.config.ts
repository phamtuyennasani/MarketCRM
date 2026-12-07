import { defineConfig, type Plugin } from 'vite';
import vue from '@vitejs/plugin-vue';
import { fileURLToPath } from 'node:url';

// Serve clean frontend URLs without sending them to Laravel or an API.
function crmEntryFallback(): Plugin {
    const install = (server: { config: { base: string }; middlewares: { use: (middleware: (req: { method?: string; url?: string; headers: { accept?: string } }, res: unknown, next: () => void) => void) => void } }) => {
        server.middlewares.use((req, _res, next) => {
            const path = (req.url ?? '/').split('?')[0]!;
            if ((req.method === 'GET' || req.method === 'HEAD') && req.headers.accept?.includes('text/html') && !/^\/(?:api|resources|assets|@[^/]+)(?:\/|$)/.test(path) && !/\.[a-z0-9]+$/i.test(path)) req.url = `${server.config.base}crm.html`;
            next();
        });
    };
    return { name: 'crm-frontend-entry', configureServer: install, configurePreviewServer: install };
}

// Frontend review entry: no Laravel, session, API, database or service worker.
export default defineConfig(({ command, isPreview }) => ({
    plugins: [vue(), crmEntryFallback()],
    base: command === 'build' || isPreview ? '/crm-ui/' : '/',
    publicDir: false,
    server: { host: '127.0.0.1', port: 18032, strictPort: true },
    build: {
        outDir: 'public/crm-ui',
        emptyOutDir: true,
        rollupOptions: { input: fileURLToPath(new URL('./crm.html', import.meta.url)) },
    },
}));
