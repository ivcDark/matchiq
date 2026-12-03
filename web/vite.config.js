import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';

const viteHostPort = Number(process.env.VITE_HOST_PORT || 5173);
const vitePublicOrigin = process.env.VITE_DEV_SERVER_URL || `http://localhost:${viteHostPort}`;

export default defineConfig({
    plugins: [
        // Ensure .vue SFCs transform before laravel-vite / import-analysis.
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        laravel({
            input: 'resources/js/app.js',
            refresh: true,
        }),
    ],
    server: {
        host: '0.0.0.0',
        port: 5173,
        strictPort: true,
        // Browser-facing origin when host port ≠ container 5173 (e.g. 5174).
        origin: vitePublicOrigin,
        // Page is served from APP_URL (:8000), assets from mapped Vite port — allow that origin.
        cors: {
            origin: [
                'http://localhost:8000',
                'http://127.0.0.1:8000',
                vitePublicOrigin,
            ],
        },
        hmr: {
            host: 'localhost',
            // Host-mapped port from docker-compose (VITE_HOST_PORT); defaults to 5173.
            clientPort: viteHostPort,
        },
        watch: {
            usePolling: true,
        },
    },
});
