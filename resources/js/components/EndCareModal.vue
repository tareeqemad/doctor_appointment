<!--
    "End care" for one client, with why (the clinic's reasons). Used on the chart and in Patients → Journey.

    <EndCareModal v-model="isOpen" :client="{ ulid, name }" :reasons="endedCareReasons" />
    From an inbox item, :task="its ulid": that item closes with the reason too.

    Their chart stays (inactive); visits still ahead must be cancelled first (the server says so).
-->
<script setup>
import { useWords } from '@/composables/useWords';
import { focus_first_error } from '@/autofocus';
import ActionButton from '@/components/ActionButton.vue';
import Modal from '@/components/Modal.vue';
import FilterField from '@/components/index/FilterField.vue';
import { useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';

const { w, peoplePath } = useWords();

const open = defineModel({ type: Boolean, default: false });
const emit = defineEmits(['ended']);

const props = defineProps({
    client: Object,
    reasons: { type: Array, required: true },
    task: String,
});

const form = useForm({ reason: '', task: null, cancel_visits: false });
/** Visits still ahead: the server says how many; then they can be cancelled with it, in one step. */
const hasVisitsAhead = ref(false);
watch(
    () => form.errors.cancel_visits,
    (error) => error && (hasVisitsAhead.value = true),
);
watch(open, (isOpen) => isOpen && (form.reset(), form.clearErrors(), (hasVisitsAhead.value = false), (form.task = props.task ?? null)));

const endCare = () =>
    form.delete(peoplePath(`/${props.client.ulid}/care`), {
        preserveScroll: true,
        onSuccess: () => ((open.value = false), emit('ended')),
        onError: () => focus_first_error(),
    });
</script>

<template>
    <Modal v-model="open" :title="`End ${client?.name ?? ''}'s care`" size="sm">
        <form id="endCareForm" class="form-grid" novalidate @submit.prevent="endCare">
            <FilterField label="Why did care end?" for="endCareReason" :error="form.errors.reason" class="is-wide">
                <select id="endCareReason" v-model="form.reason" v-autofocus class="form-select" :class="{ 'is-invalid': form.errors.reason }">
                    <option value="" disabled>Choose a reason</option>
                    <option v-for="reason in reasons" :key="reason.value" :value="reason.value">{{ reason.label }}</option>
                </select>
            </FilterField>
            <div v-if="hasVisitsAhead" class="is-wide">
                <label class="form-check mb-0">
                    <input v-model="form.cancel_visits" class="form-check-input" type="checkbox" :class="{ 'is-invalid': form.errors.cancel_visits && !form.cancel_visits }" />
                    <span class="form-check-label">{{ form.errors.cancel_visits ?? w('They have :visits ahead.') }} Cancel them too.</span>
                </label>
            </div>
            <p class="form-note is-wide">
                <i class="ti ti-info-circle" aria-hidden="true"></i> Their chart stays; they stop counting as due a follow-up. You can resume their care anytime.
            </p>
        </form>
        <template #footer>
            <ActionButton action="cancel" @click="open = false" />
            <ActionButton action="save" type="submit" form="endCareForm" :disabled="form.processing || !form.reason || (hasVisitsAhead && !form.cancel_visits)">End care</ActionButton>
        </template>
    </Modal>
</template>
