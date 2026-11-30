/*
 | Infinite scroll for index tables (<x-index.load-more>).
 |
 | Markup (rendered by the component):
 |   <tbody id="patientRows"> <tr data-row-id="…">…</tr> </tbody>
 |   <div data-load-more data-next="/patients?page=2" data-target="patientRows">…</div>
 |
 | The server answers the same URL with JSON when asked (Accept: application/json):
 |   { "html": "<tr …>…</tr>…", "next": "/patients?page=3" | null }
 |
 | Best practices:
 |  - IntersectionObserver with a margin: the next rows load before the user reaches the end.
 |  - One request at a time, 30 s timeout (AbortController), no-store cache.
 |  - Only same-origin, same-path URLs are followed; a page is never loaded twice.
 |  - Rows already on the page (same data-row-id) are skipped, so nothing shows twice.
 |  - Failures keep the loaded rows and offer "Retry"; no observer support → "Load more" button.
 |  - aria-busy + a polite live region announce progress to screen readers.
 */

const TIMEOUT_MS = 30_000;

function samePageUrl(value) {
    const url = new URL(value, window.location.href);
    if (url.origin !== window.location.origin || url.pathname !== window.location.pathname) {
        throw new Error('Refusing to follow a URL outside this page');
    }
    return url;
}

function parseRows(html) {
    const template = document.createElement('template');
    template.innerHTML = `<table><tbody>${html}</tbody></table>`;
    return [...template.content.querySelectorAll('tbody > tr')];
}

function setUp(sentinel) {
    const target = document.getElementById(sentinel.dataset.target);
    const status = sentinel.querySelector('[data-load-status]');
    const button = sentinel.querySelector('[data-load-button]');
    const counter = document.querySelector(`[data-loaded-count="${sentinel.dataset.target}"]`);
    if (!target || !status || !button) return;

    const loaded = new Set([window.location.href]);
    let busy = false;
    let failed = false;
    let observer = null;

    const say = (message) => {
        status.textContent = message;
        status.hidden = !message;
    };

    const showButton = (label) => {
        button.textContent = label;
        button.hidden = false;
    };

    async function loadNext() {
        if (busy || !sentinel.dataset.next) return;

        busy = true;
        failed = false;
        sentinel.setAttribute('aria-busy', 'true');
        button.hidden = true;
        say('Loading more results…');

        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), TIMEOUT_MS);

        try {
            const url = samePageUrl(sentinel.dataset.next);
            if (loaded.has(url.href)) throw new Error('Page already loaded');

            const response = await fetch(url.href, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                cache: 'no-store',
                signal: controller.signal,
            });
            if (!response.ok) throw new Error(`HTTP ${response.status}`);

            const result = await response.json();
            if (typeof result?.html !== 'string') throw new Error('Unexpected response');

            const next = result.next ? samePageUrl(result.next).href : '';
            if (next && loaded.has(next)) throw new Error('Next page repeats');

            const known = new Set([...target.querySelectorAll('[data-row-id]')].map((row) => row.dataset.rowId));
            const fresh = parseRows(result.html).filter((row) => !known.has(row.dataset.rowId));
            target.append(...fresh);

            loaded.add(url.href);
            sentinel.dataset.next = next;
            if (counter) counter.textContent = target.querySelectorAll('[data-row-id]').length.toLocaleString('en-US');

            say('');
            if (!next) {
                observer?.disconnect();
                say('All results loaded.');
            } else if (!observer) {
                showButton('Load more');
            } else {
                // Re-observe: if the sentinel is still visible (short page), load again.
                observer.unobserve(sentinel);
                observer.observe(sentinel);
            }
        } catch {
            failed = true;
            say('Could not load more results. The rows above are kept.');
            showButton('Retry');
        } finally {
            clearTimeout(timer);
            busy = false;
            sentinel.setAttribute('aria-busy', 'false');
        }
    }

    button.addEventListener('click', loadNext);

    if (!sentinel.dataset.next) return;

    if ('IntersectionObserver' in window) {
        observer = new IntersectionObserver(
            (entries) => {
                if (!failed && entries.some((entry) => entry.isIntersecting)) loadNext();
            },
            { rootMargin: '400px 0px' },
        );
        observer.observe(sentinel);
    } else {
        showButton('Load more');
    }
}

document.querySelectorAll('[data-load-more]').forEach(setUp);
