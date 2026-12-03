<!--
    The lock screen's card: who is signed in, their password, and "Not you? Sign out". Used over the
    app (ScreenLock) and as its own page (pages/auth/Locked.vue). It answers with JSON
    (ScreenLockController@unlock), so the page under the lock and its unsaved work stay as they were.

    <UnlockForm name="Danielle Rivera" email="…" note="…" v-model:state="state" @unlocked="(to) => …" />
    state: idle | typing | error | success   (for Pulse's face)
-->
<script setup>
import AuthSubmit from '@/components/auth/AuthSubmit.vue';
import { forgetSharedActivity, tellOtherTabs } from '@/session';
import { computed, nextTick, ref } from 'vue';

defineProps({
    name: { type: String, required: true },
    email: { type: String, required: true },
    note: { type: String, default: 'Your work is waiting, just as you left it.' },
});

const emit = defineEmits(['unlocked']);
const state = defineModel('state', { type: String, default: 'idle' });

const password = ref('');
const showPassword = ref(false);
const error = ref('');
const sending = ref(false);
const field = ref(null);
/** The default picture everyone has until profiles get photos (public/images, like <x-avatar>). */
const avatar = '/images/avatar-default.svg';
const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

const buttonState = computed(() => {
    if (state.value === 'success') return 'success';
    if (sending.value) return 'loading';
    return error.value ? 'error' : 'idle';
});

function typed() {
    error.value = '';
    state.value = password.value ? 'typing' : 'idle';
}

async function unlock() {
    if (sending.value) return;
    if (!password.value) {
        error.value = 'Type your password to unlock.';
        state.value = 'error';
        return;
    }

    sending.value = true;
    try {
        const response = await fetch('/locked/unlock', {
            method: 'POST',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            body: JSON.stringify({ password: password.value }),
        });
        const body = await response.json().catch(() => null);

        // the session ended while they were away (or the tries ran out): the whole sign-in again
        if (response.status === 401 || response.status === 419 || body?.signedOut) {
            tellOtherTabs('signed-out');
            window.location.assign(body?.to ?? '/login');
            return;
        }
        if (!response.ok) {
            throw new Error(body?.errors?.password?.[0] ?? body?.message ?? 'That didn’t work. Please try again.');
        }

        state.value = 'success';
        emit('unlocked', body.to);
    } catch (problem) {
        error.value = problem instanceof TypeError ? 'No connection. Check the internet and try again.' : problem.message;
        state.value = 'error';
        await nextTick();
        field.value?.select();
    } finally {
        sending.value = false;
        password.value = state.value === 'success' ? '' : password.value;
    }
}

function signOut() {
    tellOtherTabs('signed-out');
    forgetSharedActivity();
}

/** The overlay focuses the password when it appears. */
defineExpose({ focus: () => field.value?.focus() });
</script>

<template>
    <div>
        <form novalidate @submit.prevent="unlock">
            <div class="unlock-who">
                <img :src="avatar" alt="" class="app-avatar app-avatar-lg" />
                <span>
                    <b>{{ name }}</b>
                    <small>{{ email }}</small>
                </span>
            </div>

            <h1>Your screen is locked</h1>
            <p class="login-sub">You were away for a while, so we covered everything to keep it private. Type your password to pick up where you left off.</p>

            <label class="login-field" :class="{ 'has-error': error }">
                <span>Password</span>
                <div class="login-input">
                    <i class="ti ti-lock" />
                    <input
                        ref="field"
                        v-model="password"
                        :type="showPassword ? 'text' : 'password'"
                        name="password"
                        autocomplete="current-password"
                        placeholder="••••••••"
                        required
                        :aria-invalid="Boolean(error)"
                        aria-describedby="unlock-error"
                        @input="typed"
                    />
                    <button
                        type="button"
                        class="login-eye"
                        :aria-label="showPassword ? 'Hide password' : 'Show password'"
                        :title="showPassword ? 'Hide password' : 'Show password'"
                        @mousedown.prevent
                        @click="showPassword = !showPassword"
                    >
                        <i class="ti" :class="showPassword ? 'ti-eye-off' : 'ti-eye'" />
                    </button>
                </div>
                <small v-if="error" id="unlock-error" class="unlock-error" role="alert">{{ error }}</small>
            </label>

            <AuthSubmit :state="buttonState" :labels="{ idle: 'Unlock', loading: 'Checking', success: 'Welcome back', error: 'Try again' }" />
        </form>

        <form method="POST" action="/logout" class="login-foot" @submit="signOut">
            <input type="hidden" name="_token" :value="csrfToken" />
            <span><i class="ti ti-shield-check" /> {{ note }}</span>
            <button type="submit" class="login-link login-text-button">Not you? Sign out</button>
        </form>
    </div>
</template>
