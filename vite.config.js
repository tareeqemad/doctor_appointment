import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import { readFileSync, readdirSync, statSync, existsSync } from 'node:fs';
import { join } from 'node:path';

/*
 | Vite builds, in this order: resources/css/bootstrap.scss (the parts of Bootstrap we use),
 | resources/css/app.css (the look) and resources/js/app.js (the Vue app, with the Bootstrap
 | dropdown and the icons below). Choices.js is still served as static files from public/theme.
 */

/**
 * Tabler icons, only the ones we use. The code keeps writing `<i class="ti ti-search">` (Vue,
 * Blade, and names sent from PHP such as config/navigation.php); this plugin finds every `ti-*`
 * name in those sources and makes `virtual:tabler-icons.css` with just those icons, each an SVG
 * mask painted in the text colour (so `color` and `font-size` work as they did with the font).
 * About 94 icons instead of a 370 KB font of 5,000. An unknown name fails the build (and shows in
 * dev), instead of an empty square in the page.
 */
function tablerIcons() {
    const virtualId = 'virtual:tabler-icons.css';
    const resolvedId = '/__tabler-icons.css';
    const roots = ['resources/js', 'resources/views', 'app', 'config'];
    const svgDir = 'node_modules/@tabler/icons/icons';
    const iconName = /(?<![\w-])ti-([a-z0-9]+(?:-[a-z0-9]+)*)/g;

    const files = (dir) =>
        existsSync(dir)
            ? readdirSync(dir).flatMap((entry) => {
                  const path = join(dir, entry);
                  return statSync(path).isDirectory() ? files(path) : /\.(vue|js|php)$/.test(entry) ? [path] : [];
              })
            : [];
    const isSource = (file) => roots.some((root) => file.replaceAll('\\', '/').includes(`/${root}/`)) && /\.(vue|js|php)$/.test(file);

    function css(context) {
        const sources = roots.flatMap(files);
        sources.forEach((file) => context.addWatchFile?.(file));
        const names = [...new Set(sources.flatMap((file) => [...readFileSync(file, 'utf8').matchAll(iconName)].map((m) => m[1])))].sort();

        const missing = names.filter((name) => !existsSync(join(svgDir, `${name}.svg`)));
        if (missing.length) {
            context.error(`Unknown Tabler icon(s): ${missing.map((n) => `ti-${n}`).join(', ')}. Pick a name from node_modules/@tabler/icons/icons.`);
        }

        const masks = names.map((name) => {
            const svg = readFileSync(join(svgDir, `${name}.svg`), 'utf8')
                .replace(/<desc>.*?<\/desc>/s, '')
                .replace(/<path stroke="none" d="M0 0h24v24H0z" fill="none"\s*\/>/, '')
                .replace(/\s+class="[^"]*"/, '')
                .replace(/currentColor/g, '#000')
                .replace(/\s*\n\s*/g, ' ')
                .trim();
            return `.ti-${name}{--ti:url("data:image/svg+xml,${encodeURIComponent(svg)}")}`;
        });

        return [
            '.ti{display:inline-block;line-height:1;font-style:normal}',
            '.ti::before{content:"";display:inline-block;width:1em;height:1em;vertical-align:-0.125em;background-color:currentColor;-webkit-mask:var(--ti) center/contain no-repeat;mask:var(--ti) center/contain no-repeat}',
            ...masks,
        ].join('\n');
    }

    return {
        name: 'tabler-icons',
        resolveId: (id) => (id === virtualId ? resolvedId : null),
        load(id) {
            return id === resolvedId ? css(this) : null;
        },
        handleHotUpdate({ file, server, modules }) {
            const icons = server.moduleGraph.getModuleById(resolvedId);
            if (icons && isSource(file)) {
                server.moduleGraph.invalidateModule(icons);
                return [...modules, icons];
            }
        },
    };
}

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/bootstrap.scss', 'resources/css/app.css', 'resources/js/app.js', 'resources/css/site.css'],
            refresh: true,
        }),
        vue(),
        tablerIcons(),
    ],
    resolve: {
        alias: { '@': '/resources/js' },
    },
    css: {
        preprocessorOptions: {
            // Bootstrap 5.3 still uses Sass's @import and old colour functions: quiet about its code, not ours.
            scss: { quietDeps: true, silenceDeprecations: ['import', 'global-builtin', 'color-functions'] },
        },
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
