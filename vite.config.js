import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

// Everything is bundled locally: outlet servers must work without internet (no CDNs, no web fonts).
export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/js/app.js'],
            refresh: true,
        }),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
