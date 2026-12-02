<script setup>
import { useWords } from '@/composables/useWords';
import { focus_first_error } from '@/autofocus';
import ActionButton from '@/components/ActionButton.vue';
import Card from '@/components/Card.vue';
import FilterField from '@/components/index/FilterField.vue';
import SettingsLayout from '@/components/settings/SettingsLayout.vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, watch } from 'vue';

const { w } = useWords();

const props = defineProps({
    imports: Array,
    sources: Array,
    current: Object,
    fields: Array,
    calendar: Object,
});

const STATUS = { mapping: 'Not imported yet', importing: 'Importing…', done: 'Imported', failed: 'Stopped partway', uploaded: 'Uploaded', validating: 'Checking' };
const count = (counts, key) => counts?.[key] ?? 0;

// ── Upload ────────────────────────────────────────────────────────────────
const upload = useForm({ source_system: props.sources?.[0] ?? '', file: null });
const sendFile = () => upload.post('/settings/import', { forceFormData: true, onError: () => focus_first_error() });

// ── The sessions ahead, from the old calendar ──
const sessions = useForm({
    link: '',
    file: null,
    provider: props.calendar?.providers[0]?.value ?? '',
    location: props.calendar?.locations[0]?.value ?? '',
    type: props.calendar?.types[0]?.value ?? '',
    visit_mode: '',   // only for types that can be either: the others are held their own way
    remind: false,
    source_system: props.sources?.[0] ?? 'SessionsHealth',   // whose Internal IDs the entries carry: the client list imported from it
});
/** The types the chosen provider offers; their regular session picked to start with. */
const providerTypes = computed(() => props.calendar?.types.filter((t) => t.providers.includes(sessions.provider)) ?? []);
const someEither = computed(() => providerTypes.value.some((t) => t.either));
watch(
    () => sessions.provider,
    () => providerTypes.value.some((t) => t.value === sessions.type) || (sessions.type = providerTypes.value[0]?.value ?? ''),
    { immediate: true },
);
const readCalendar = () => sessions.post('/settings/import/calendar', { forceFormData: true, onError: () => focus_first_error() });

// ── Match columns, check, import ──────────────────────────────────────────
/** The matching starts from the guesses (or what this system's last list used); a new list on the same page starts afresh. */
const guesses = () => Object.fromEntries((props.current?.columns ?? []).map((c) => [c.header, c.field ?? '']));
const mapping = useForm({ mapping: guesses() });
watch(
    () => props.current?.id,
    () => (mapping.defaults({ mapping: guesses() }).reset(), mapping.clearErrors()),
);
const check = () => mapping.post(`/settings/import/${props.current.id}/check`, { preserveScroll: true });
const run = () => router.post(`/settings/import/${props.current.id}/run`, {}, { preserveScroll: true });
const remove = () => confirm('Remove this list? Charts it created stay.') && router.delete(`/settings/import/${props.current.id}`);
const ready = computed(() => count(props.current?.counts, 'pending'));
const leftOut = computed(() => count(props.current?.counts, 'failed') + count(props.current?.counts, 'skipped'));

// while it imports in the background, the page looks again every few seconds
let timer = null;
watch(
    () => props.current?.status,
    (status) => {
        clearInterval(timer);
        if (status === 'importing' || status === 'validating') timer = setInterval(() => router.reload({ only: ['current'] }), 3000);
    },
    { immediate: true },
);
onBeforeUnmount(() => clearInterval(timer));
</script>

