import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/images/logo.png',
            ],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        host: '0.0.0.0',
        port: 5173,
        strictPort: true,
        hmr: {
            host: '127.0.0.1',
        },
        watch: {
            usePolling: true,
            interval: 2000,
            ignored: [
                '**/storage/framework/views/**',
                '**/node_modules/**',
                '**/vendor/**',
                '**/storage/**',
                '**/public/**',
            ],
        },
    },
});
