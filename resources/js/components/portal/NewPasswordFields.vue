<!--
  A new password and its repeat, with the rules (Password::defaults on the server) ticked off as they type.
  Binds `password` and `password_confirmation` on the parent's useForm.

  <NewPasswordFields :form="form" autofocus />
-->
<script setup>
import { computed, ref } from 'vue';

const props = defineProps({
    form: { type: Object, required: true },
    autofocus: { type: Boolean, default: false },
});

const show = ref(false);

/** The same rules as the server's, ticked off while typing (it also checks the password isn't a known leaked one). */
const rules = computed(() => [
    { label: 'At least 12 characters', met: props.form.password.length >= 12 },
    { label: 'Upper and lower case letters', met: /[a-z]/.test(props.form.password) && /[A-Z]/.test(props.form.password) },
    { label: 'A number', met: /\d/.test(props.form.password) },
    { label: 'Both passwords match', met: props.form.password !== '' && props.form.password === props.form.password_confirmation },
]);
</script>

<template>
    <label class="login-field" :class="{ 'has-error': form.errors.password }">
        <span>Choose a password</span>
        <div class="login-input">
            <i class="ti ti-lock" />
            <input
                v-model="form.password"
                v-autofocus="autofocus"
                :type="show ? 'text' : 'password'"
                name="password"
                autocomplete="new-password"
                required
                :aria-invalid="Boolean(form.errors.password)"
                @input="form.clearErrors('password')"
            />
            <button type="button" class="login-eye" :aria-label="show ? 'Hide password' : 'Show password'" :title="show ? 'Hide password' : 'Show password'" @mousedown.prevent @click="show = !show">
                <i class="ti" :class="show ? 'ti-eye-off' : 'ti-eye'" />
            </button>
        </div>
    </label>
    <p v-if="form.errors.password" class="booking-hint is-error">{{ form.errors.password }}</p>

    <label class="login-field">
        <span>Repeat the password</span>
        <div class="login-input">
            <i class="ti ti-lock" />
            <input v-model="form.password_confirmation" :type="show ? 'text' : 'password'" name="password_confirmation" autocomplete="new-password" required />
        </div>
    </label>

    <ul class="login-rules" aria-label="Password rules">
        <li v-for="rule in rules" :key="rule.label" :class="{ 'is-met': rule.met }">
            <i class="ti" :class="rule.met ? 'ti-circle-check' : 'ti-circle'" aria-hidden="true" />
            {{ rule.label }}
        </li>
    </ul>
</template>
