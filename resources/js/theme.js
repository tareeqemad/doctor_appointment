/*
 | Theme behaviour for the Nowa admin layout.
 | Replaces the template's demo-heavy custom.js / main.js with only what the app uses.
 | Globals (bootstrap, SimpleBar, Waves) come from the static scripts in public/theme/libs.
 */

const THEME_KEY = 'clinic-theme-mode';
const html = document.documentElement;

// The sidebar stays dark in both modes (data-menu-styles="dark" is fixed in the layout).
export function setThemeMode(mode) {
    html.setAttribute('data-theme-mode', mode);
    html.setAttribute('data-header-styles', mode);
    try {
        localStorage.setItem(THEME_KEY, mode);
    } catch {
        // storage unavailable (private mode): the toggle still works for this page
    }
}

function initThemeToggle() {
    document.querySelectorAll('[data-theme-toggle]').forEach((el) =>
        el.addEventListener('click', (e) => {
            e.preventDefault();
            setThemeMode(html.getAttribute('data-theme-mode') === 'dark' ? 'light' : 'dark');
        }),
    );
}

function initFullscreen() {
    document.querySelectorAll('[data-fullscreen-toggle]').forEach((el) =>
        el.addEventListener('click', (e) => {
            e.preventDefault();
            document.fullscreenElement ? document.exitFullscreen() : html.requestFullscreen();
        }),
    );

    document.addEventListener('fullscreenchange', () => {
        const on = Boolean(document.fullscreenElement);
        document.querySelectorAll('.full-screen-open').forEach((i) => i.classList.toggle('d-none', on));
        document.querySelectorAll('.full-screen-close').forEach((i) => i.classList.toggle('d-none', !on));
    });
}

function initScrollToTop() {
    const button = document.querySelector('.scrollToTop');
    if (!button) return;

    window.addEventListener('scroll', () => {
        button.style.display = window.scrollY > 100 ? 'flex' : 'none';
    });
    button.addEventListener('click', () => window.scrollTo({ top: 0, behavior: 'smooth' }));
}

function initBootstrapPlugins() {
    document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((el) => new bootstrap.Tooltip(el));
    document.querySelectorAll('[data-bs-toggle="popover"]').forEach((el) => new bootstrap.Popover(el));
}

function initScrollAreas() {
    document.querySelectorAll('[data-simplebar-auto]').forEach((el) => new SimpleBar(el, { autoHide: true }));
}

function initWaves() {
    if (!window.Waves) return;
    Waves.attach('.btn-wave', ['waves-light']);
    Waves.init();
}

// Press "/" anywhere (outside a text field) to jump to the patient search
function initSearchShortcut() {
    const input = document.querySelector('[data-global-search]');
    if (!input) return;

    document.addEventListener('keydown', (e) => {
        const typing = e.target.closest('input, textarea, select, [contenteditable="true"]');
        if (e.key === '/' && !typing && !e.ctrlKey && !e.metaKey && !e.altKey) {
            e.preventDefault();
            input.focus();
        }
    });
}

function hideLoader() {
    document.getElementById('loader')?.classList.add('d-none');
}

initThemeToggle();
initFullscreen();
initScrollToTop();
initBootstrapPlugins();
initScrollAreas();
initWaves();
initSearchShortcut();

if (document.readyState === 'complete') {
    hideLoader();
} else {
    window.addEventListener('load', hideLoader);
}
