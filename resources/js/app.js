// Self-hosted UI font (bundled by Vite: no external font requests)
import '@fontsource-variable/plus-jakarta-sans';

import './theme';
import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { autofocus } from './autofocus';

const appName = import.meta.env.VITE_APP_NAME || 'Clinic Desk';

createInertiaApp({
    title: (title) => (title ? `${title} · ${appName}` : appName),
    resolve: (name) => import.meta.glob('./pages/**/*.vue', { eager: true })[`./pages/${name}.vue`],
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .directive('autofocus', autofocus)
            .mount(el);
    },
    progress: { color: '#4F46E5' },
});
