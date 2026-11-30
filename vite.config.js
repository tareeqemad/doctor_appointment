import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

/*
 | The Nowa admin theme (Bootstrap 5) is served as static files from public/theme.
 | Vite only bundles OUR code: resources/css/app.css (overrides) and resources/js/app.js.
 */
export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
