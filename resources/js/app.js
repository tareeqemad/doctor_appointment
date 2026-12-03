// Self-hosted UI font (bundled by Vite: no external font requests)
import '@fontsource-variable/plus-jakarta-sans';
// Tabler icons: only those the code uses (built by the tabler-icons plugin in vite.config.js)
import 'virtual:tabler-icons.css';

import ScreenLock from './components/auth/ScreenLock.vue';
import { showWaiting } from './shell';
import { createApp, h } from 'vue';
import { createInertiaApp, router } from '@inertiajs/vue3';
import { autofocus } from './autofocus';
import { app_name } from './helpers';

createInertiaApp({
    title: (title) => (title ? `${title} · ${app_name}` : app_name),
    resolve: (name) => import.meta.glob('./pages/**/*.vue', { eager: true })[`./pages/${name}.vue`],
    setup({ el, App, props, plugin }) {
        // inside the app (not the pages before it, nor a client's link) the screen locks when left idle
        const insideApp = document.body.classList.contains('app-body');
        createApp({ render: () => [h(App, props), insideApp ? h(ScreenLock) : null] })
            .use(plugin)
            .directive('autofocus', autofocus)
            .mount(el);
    },
    progress: { color: '#4F46E5' },
});

// the sidebar is Blade, outside Vue: its counts follow each visit
router.on('navigate', (event) => showWaiting(event.detail.page.props.waiting));
