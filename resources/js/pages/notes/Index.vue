<script setup>
import { useWords } from '@/composables/useWords';
import ActionButton from '@/components/ActionButton.vue';
import AppPage from '@/components/AppPage.vue';
import Card from '@/components/Card.vue';
import PatientCell from '@/components/PatientCell.vue';
import IndexTable from '@/components/index/IndexTable.vue';
import { router } from '@inertiajs/vue3';
import { computed } from 'vue';

const { w, oneProvider } = useWords();

const props = defineProps({
    provider: String,
    providers: Array,
    total: Number,
    visits: Object,
});

const pickProvider = (provider) => router.get('/notes', { provider });
/** A provider column says something only with everyone's notes listed (one provider picked above, or a practice of one, says it already). */
const showProvider = computed(() => props.provider === 'all' && !oneProvider());
const write = (row) => router.get(`/visits/${row.ulid}/note`);
</script>

<template>
    <AppPage title="Notes">
        <Card class="index-card" :title="total ? `${total} ${total === 1 ? 'note' : 'notes'} to write` : 'Notes to write'" flush>
            <template v-if="providers.length > 1" #actions>
                <select class="form-select notes-provider" aria-label="Whose notes" :value="provider" @change="pickProvider($event.target.value)">
                    <option value="all">Everyone's notes</option>
                    <option v-for="p in providers" :key="p.value" :value="p.value">{{ p.label }}</option>
                </select>
            </template>
            <!-- :key restarts the infinite scroll for each provider -->
            <IndexTable
                :key="provider"
                data="visits"
                :rows="visits.data"
                :total="total"
                noun="note"
                :columns="[w(':Person'), 'When', 'Type', ...(showProvider ? ['Provider'] : []), 'Note due', '']"
                empty-icon="ti ti-notes"
                :empty-message="w('All caught up: every :visit has a signed note.')"
                clickable
                @row-click="write"
            >
                <template #row="{ row }">
                    <td>
                        <PatientCell :name="row.client" :mrn="row.mrn" :initials="row.initials" />
                        <small v-if="row.together" class="notes-together"><i class="ti ti-users" aria-hidden="true"></i> {{ row.together }} {{ w(':visit') }}</small>
                    </td>
                    <td class="text-nowrap">{{ row.when }}</td>
                    <td>{{ row.what }}</td>
                    <td v-if="showProvider">{{ row.with }}</td>
                    <td class="text-nowrap" :class="{ 'notes-late': row.overdue }">
                        <i v-if="row.overdue" class="ti ti-alert-triangle" aria-hidden="true"></i> {{ row.due }}
                        <small v-if="row.draft" class="notes-draft">{{ row.draft }}</small>
                    </td>
                    <td class="text-end" @click.stop>
                        <ActionButton action="write" size="sm" @click="write(row)">{{ row.draft ? 'Finish' : 'Write' }}</ActionButton>
                    </td>
                </template>
            </IndexTable>
        </Card>
    </AppPage>
</template>
