/*
 | Behaviour of the app shell (resources/views/app.blade.php and its layout components):
 | light / dark, the sidebar (collapse on desktop, slide in on phones), menu groups,
 | back to top, and "/" to search patients. The sign-in pages use setThemeMode only.
 */

// Bootstrap's dropdown (the user menu, data-bs-toggle="dropdown"): the only Bootstrap script we use.
import 'bootstrap/js/dist/dropdown';

const THEME_KEY = 'clinic-theme-mode';
const SIDEBAR_KEY = 'clinic-sidebar';
const html = document.documentElement;
const isPhone = () => window.matchMedia('(max-width: 991.98px)').matches;

function remember(key, value) {
    try {
        localStorage.setItem(key, value);
    } catch {
        // storage unavailable (private mode): the choice still applies to this page
    }
}

/** Light or dark for the whole app (the sign-in pages use the same preference). */
export function setThemeMode(mode) {
    html.setAttribute('data-theme-mode', mode);
    html.setAttribute('data-bs-theme', mode); // Bootstrap's own components (dropdowns, switches)
    remember(THEME_KEY, mode);
}

// <button data-theme-set="light|dark">; CSS marks the current one.
function initThemeSwitch() {
    document.querySelectorAll('[data-theme-set]').forEach((button) =>
        button.addEventListener('click', () => setThemeMode(button.dataset.themeSet)),
    );
}

// Desktop: collapse to icons (remembered). Phones: slide the menu in over the page.
function initSidebar() {
    document.querySelectorAll('[data-sidebar-toggle]').forEach((button) =>
        button.addEventListener('click', () => {
            if (isPhone()) {
                html.classList.toggle('sidebar-open');
                return;
            }
            const collapsed = html.classList.toggle('sidebar-collapsed');
            remember(SIDEBAR_KEY, collapsed ? 'collapsed' : 'open');
        }),
    );

    const close = () => html.classList.remove('sidebar-open');
    document.querySelectorAll('[data-sidebar-close]').forEach((el) => el.addEventListener('click', close));
    document.addEventListener('keydown', (e) => e.key === 'Escape' && close());
}

// A group (Settings ›) opens and closes in place; in the collapsed sidebar it expands the sidebar first.
function initMenuGroups() {
    document.querySelectorAll('[data-nav-group]').forEach((button) =>
        button.addEventListener('click', () => {
            if (html.classList.contains('sidebar-collapsed')) {
                html.classList.remove('sidebar-collapsed');
                remember(SIDEBAR_KEY, 'open');
            }
            const open = button.closest('.nav-group').classList.toggle('is-open');
            button.setAttribute('aria-expanded', String(open));
        }),
    );
}

function initBackToTop() {
    const button = document.querySelector('[data-back-to-top]');
    if (!button) return;

    const update = () => button.classList.toggle('is-visible', window.scrollY > 300);
    window.addEventListener('scroll', update, { passive: true });
    button.addEventListener('click', () => window.scrollTo({ top: 0, behavior: 'smooth' }));
    update();
}

/**
 * The sidebar counts (Inbox, Notes: <span data-nav-count>), from the 'waiting' prop every full page
 * visit carries (App\\Support\\WaitingWork): a note signed or a call returned shows at once.
 */
export function showWaiting(waiting) {
    if (!waiting) return; // a partial reload: the counts weren't asked for
    document.querySelectorAll('[data-nav-count]').forEach((badge) => {
        const { count = 0, urgent = false } = waiting[badge.dataset.navCount] ?? {};
        badge.textContent = count > 99 ? '99+' : count;
        badge.hidden = count === 0;
        badge.classList.toggle('is-urgent', urgent);
    });
}

// Press "/" anywhere (outside a text field) to jump to the patient search.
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

initThemeSwitch();
initSidebar();
initMenuGroups();
initBackToTop();
initSearchShortcut();
