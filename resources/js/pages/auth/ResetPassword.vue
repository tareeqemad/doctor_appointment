<script setup>
import { focus_first_error } from '@/autofocus';
import AuthSubmit from '@/components/auth/AuthSubmit.vue';
import GuestShell from '@/components/auth/GuestShell.vue';
import SignInStage from '@/components/auth/SignInStage.vue';
import { usePulse } from '@/composables/usePulse';
import { danger_msg } from '@/helpers';
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    token: { type: String, default: '' },
    email: { type: String, default: '' },
    invited: { type: Boolean, default: false },
    /** Signed in with a password they were handed: they choose their own (no emailed link, no email to type). */
    ownPassword: { type: Boolean, default: false },
});

const form = useForm({ token: props.token, email: props.email, invited: props.invited, password: '', password_confirmation: '' });
const pulse = usePulse();
const showPassword = ref(false);

/** The same rules as ResetPasswordRequest, ticked off while typing. */
const rules = computed(() => [
    { label: 'At least 12 characters', met: form.password.length >= 12 },
    { label: 'Upper and lower case letters', met: /[a-z]/.test(form.password) && /[A-Z]/.test(form.password) },
    { label: 'A number', met: /\d/.test(form.password) },
    { label: 'Both passwords match', met: form.password !== '' && form.password === form.password_confirmation },
]);
const allMet = computed(() => rules.value.every((rule) => rule.met));

/** A card under the pointer (on this page Pulse doesn't narrate the story; it helps with the form). */
const scene = ref(null);
const hovering = computed(() => scene.value?.source === 'hover' && !pulse.busy.value);

const mood = computed(() => {
    if (pulse.poked.value || allMet.value) return 'happy';
    if (form.hasErrors) return 'sad';
    if (['password', 'password_confirmation'].includes(pulse.focused.value)) return showPassword.value ? 'peek' : 'shy';
    return pulse.focused.value || hovering.value ? 'looking' : 'idle';
});
const message = computed(() => {
    if (pulse.capsLock.value && ['password', 'password_confirmation'].includes(pulse.focused.value)) return 'Caps Lock is on!';
    if (allMet.value) return 'Strong one! Save it and sign in.';
    if (form.hasErrors) return 'Almost there. One more go?';
    if (mood.value === 'shy') return 'Eyes closed. Make it a strong one!';
    if (hovering.value) return scene.value.message;
    return 'Pick a new password. I will tick the rules as you type.';
});

const lookAt = computed(() => (hovering.value ? scene.value.lookAt : pulse.lookAt.value));

const submit = () =>
    form.post(props.ownPassword ? '/account/password' : '/reset-password', {
        onError: (errors) => {
            danger_msg(Object.values(errors)[0]);
            focus_first_error();
        },
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
</script>

<template>
    <GuestShell title="Set your password">
        <template #art>
            <SignInStage :mood="mood" :message="message" :look-at="lookAt" :beat="pulse.beat.value" @poke="pulse.poke" @attention="scene = $event" />
        </template>

        <form novalidate @submit.prevent="submit">
            <h1>Set your password</h1>
            <p class="login-sub">
                {{ ownPassword ? 'Welcome! You signed in with a password you were given: choose your own, only you will know it.' : invited ? 'Welcome to the team. Choose the password you\'ll sign in with.' : "Choose the password you'll sign in with." }}
            </p>

            <input v-if="ownPassword" type="hidden" name="email" autocomplete="username" :value="email" />
            <label v-else class="login-field" :class="{ 'has-error': form.errors.email }">
                <span>Email</span>
                <div class="login-input">
                    <i class="ti ti-mail" />
                    <input v-model="form.email" v-bind="pulse.field" type="email" name="email" autocomplete="username" required :aria-invalid="Boolean(form.errors.email)" />
                </div>
            </label>

            <label class="login-field" :class="{ 'has-error': form.errors.password }">
                <span>New password</span>
                <div class="login-input">
                    <i class="ti ti-lock" />
                    <input
                        v-model="form.password"
                        v-autofocus
                        v-bind="pulse.field"
                        :type="showPassword ? 'text' : 'password'"
                        name="password"
                        autocomplete="new-password"
                        required
                        :aria-invalid="Boolean(form.errors.password)"
                        @input="form.clearErrors('password')"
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
            </label>

            <label class="login-field">
                <span>Repeat the password</span>
                <div class="login-input">
                    <i class="ti ti-lock" />
                    <input v-model="form.password_confirmation" v-bind="pulse.field" :type="showPassword ? 'text' : 'password'" name="password_confirmation" autocomplete="new-password" required />
                </div>
            </label>

            <ul class="login-rules" aria-label="Password rules">
                <li v-for="rule in rules" :key="rule.label" :class="{ 'is-met': rule.met }">
                    <i class="ti" :class="rule.met ? 'ti-circle-check' : 'ti-circle'" aria-hidden="true" />
                    {{ rule.label }}
                </li>
            </ul>

            <AuthSubmit :state="form.processing ? 'loading' : 'idle'" :labels="{ idle: 'Save password', loading: 'Saving' }" />
        </form>
    </GuestShell>
</template>
