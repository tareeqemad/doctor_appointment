<!-- A client's forms: what waits for them, what they filled in and signed (read by whoever reads notes), and sending more. -->
<script setup>
import { useWords } from '@/composables/useWords';
import ActionButton from '@/components/ActionButton.vue';
import Card from '@/components/Card.vue';
import Modal from '@/components/Modal.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const { peoplePath } = useWords();

const props = defineProps({
    patient: { type: Object, required: true },
    forms: { type: Array, required: true },
    templates: { type: Array, required: true },
    canEdit: Boolean,
    canRead: Boolean,
});

const url = (path) => peoplePath(`/${props.patient.ulid}/forms${path}`);
const waiting = computed(() => props.forms.filter((f) => f.is_open));

const sending = ref(false);
const sendForm = useForm({ forms: [] });
function openSend() {
    sendForm.reset();
    sendForm.clearErrors();
    sending.value = true;
}
const send = () => sendForm.post(url(''), { preserveScroll: true, onSuccess: () => (sending.value = false) });
const resend = () => router.post(url('/resend'), {}, { preserveScroll: true });
const withdraw = (f) => confirm(`Take back ${f.name}? It leaves their link.`) && router.delete(url(`/${f.ulid}`), { preserveScroll: true });
</script>

<template>
    <Card title="Forms">
        <template v-if="canEdit && templates.length" #actions>
            <ActionButton action="send" size="sm" subtle @click="openSend">Send forms</ActionButton>
        </template>
        <ul v-if="forms.length" class="chart-list">
            <li v-for="f in forms" :key="f.ulid">
                <span>
                    <Link v-if="!f.is_open && canRead" :href="url(`/${f.ulid}`)" class="plain-link">{{ f.name }}</Link>
                    <template v-else>{{ f.name }}</template>
                    <small class="d-block">{{ f.is_open ? 'Sent' : 'Done' }} {{ f.when }}</small>
                </span>
                <span class="chart-session-marks">
                    <StatusBadge :status="f.status" />
                    <ActionButton v-if="f.is_open && canEdit" action="delete" size="sm" icon-only subtle :label="`Take back ${f.name}`" @click="withdraw(f)" />
                </span>
            </li>
        </ul>
        <p v-else class="chart-empty">{{ templates.length || !canEdit ? 'None sent yet.' : 'Add your forms in Settings → Intake forms.' }}</p>
        <template v-if="waiting.length && canEdit" #footer>
            <button type="button" class="chart-edit" @click="resend">Send the link again</button>
        </template>
    </Card>

    <Modal v-model="sending" :title="`Send forms to ${patient.name}`">
        <form id="sendFormsForm" novalidate @submit.prevent="send">
            <div class="form-checks">
                <label v-for="t in templates" :key="t.value" class="form-check">
                    <input v-model="sendForm.forms" class="form-check-input" type="checkbox" :value="t.value" />
                    <span class="form-check-label">{{ t.label }}<small v-if="waiting.some((f) => f.name === t.label)" class="text-muted"> · already waiting</small></span>
                </label>
            </div>
            <div v-if="sendForm.errors.forms" class="invalid-feedback d-block">{{ sendForm.errors.forms }}</div>
            <p class="form-note mt-3">One message goes to them with a private link. It opens after they enter their date of birth.</p>
        </form>
        <template #footer>
            <ActionButton action="cancel" @click="sending = false" />
            <ActionButton action="send" type="submit" form="sendFormsForm" :disabled="sendForm.processing || !sendForm.forms.length">Send</ActionButton>
        </template>
    </Modal>
</template>
