<script setup>
import { focus_first_error } from '@/autofocus';
import ActionButton from '@/components/ActionButton.vue';
import AppPage from '@/components/AppPage.vue';
import Card from '@/components/Card.vue';
import Modal from '@/components/Modal.vue';
import FilterField from '@/components/index/FilterField.vue';
import { get_data } from '@/helpers';
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    tasks: Array,
    requests: Array,
    doneToday: Number,
});

const subtitle = computed(() => `${props.tasks.length + props.requests.length} waiting · ${props.doneToday} done today`);

// ── Mark a task done, with what was done ─────────────────────────────────
const closing = ref(null);
const isClosing = computed({ get: () => closing.value !== null, set: (open) => open || (closing.value = null) });
const doneForm = useForm({ resolution: '' });

function close(task) {
    doneForm.reset();
    doneForm.clearErrors();
    closing.value = task;
}
const markDone = () => doneForm.patch(`/inbox/tasks/${closing.value.ulid}`, { preserveScroll: true, onSuccess: () => (closing.value = null), onError: () => focus_first_error() });

// ── What was said to Pulse ───────────────────────────────────────────────
const transcript = ref(null);
const isReading = computed({ get: () => transcript.value !== null, set: (open) => open || (transcript.value = null) });
async function read(task) {
    transcript.value = { title: task.title, ...(await get_data(`/inbox/conversations/${task.handoff.conversation}`)) };
}

// ── Requested visits ─────────────────────────────────────────────────────
const answer = (visit, verb) => router.post(`/inbox/requests/${visit.ulid}/${verb}`, {}, { preserveScroll: true });
</script>

<template>
    <AppPage title="Inbox" :subtitle="subtitle" trail>
        <div class="inbox">
            <Card title="Needs a person">
                <p v-if="!tasks.length" class="inbox-empty"><i class="ti ti-mood-smile" aria-hidden="true"></i> Nothing waiting. Calls Pulse can't finish land here.</p>
                <article v-for="task in tasks" :key="task.ulid" class="inbox-item" :class="`is-${task.priority}`">
                    <span class="inbox-flag" aria-hidden="true"></span>
                    <div class="inbox-body">
                        <p class="inbox-meta">
                            <span class="status" :class="task.priority === 'stat' ? 'tone-danger' : task.priority === 'high' ? 'tone-warning' : 'tone-secondary'">{{
                                task.priority_label
                            }}</span>
                            <span>{{ task.handoff ? task.handoff.reason : task.type }}</span>
                            <span v-if="task.handoff?.rule">· {{ task.handoff.rule }}</span>
                            <span v-if="task.due" :class="{ 'text-danger': task.is_overdue }">· {{ task.due }}</span>
                        </p>
                        <h3>{{ task.title }}</h3>
                        <p class="inbox-from">
                            <span v-if="task.patient">{{ task.patient }} · </span>{{ task.from }}
                        </p>
                    </div>
                    <div class="inbox-actions">
                        <ActionButton v-if="task.handoff" action="open" size="sm" @click="read(task)">Conversation</ActionButton>
                        <ActionButton action="complete" size="sm" @click="close(task)">Done</ActionButton>
                    </div>
                </article>
            </Card>

            <Card title="Waiting for your approval">
                <p v-if="!requests.length" class="inbox-empty">No visit requests waiting.</p>
                <article v-for="visit in requests" :key="visit.ulid" class="inbox-item is-normal">
                    <span class="inbox-flag" aria-hidden="true"></span>
                    <div class="inbox-body">
                        <p class="inbox-meta">
                            <span>Requested by {{ visit.booked_by }}</span>
                            <span v-if="visit.answer_by">· answer {{ visit.answer_by }}</span>
                        </p>
                        <h3>{{ visit.patient }} · {{ visit.when }}</h3>
                        <p class="inbox-from">{{ visit.visit }}</p>
                        <p v-if="visit.note" class="inbox-note">"{{ visit.note }}"</p>
                    </div>
                    <div class="inbox-actions">
                        <ActionButton action="cancel-visit" size="sm" @click="answer(visit, 'decline')">Decline</ActionButton>
                        <ActionButton action="confirm" size="sm" @click="answer(visit, 'approve')">Approve</ActionButton>
                    </div>
                </article>
            </Card>
        </div>

        <Modal v-model="isClosing" title="Mark as done" size="md">
            <form id="doneForm" novalidate @submit.prevent="markDone">
                <p class="form-note mb-3">{{ closing?.title }}</p>
                <FilterField label="What was done" for="doneResolution" :error="doneForm.errors.resolution">
                    <input
                        id="doneResolution"
                        v-model="doneForm.resolution"
                        v-autofocus
                        class="form-control"
                        :class="{ 'is-invalid': doneForm.errors.resolution }"
                        maxlength="255"
                        placeholder="Called back, booked Thursday at 10"
                    />
                </FilterField>
            </form>
            <template #footer>
                <ActionButton action="cancel" @click="isClosing = false" />
                <ActionButton action="complete" type="submit" form="doneForm" :disabled="doneForm.processing">Mark done</ActionButton>
            </template>
        </Modal>

        <Modal v-model="isReading" :title="transcript?.title ?? ''" size="lg">
            <template v-if="transcript">
                <p class="form-note mb-3">{{ transcript.channel === 'voice' ? 'Call' : 'Text' }} with Pulse · {{ transcript.started }}</p>
                <p v-if="transcript.summary" class="inbox-summary">{{ transcript.summary }}</p>
                <div class="transcript">
                    <p v-for="(message, index) in transcript.messages" :key="index" class="transcript-line" :class="`is-${message.speaker}`">
                        <b>{{ message.speaker === 'agent' ? 'Pulse' : 'Caller' }}</b>
                        {{ message.content }}
                    </p>
                    <p v-if="!transcript.messages.length" class="text-muted">Nothing was recorded for this conversation.</p>
                </div>
            </template>
            <template #footer>
                <ActionButton action="close" @click="isReading = false" />
            </template>
        </Modal>
    </AppPage>
</template>