<template>
    <SettingsLayout :title="w('Import :people')" bare>
        <template v-if="!current">
            <Card :title="w('Import a :person list')">
                <form id="uploadForm" class="form-grid" novalidate @submit.prevent="sendFile">
                    <p class="form-note is-wide">
                        <i class="ti ti-info-circle" aria-hidden="true"></i> {{ w('A CSV file with one :person per line and the column names on the first line (export it from your old system, Excel or Google Sheets). Nothing is created until you check the list and choose Import. Texts are allowed only for :people the list says agreed to them.') }}
                    </p>
                    <FilterField label="Where the list comes from" for="importSource" :error="upload.errors.source_system">
                        <input
                            id="importSource"
                            v-model="upload.source_system"
                            v-autofocus
                            class="form-control"
                            :class="{ 'is-invalid': upload.errors.source_system }"
                            list="importSources"
                            maxlength="100"
                            placeholder="e.g. SessionsHealth"
                        />
                        <datalist id="importSources">
                            <option v-for="source in sources" :key="source" :value="source" />
                        </datalist>
                    </FilterField>
                    <FilterField label="CSV file" for="importFile" :error="upload.errors.file">
                        <input id="importFile" type="file" accept=".csv,text/csv" class="form-control" :class="{ 'is-invalid': upload.errors.file }" @input="upload.file = $event.target.files[0]" />
                    </FilterField>
                </form>
                <template #footer>
                    <ActionButton action="upload" type="submit" form="uploadForm" :disabled="upload.processing || !upload.file">Upload and match columns</ActionButton>
                </template>
            </Card>

            <Card :title="w('Bring the :visits ahead from the old calendar')" class="mt-3">
                <form id="calendarForm" class="form-grid" novalidate @submit.prevent="readCalendar">
                    <p class="form-note is-wide">
                        <i class="ti ti-calendar-event" aria-hidden="true"></i>
                        {{ w('In SessionsHealth: Calendar → the gear → Sync Calendar → "One-Way Sync using a URL", and copy the link (to find each :person by their ID, set client names to show their Internal ID). Import the :people first. You see every :visit before anything is booked.') }}
                    </p>
                    <FilterField label="Calendar link" for="calendarLink" :error="sessions.errors.link" class="is-wide">
                        <input id="calendarLink" v-model="sessions.link" class="form-control" :class="{ 'is-invalid': sessions.errors.link }" placeholder="https://… or webcal://…" autocomplete="off" />
                    </FilterField>
                    <FilterField label="Or its .ics file" for="calendarFile" :error="sessions.errors.file">
                        <input id="calendarFile" type="file" accept=".ics,text/calendar" class="form-control" :class="{ 'is-invalid': sessions.errors.file }" @input="sessions.file = $event.target.files[0]" />
                    </FilterField>
                    <FilterField :label="w('Its :people were imported from')" for="calendarSource" :error="sessions.errors.source_system">
                        <input id="calendarSource" v-model="sessions.source_system" class="form-control" list="importSources" maxlength="100" />
                    </FilterField>
                    <FilterField label="Whose calendar" for="calendarProvider" :error="sessions.errors.provider">
                        <select id="calendarProvider" v-model="sessions.provider" class="form-select">
                            <option v-for="p in calendar.providers" :key="p.value" :value="p.value">{{ p.label }}</option>
                        </select>
                    </FilterField>
                    <FilterField :label="w(':Visit type, unless the entry names one')" for="calendarType" :error="sessions.errors.type">
                        <select id="calendarType" v-model="sessions.type" class="form-select">
                            <option v-for="t in providerTypes" :key="t.value" :value="t.value">{{ t.label }}</option>
                        </select>
                    </FilterField>
                    <FilterField v-if="calendar.locations.length > 1" label="Where" for="calendarLocation" :error="sessions.errors.location">
                        <select id="calendarLocation" v-model="sessions.location" class="form-select">
                            <option v-for="l in calendar.locations" :key="l.value" :value="l.value">{{ l.label }}</option>
                        </select>
                    </FilterField>
                    <FilterField v-if="someEither" :label="w('How, for :visit types that can be either')" for="calendarMode" :error="sessions.errors.visit_mode">
                        <select id="calendarMode" v-model="sessions.visit_mode" class="form-select">
                            <option value="">Choose…</option>
                            <option v-for="m in calendar.modes" :key="m.value" :value="m.value">{{ m.label }}</option>
                        </select>
                    </FilterField>
                    <label class="form-check is-wide">
                        <input v-model="sessions.remind" class="form-check-input" type="checkbox" />
                        <span class="form-check-label">{{ w('Vistora texts their reminders (turn off the old system\'s reminders first, or :people get two)') }}</span>
                    </label>
                </form>
                <template #footer>
                    <ActionButton action="upload" type="submit" form="calendarForm" :disabled="sessions.processing || (!sessions.link && !sessions.file)">{{ w('Read the :visits') }}</ActionButton>
                </template>
            </Card>

            <Card v-if="imports.length" title="Earlier imports" class="mt-3">
                <ul class="import-history">
                    <li v-for="item in imports" :key="item.id">
                        <Link :href="item.url" class="plain-link">{{ item.file }}</Link>
                        <small>{{ item.what }} · {{ item.source }} · {{ item.when }} · {{ STATUS[item.status] }} · {{ count(item.counts, 'imported') }} imported</small>
                    </li>
                </ul>
            </Card>
        </template>

        <template v-else>
            <Card :title="current.file">
                <template #actions>
                    <ActionButton v-if="current.status !== 'importing'" action="delete" size="sm" @click="remove">Remove list</ActionButton>
                </template>
                <p class="form-note">
                    <i class="ti ti-file-spreadsheet" aria-hidden="true"></i> From {{ current.source }} · {{ STATUS[current.status] }}
                    <template v-if="current.status === 'done'"> · {{ count(current.counts, 'imported') }} {{ w(':people imported') }}</template>
                </p>

                <template v-if="current.status === 'mapping' || current.status === 'validating'">
                    <h3 class="import-step">1. What each column holds</h3>
                    <table class="import-columns">
                        <thead>
                            <tr>
                                <th>Column in the file</th>
                                <th>Examples</th>
                                <th>Fill on the chart</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="column in current.columns" :key="column.header">
                                <td>{{ column.header }}</td>
                                <td class="text-muted">{{ column.samples.join(' · ') || '(empty)' }}</td>
                                <td>
                                    <select v-model="mapping.mapping[column.header]" class="form-select form-select-sm" :disabled="!!current.checking" :aria-label="`Field for ${column.header}`">
                                        <option value="">Don't import</option>
                                        <option v-for="field in fields" :key="field.value" :value="field.value">{{ field.label }}</option>
                                    </select>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p v-if="mapping.errors.mapping" class="invalid-feedback d-block">{{ mapping.errors.mapping }}</p>
                    <p v-if="current.checking" class="import-progress">
                        <i class="ti ti-loader" aria-hidden="true"></i> Checking the list… {{ current.checking.done.toLocaleString() }} of {{ current.checking.of.toLocaleString() }} rows. You can leave this page.
                    </p>
                    <template v-else>
                        <p v-if="current.check_stopped" class="form-note is-warning"><i class="ti ti-alert-triangle" aria-hidden="true"></i> The check stopped before the end: check the list again.</p>
                        <div class="import-actions">
                            <ActionButton action="check" :disabled="mapping.processing" @click="check">Check the list</ActionButton>
                        </div>
                    </template>

                    <template v-if="current.checked">
                        <h3 class="import-step">2. Import</h3>
                        <p>
                            <b>{{ ready }}</b> {{ w(':people ready to import') }}<template v-if="leftOut">, <b>{{ leftOut }}</b> left out (below)</template>.
                        </p>
                        <ActionButton action="import" :disabled="!ready" @click="run">Import {{ ready }} {{ w(ready === 1 ? ':person' : ':people') }}</ActionButton>
                    </template>
                </template>

                <template v-else-if="current.status === 'failed'">
                    <p class="form-note is-warning"><i class="ti ti-alert-triangle" aria-hidden="true"></i> It stopped partway. What came in stays; run it again for the rest.</p>
                    <ActionButton v-if="ready" action="import" @click="run">Import the other {{ ready }} {{ w(ready === 1 ? ':person' : ':people') }}</ActionButton>
                </template>
                <p v-else-if="current.status === 'importing'" class="import-progress">
                    <i class="ti ti-loader" aria-hidden="true"></i> Importing… {{ current.importing.done.toLocaleString() }} of {{ current.importing.of.toLocaleString() }}. You can leave this page.
                </p>
            </Card>

            <Card v-if="current.problems.length && current.checked" :title="`Left out (${leftOut})`" class="mt-3">
                <ul class="import-problems">
                    <li v-for="problem in current.problems" :key="problem.line">
                        <b>Line {{ problem.line }}</b> {{ problem.why }}
                    </li>
                </ul>
                <p v-if="leftOut > current.problems.length" class="form-note mt-2">The first {{ current.problems.length }} of {{ leftOut }}. Fix them in the file and import it again.</p>
            </Card>

            <p class="mt-3"><Link href="/settings/import" class="plain-link">← All lists</Link></p>
        </template>
    </SettingsLayout>
</template>
