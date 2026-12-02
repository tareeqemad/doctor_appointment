<!--
    The password for a clinic's mailbox and its mail server: the server is filled in for its provider
    and tucked under "Server settings", open when it's a guess or one of them is wrong.

    <MailboxSignInFields :form="form" :provider="provider" :securities="securities" id-prefix="connect" />
-->
<script setup>
import SecretInput from '@/components/SecretInput.vue';
import FilterField from '@/components/index/FilterField.vue';
import { computed, ref } from 'vue';

const props = defineProps({
    form: { type: Object, required: true },
    provider: { type: Object, required: true },
    securities: { type: Array, required: true },
    idPrefix: { type: String, required: true },
});

const serverFields = ['smtp_host', 'smtp_port', 'smtp_security', 'username'];
const opened = ref(false);
const isGuess = computed(() => props.provider.key === null || props.provider.smtp === null);
const showServer = computed(() => opened.value || isGuess.value || serverFields.some((field) => props.form.errors[field]));
</script>

<template>
    <FilterField label="Password" :for="`${idPrefix}Password`" :error="form.errors.password" class="is-wide">
        <SecretInput :id="`${idPrefix}Password`" v-model="form.password" v-autofocus :invalid="Boolean(form.errors.password)" />
        <small class="form-note d-block mt-1">
            The one you sign in to this mailbox with. If 2-step sign-in is on, use an app password instead.
            <a v-if="provider.app_password" :href="provider.app_password" target="_blank" rel="noopener" class="plain-link">Make one <i class="ti ti-external-link" aria-hidden="true"></i></a>
        </small>
    </FilterField>

    <div class="is-wide">
        <button v-if="!isGuess" type="button" class="plain-link" :aria-expanded="showServer" @click="opened = !opened">
            <i :class="['ti', showServer ? 'ti-chevron-down' : 'ti-chevron-right']" aria-hidden="true"></i>
            Server settings <span class="text-muted">· {{ form.smtp_host }}:{{ form.smtp_port }}</span>
        </button>
        <p v-else class="form-note">Check these with your email provider or web host: they’re where your mailbox sends from.</p>
    </div>

    <template v-if="showServer">
        <FilterField label="Mail server (SMTP)" :for="`${idPrefix}Host`" :error="form.errors.smtp_host" class="is-wide">
            <input :id="`${idPrefix}Host`" v-model="form.smtp_host" class="form-control connect-id" :class="{ 'is-invalid': form.errors.smtp_host }" placeholder="smtp.example.com" autocomplete="off" spellcheck="false" />
        </FilterField>
        <FilterField label="Port" :for="`${idPrefix}Port`" :error="form.errors.smtp_port">
            <input :id="`${idPrefix}Port`" v-model.number="form.smtp_port" class="form-control" :class="{ 'is-invalid': form.errors.smtp_port }" inputmode="numeric" />
        </FilterField>
        <FilterField label="Encryption" :for="`${idPrefix}Security`" :error="form.errors.smtp_security">
            <select :id="`${idPrefix}Security`" v-model="form.smtp_security" class="form-select" :class="{ 'is-invalid': form.errors.smtp_security }">
                <option v-for="option in securities" :key="option.value" :value="option.value">{{ option.label }}</option>
            </select>
        </FilterField>
        <FilterField label="Username" :for="`${idPrefix}Username`" :error="form.errors.username" class="is-wide">
            <input :id="`${idPrefix}Username`" v-model="form.username" class="form-control" :class="{ 'is-invalid': form.errors.username }" autocomplete="off" spellcheck="false" />
        </FilterField>
    </template>
</template>
