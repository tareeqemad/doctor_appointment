<!--
    A key or token pasted from another service (Twilio, Stripe): hidden as typed, with an eye to show it.
    Never filled back in from the server: what was saved stays there.

    <FilterField label="Auth Token" for="textingToken" :error="form.errors.auth_token">
        <SecretInput id="textingToken" v-model="form.auth_token" :invalid="Boolean(form.errors.auth_token)" />
    </FilterField>
-->
<script setup>
import { ref } from 'vue';

const value = defineModel({ type: String, default: '' });

defineProps({
    id: { type: String, required: true },
    invalid: Boolean,
    placeholder: String,
});

const shown = ref(false);
</script>

<template>
    <div class="secret-input">
        <input :id="id" v-model="value" :type="shown ? 'text' : 'password'" class="form-control" :class="{ 'is-invalid': invalid }" :placeholder="placeholder" autocomplete="off" spellcheck="false" />
        <button type="button" class="plain-link" :aria-label="shown ? 'Hide it' : 'Show it'" :aria-pressed="shown" @click="shown = !shown">
            <i :class="shown ? 'ti ti-eye-off' : 'ti ti-eye'" aria-hidden="true"></i>
        </button>
    </div>
</template>
