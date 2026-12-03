<!--
    The lock screen over the app (resources/js/app.js mounts it beside every page inside the app).
    After `session.lock_after` minutes with no mouse, key, touch or scroll in any tab it covers the
    page, tells the server (ScreenLockController@store) and asks for the password; the page and its
    unsaved work wait under it, untouchable (inert) and out of sight. Every tab locks and unlocks
    together (@/session).

    A minute before, a small note says it is about to lock. While someone is working, the server is
    told now and then (/still-here), so a long note written on one page never finds its session gone.
    If the session did end while they were away, it says so and leads to the sign-in page.
-->
<script setup>
import AuthFrame from '@/components/auth/AuthFrame.vue';
import PulseBuddy from '@/components/auth/PulseBuddy.vue';
import UnlockForm from '@/components/auth/UnlockForm.vue';
import { app_name } from '@/helpers';
import { lastSharedActivity, noteSharedActivity, onOtherTab, tellOtherTabs } from '@/session';
import { router, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';

/** Tell the server someone is here at most this often, and look at the clock this often. */
const PING_EVERY = 5 * 60_000;
const TICK = 1000;
const WARN_SECONDS = 60;
const ACTIVITY = ['mousemove', 'mousedown', 'keydown', 'wheel', 'touchstart', 'scroll'];

const page = usePage();
const settings = computed(() => page.props.screenLock);

const locked = ref(false);
const ended = ref(false);
const secondsLeft = ref(0);
const unlockState = ref('idle');
const form = ref(null);

let lastActive = Date.now();
let lastShared = 0;
let lastPing = Date.now();
let timer;
let titleBefore = '';

function noteActivity() {
    if (locked.value) return;
    lastActive = Date.now();
    secondsLeft.value = 0;
    if (lastActive - lastShared > 10_000) {
        lastShared = lastActive;
        noteSharedActivity(lastActive);
    }
}

function tick() {
    if (locked.value || !settings.value?.minutes) return;   // 0 minutes: the screen never locks
    const idle = Date.now() - Math.max(lastActive, lastSharedActivity());
    const limit = settings.value.minutes * 60_000;
    if (idle >= limit) {
        lock();
        return;
    }
    const left = Math.ceil((limit - idle) / 1000);
    secondsLeft.value = left <= WARN_SECONDS ? left : 0;
    if (lastActive > lastPing && Date.now() - lastPing >= PING_EVERY) ping();
}

async function post(url) {
    const token = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    return fetch(url, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
}

async function ping() {
    lastPing = Date.now();
    const response = await post('/still-here').catch(() => null);
    if (response?.status === 423) lock({ tellServer: false });
    if (response?.status === 401 || response?.status === 419) sessionEnded();
}

/** Everything else on the page: out of reach while locked (keyboard, clicks, screen readers). */
function setPageInert(inert) {
    document.querySelectorAll('body > *:not(.screen-lock)').forEach((element) => (element.inert = inert));
}

async function lock({ tellServer = true } = {}) {
    if (locked.value) return;
    locked.value = true;
    secondsLeft.value = 0;
    unlockState.value = 'idle';
    titleBefore = document.title;
    document.title = `Locked · ${app_name}`;   // the tab's title may name a client
    setPageInert(true);
    if (tellServer) {
        tellOtherTabs('locked');
        const response = await post('/locked').catch(() => null);
        if (response?.status === 401 || response?.status === 419) sessionEnded();
    }
    await nextTick();
    form.value?.focus();
}

function unlocked() {
    // Pulse smiles for a moment, then the page comes back
    setTimeout(() => {
        locked.value = false;
        document.title = titleBefore;
        setPageInert(false);
        lastActive = lastPing = Date.now();
        noteSharedActivity(lastActive);
    }, 600);
}

function unlockedHere() {
    tellOtherTabs('unlocked');
    unlocked();
}

function sessionEnded() {
    ended.value = true;
    if (!locked.value) lock({ tellServer: false });
}

/** Nothing reaches the server while locked: a page's own refresh would only find the lock. */
const stopVisits = router.on('before', (event) => {
    if (locked.value) event.preventDefault();
});

const stopListening = onOtherTab((news) => {
    if (news === 'locked') lock({ tellServer: false });
    if (news === 'unlocked' && locked.value && !ended.value) unlocked();
    if (news === 'signed-out') window.location.assign('/login');
});

const onVisible = () => document.visibilityState === 'visible' && tick();

onMounted(() => {
    ACTIVITY.forEach((type) => window.addEventListener(type, noteActivity, { passive: true, capture: true }));
    document.addEventListener('visibilitychange', onVisible);
    noteSharedActivity(lastActive);
    timer = setInterval(tick, TICK);
});

onBeforeUnmount(() => {
    ACTIVITY.forEach((type) => window.removeEventListener(type, noteActivity, { capture: true }));
    document.removeEventListener('visibilitychange', onVisible);
    clearInterval(timer);
    stopVisits();
    stopListening();
});

const mood = computed(() => {
    if (ended.value) return 'sad';
    return { typing: 'shy', error: 'sad', success: 'happy' }[unlockState.value] ?? 'idle';
});
const bubble = computed(() => {
    if (ended.value) return 'You were away a long time, so I signed you out.';
    return (
        {
            typing: "I'm not looking, promise!",
            error: 'Hmm, not quite. Try once more.',
            success: 'Welcome back!',
        }[unlockState.value] ?? 'I covered your screen while you were away.'
    );
});
</script>

<template>
    <Teleport to="body">
        <div v-if="secondsLeft && !locked" class="screen-lock-soon" role="status">
            <i class="ti ti-lock" aria-hidden="true" />
            <span>Locking in {{ secondsLeft }}s to keep things private. Move the mouse to stay.</span>
        </div>

        <Transition name="screen-lock">
            <div v-if="locked && settings" class="screen-lock" role="dialog" aria-modal="true" aria-label="Screen locked">
                <AuthFrame>
                    <template #art>
                        <div class="booking-art">
                            <PulseBuddy :mood="mood" :message="bubble" />
                        </div>
                    </template>

                    <div v-if="ended" class="login-sent">
                        <div class="login-sent-icon"><i class="ti ti-logout" /></div>
                        <h1>You were signed out</h1>
                        <p class="login-sub">You were away longer than your session lasts, so we signed you out to keep things private. Sign in again to carry on.</p>
                        <a href="/login" class="login-submit is-idle">
                            <span class="login-submit-label">Sign in again</span>
                            <span class="login-submit-chip" aria-hidden="true"><i class="ti ti-arrow-right login-submit-arrow" /></span>
                        </a>
                    </div>
                    <UnlockForm v-else ref="form" v-model:state="unlockState" :name="settings.name" :email="settings.email" @unlocked="unlockedHere" />
                </AuthFrame>
            </div>
        </Transition>
    </Teleport>
</template>
