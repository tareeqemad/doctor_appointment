<script setup>
import { useWords } from '@/composables/useWords';
import ActionButton from '@/components/ActionButton.vue';
import AppPage from '@/components/AppPage.vue';
import Card from '@/components/Card.vue';

const { w, peoplePath } = useWords();

defineProps({
    patient: Object,
    form: Object,
});

const print = () => window.print();
</script>

<template>
    <AppPage :title="form.name" :subtitle="`Sent ${form.completed}`" :breadcrumbs="[{ label: w(':People') }, { label: w('All :people'), url: peoplePath() }, { label: patient.name, url: peoplePath(`/${patient.ulid}`) }]">
        <div class="row g-3">
            <div class="col-xl-8">
                <Card title="Answers">
                    <template #actions>
                        <ActionButton action="download" size="sm" class="form-print-hide" @click="print">Print or save as PDF</ActionButton>
                    </template>
                    <dl class="form-answers">
                        <template v-for="(field, index) in form.fields" :key="index">
                            <dd v-if="field.type === 'text'" class="form-answers-text">{{ field.label }}</dd>
                            <div v-else>
                                <dt>{{ field.label }}</dt>
                                <dd :class="{ 'is-unanswered': field.answer === null }">{{ field.answer ?? 'Not answered' }}</dd>
                            </div>
                        </template>
                    </dl>
                </Card>
            </div>
            <div class="col-xl-4">
                <Card :title="form.signed ? 'Signature' : 'Record'">
                    <template v-if="form.signed">
                        <svg class="form-signature" viewBox="0 0 600 200" role="img" :aria-label="`Signature of ${form.signed.name}`"><path :d="form.signed.signature" /></svg>
                        <p class="mb-3"><b>{{ form.signed.name }}</b><template v-if="form.signed.as"> · signed by {{ form.signed.as.toLowerCase() }}</template></p>
                    </template>
                    <dl class="form-answers">
                        <div>
                            <dt>From</dt>
                            <dd>{{ form.from }}</dd>
                        </div>
                        <div>
                            <dt>Device</dt>
                            <dd>{{ form.device }}</dd>
                        </div>
                        <div>
                            <dt>Unchanged since sent</dt>
                            <dd>
                                <span class="status" :class="form.is_intact ? 'tone-success' : 'tone-danger'">{{ form.is_intact ? 'Yes, its seal matches' : 'No: its seal doesn’t match' }}</span>
                            </dd>
                        </div>
                        <div v-if="form.version > 1">
                            <dt>Questions as of</dt>
                            <dd>Version {{ form.version }}</dd>
                        </div>
                    </dl>
                </Card>
            </div>
        </div>
    </AppPage>
</template>
