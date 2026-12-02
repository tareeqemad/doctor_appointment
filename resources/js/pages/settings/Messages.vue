<script setup>
import ActionButton from '@/components/ActionButton.vue';
import Modal from '@/components/Modal.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import WordingEditor from '@/components/messages/WordingEditor.vue';
import SettingsLayout from '@/components/settings/SettingsLayout.vue';
import SettingsSection from '@/components/settings/SettingsSection.vue';
import { useWordingEditor } from '@/composables/useWordingEditor';
import { useWords } from '@/composables/useWords';
import { router } from '@inertiajs/vue3';
import { computed } from 'vue';

const { w } = useWords();

const props = defineProps({
    groups: Array,
    messages: Array,
    tokens: Array,
    privacy: String,
});

/** What each group of messages is for, beside it. */
const about = {
    booking: w('Booked, a first :visit, a request, a move. These also say how to stop texts.'),
    before: w('The reminder, and the way into a video :visit.'),
    changes: w('These must reach them: if no text or email can, someone on your team is asked to call.'),
};

const { editing, isOpen, message, form, inGroup, open, save, close } = useWordingEditor(props, '/settings/messages');
const isOwn = computed(() => message.value?.status.value !== 'suggested');
const isSuggestion = computed(() => form.subject === message.value?.suggested.subject && form.body === message.value?.suggested.body);

/** Into the editor, to read or change before saving: saved as is, the clinic follows the suggestion again. */
function startFromSuggestion() {
    form.subject = message.value.suggested.subject;
    form.body = message.value.suggested.body;
}

function keepMine() {
    router.post(`/settings/messages/${editing.value}/keep`, {}, { preserveScroll: true, onSuccess: close });
}
</script>

<template>
    <SettingsLayout title="Message wording" :description="w('What each message to :people says. The suggested words read right at every privacy level; change any of them to sound like you.')">
        <SettingsSection v-for="group in groups" :key="group.key" :title="group.title" :description="about[group.key]">
            <ul class="wording-list">
                <li v-for="row in inGroup(group.key)" :key="row.kind">
                    <button type="button" class="wording-row" @click="open(row)">
                        <span class="wording-row-head">
                            <b>{{ row.label }}</b>
                            <StatusBadge :status="row.status" />
                            <i class="ti ti-chevron-right" aria-hidden="true"></i>
                        </span>
                        <small>{{ row.sent_when }}</small>
                        <span class="settings-bubble">{{ row.example }}</span>
                    </button>
                </li>
            </ul>
        </SettingsSection>

        <Modal v-model="isOpen" :title="message?.label ?? ''" size="xl">
            <template v-if="message">
                <p v-if="form.errors.seen" class="wording-alert tone-warning" role="alert"><i class="ti ti-alert-triangle" aria-hidden="true"></i> {{ form.errors.seen }}</p>

                <div v-if="message.status.value === 'suggestion_changed'" class="wording-alert wording-news tone-warning">
                    <p><b>The suggested words changed {{ message.suggested.at }}.</b> Yours stay until you choose.</p>
                    <p class="wording-news-words">{{ message.suggested.body }}</p>
                    <div class="wording-news-actions">
                        <ActionButton action="edit" size="sm" @click="startFromSuggestion">Start from the new words</ActionButton>
                        <ActionButton action="keep" size="sm" @click="keepMine" />
                    </div>
                </div>

                <form id="wordingForm" novalidate @submit.prevent="save">
                    <WordingEditor :form="form" :kind="message.kind" :sent-when="message.sent_when" :tokens="tokens" :privacy="privacy" preview-url="/settings/messages/preview" />
                </form>
            </template>

            <template #footer>
                <span v-if="message?.changed_by" class="wording-changed">Your words: {{ message.changed_by }}, {{ message.changed_at }}</span>
                <ActionButton v-if="isOwn && !isSuggestion" action="reset" subtle @click="startFromSuggestion" />
                <ActionButton action="cancel" @click="close" />
                <ActionButton action="save" type="submit" form="wordingForm" :disabled="!form.isDirty || form.processing" />
            </template>
        </Modal>
    </SettingsLayout>
</template>
