/*
 | One sign-in, many tabs: what happens in one (locked, unlocked, signed out) the others follow, and
 | someone working in any tab counts as working in all of them.
 |
 |   tellOtherTabs('locked');                       // 'locked' | 'unlocked' | 'signed-out'
 |   const stop = onOtherTab((news) => …);
 |   noteSharedActivity(); lastSharedActivity();    // milliseconds, Date.now()
 */
const CHANNEL = 'vistora-session';
const ACTIVITY_KEY = 'vistora.last-active';

const channel = typeof BroadcastChannel === 'function' ? new BroadcastChannel(CHANNEL) : null;

export function tellOtherTabs(news) {
    channel?.postMessage(news);
}

export function onOtherTab(listener) {
    const handler = (event) => listener(event.data);
    channel?.addEventListener('message', handler);

    return () => channel?.removeEventListener('message', handler);
}

export function noteSharedActivity(at = Date.now()) {
    try {
        localStorage.setItem(ACTIVITY_KEY, String(at));
    } catch {
        // storage blocked (private window): this tab keeps its own time
    }
}

export function lastSharedActivity() {
    try {
        return Number(localStorage.getItem(ACTIVITY_KEY)) || 0;
    } catch {
        return 0;
    }
}

export function forgetSharedActivity() {
    try {
        localStorage.removeItem(ACTIVITY_KEY);
    } catch {
        // nothing kept
    }
}
