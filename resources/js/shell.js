/*
 | Behaviour of the app shell (resources/views/app.blade.php and its layout components):
 | light / dark, the sidebar (collapse on desktop, slide in on phones), menu groups,
 | back to top, "/" to search patients, and signing out. The sign-in pages use setThemeMode only.
 */

// Bootstrap's dropdown (the user menu, data-bs-toggle="dropdown"): the only Bootstrap script we use.
import 'bootstrap/js/dist/dropdown';
import { router } from '@inertiajs/vue3';
import { forgetSharedActivity, tellOtherTabs } from './session';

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

// Phones: the search button opens the search under the bar, focused; Escape or a visit closes it.
function initPhoneSearch() {
    const button = document.querySelector('[data-search-toggle]');
    const input = document.querySelector('[data-global-search]');
    if (!button || !input) return;

    const show = (open) => {
        html.classList.toggle('search-open', open);
        button.setAttribute('aria-expanded', String(open));
        if (open) input.focus();
    };
    button.addEventListener('click', () => show(!html.classList.contains('search-open')));
    document.addEventListener('keydown', (e) => e.key === 'Escape' && show(false));
    router.on('navigate', () => show(false));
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

/**
 * Live search in the header: a few matches under the box as you type (POSTed, like every search:
 * nothing about a person in a URL, and audited). ↑/↓ pick, Enter opens the chart; Enter with none
 * picked, or "See all", lists every match on the people page. Results are built as text, never HTML.
 */
function initLiveSearch() {
    const input = document.querySelector('[data-global-search]');
    const list = document.getElementById('globalSearchResults');
    if (!input || !list) return;

    const token = document.querySelector('meta[name="csrf-token"]')?.content;
    let timer = null;
    let asked = 0; // the newest request: an older answer arriving late is dropped
    let active = -1;

    const options = () => [...list.querySelectorAll('[role="option"]')];
    const close = () => {
        list.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
        active = -1;
    };
    const highlight = (index) => {
        const all = options();
        active = (index + all.length) % all.length;
        all.forEach((option, i) => option.setAttribute('aria-selected', String(i === active)));
        input.setAttribute('aria-activedescendant', all[active].id);
    };
    const option = (id, main, sub, onPick) => {
        const li = document.createElement('li');
        li.id = id;
        li.setAttribute('role', 'option');
        li.setAttribute('aria-selected', 'false');
        const b = document.createElement('b');
        b.textContent = main;
        li.append(b);
        if (sub) {
            const small = document.createElement('small');
            small.textContent = sub;
            li.append(small);
        }
        li.addEventListener('mousedown', (e) => (e.preventDefault(), onPick()));
        return li;
    };
    const openPage = (url) => (close(), (input.value = ''), router.visit(url));
    const openChart = (ulid) => openPage(`${input.dataset.peopleUrl}/${ulid}`);
    const seeAll = () => (close(), input.form.requestSubmit());

    function show(matches, search) {
        list.replaceChildren();
        if (!matches.length) {
            const none = document.createElement('li');
            none.className = 'search-none';
            none.textContent = input.dataset.noneLabel;
            list.append(none);
        }
        matches.forEach((m, i) => list.append(option(`globalSearch-${i}`, m.name, m.detail, () => openChart(m.ulid))));
        // the couples and families they're seen with: their own page
        const groups = [...new Map(matches.flatMap((m) => m.groups ?? []).map((g) => [g.ulid, g])).values()];
        groups.forEach((g, i) => list.append(option(`globalSearch-g${i}`, g.name, `${g.kind} · seen together`, () => openPage(`${input.dataset.peopleUrl}/together/${g.ulid}`))));
        if (matches.length) list.append(option('globalSearch-all', `${input.dataset.allLabel} “${search}”`, null, seeAll));
        list.hidden = false;
        input.setAttribute('aria-expanded', 'true');
        active = -1;
    }

    async function lookUp(search) {
        const mine = ++asked;
        try {
            const response = await fetch(input.dataset.lookupUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ search }),
            });
            if (mine === asked && response.ok) show(await response.json(), search);
        } catch {
            // offline or signed out: the box still submits to the full list
        }
    }

    input.addEventListener('input', () => {
        clearTimeout(timer);
        const search = input.value.trim();
        if (search.length < 2) return (asked++, close());
        timer = setTimeout(() => lookUp(search), 250);
    });
    input.addEventListener('keydown', (e) => {
        if (list.hidden) return;
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            if (options().length) highlight(active + (e.key === 'ArrowDown' ? 1 : -1));
        } else if (e.key === 'Enter' && active >= 0) {
            e.preventDefault();
            options()[active].dispatchEvent(new MouseEvent('mousedown'));
        } else if (e.key === 'Escape') {
            close();
        }
    });
    input.addEventListener('blur', close);
    router.on('navigate', close);
}

/**
 * Sign out (the user menu and the sidebar, form[data-sign-out]): the button says it is on its way
 * while the sign-in page loads, can't be pressed twice, and every other tab goes to sign-in too.
 */
function initSignOut() {
    document.querySelectorAll('form[data-sign-out]').forEach((form) =>
        form.addEventListener('submit', () => {
            tellOtherTabs('signed-out');
            forgetSharedActivity();
            document.querySelectorAll('form[data-sign-out] button').forEach((button) => {
                button.disabled = true;
                button.classList.add('is-signing-out');
                button.querySelector('.ti')?.classList.replace('ti-logout', 'ti-loader');
                const label = button.querySelector('[data-sign-out-label]');
                if (label) label.textContent = 'Signing out…';
            });
        }),
    );
}

initThemeSwitch();
initSidebar();
initSignOut();
initMenuGroups();
initBackToTop();
initSearchShortcut();
initLiveSearch();
initPhoneSearch();
