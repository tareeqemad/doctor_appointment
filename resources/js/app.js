// Self-hosted UI font (bundled by Vite: no external font requests)
import '@fontsource-variable/plus-jakarta-sans';

import './shell';
import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { autofocus } from './autofocus';
import { app_name } from './helpers';

createInertiaApp({
    title: (title) => (title ? `${title} · ${app_name}` : app_name),
    resolve: (name) => import.meta.glob('./pages/**/*.vue', { eager: true })[`./pages/${name}.vue`],
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .directive('autofocus', autofocus)
            .mount(el);
    },
    progress: { color: '#4F46E5' },
});
