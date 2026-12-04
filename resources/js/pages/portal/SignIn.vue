<script setup>
import { focus_first_error } from '@/autofocus';
import AuthSubmit from '@/components/auth/AuthSubmit.vue';
import PortalShell from '@/components/portal/PortalShell.vue';
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    /** the address they asked a code for before, so they needn't type it again */
    email: { type: String, default: null },
    signedOut: { type: Boolean, default: false },
});

const form = useForm({ email: props.email ?? '', password: '' });
const codeForm = useForm({ email: '' });
const showPassword = ref(false);

const state = computed(() => (form.processing ? 'loading' : form.hasErrors ? 'error' : 'idle'));

const signIn = () => form.post('/portal/login', { onError: () => focus_first_error(), onFinish: () => form.reset('password') });

/** No password (or forgot it): a code goes to the email typed above. */
function emailCode() {
    if (!form.email.trim()) {
        form.setError('email', 'Type your email first: the code goes there.');
        focus_first_error();
        return;
    }
    codeForm.email = form.email;
    codeForm.post('/portal/code');
}
</script>

<template>
    <PortalShell title="Sign in">
        <form novalidate @submit.prevent="signIn">
            <h1>{{ signedOut ? 'See you soon' : 'Your client portal' }}</h1>
            <p class="login-sub">Sign in with the email your clinic invited.</p>

            <label class="login-field" :class="{ 'has-error': form.errors.email }">
                <span>Email</span>
                <div class="login-input">
                    <i class="ti ti-mail" />
                    <input v-model="form.email" v-autofocus type="email" name="email" autocomplete="username" required :aria-invalid="Boolean(form.errors.email)" @input="form.clearErrors()" />
                </div>
            </label>
            <p v-if="form.errors.email" class="booking-hint is-error">{{ form.errors.email }}</p>

            <label class="login-field" :class="{ 'has-error': form.errors.password }">
                <span>Password</span>
                <div class="login-input">
                    <i class="ti ti-lock" />
                    <input v-model="form.password" :type="showPassword ? 'text' : 'password'" name="password" autocomplete="current-password" required @input="form.clearErrors()" />
                    <button type="button" class="login-eye" :aria-label="showPassword ? 'Hide password' : 'Show password'" :title="showPassword ? 'Hide password' : 'Show password'" @mousedown.prevent @click="showPassword = !showPassword">
                        <i class="ti" :class="showPassword ? 'ti-eye-off' : 'ti-eye'" />
                    </button>
                </div>
            </label>

            <AuthSubmit :state="state" :labels="{ idle: 'Sign in', loading: 'Checking', error: 'Try again' }" />

            <div class="portal-or" role="separator"><span>or</span></div>
            <button type="button" class="portal-alt" :disabled="codeForm.processing" @click="emailCode">
                <i class="ti ti-mail-fast" aria-hidden="true" />
                <span>
                    <b>Email me a code</b>
                    <small>No password needed. Also the way in if you forgot yours.</small>
                </span>
            </button>
        </form>
    </PortalShell>
</template>
