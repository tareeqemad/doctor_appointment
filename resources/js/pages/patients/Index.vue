<script setup>
import { useWords } from '@/composables/useWords';
import AppPage from '@/components/AppPage.vue';
import Card from '@/components/Card.vue';
import DateInput from '@/components/DateInput.vue';
import PatientCell from '@/components/PatientCell.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import FilterField from '@/components/index/FilterField.vue';
import IndexFigures from '@/components/index/IndexFigures.vue';
import IndexFilters from '@/components/index/IndexFilters.vue';
import IndexTable from '@/components/index/IndexTable.vue';
import { useIndexFilters } from '@/composables/useIndexFilters';
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const { w, showMrn } = useWords();

const props = defineProps({
    patients: Object,
    total: Number,
    filters: [Object, Array],
    statuses: Array,
    figures: Array,
    possibleDuplicates: Number,
});

const filters = useIndexFilters('/patients/filter', props.filters, ['search', 'date_of_birth', 'status']);
const hasFilters = computed(() => Object.keys(props.filters).length > 0);
</script>

<template>
    <AppPage :title="w(':People')" trail>
        <Card class="index-card" :title="w(':People')" flush>
            <template v-if="possibleDuplicates" #actions>
                <Link href="/patients/duplicates" class="plain-link"
                    ><i class="ti ti-copy" aria-hidden="true"></i> {{ possibleDuplicates > 50 ? '50+' : possibleDuplicates }} possible duplicate
                    {{ possibleDuplicates === 1 ? 'chart' : 'charts' }}</Link
                >
            </template>
            <IndexFilters :filters="filters">
                <FilterField label="Search" for="filterSearch" :error="filters.form.errors.search">
                    <input
                        id="filterSearch"
                        v-autofocus
                        v-model="filters.form.search"
                        type="search"
                        class="form-control"
                        :class="{ 'is-invalid': filters.form.errors.search }"
                        :placeholder="showMrn() ? 'Name, MRN or phone' : 'Name or phone'"
                        autocomplete="off"
                    />
                </FilterField>

                <FilterField label="Date of birth" for="filterDob" :error="filters.form.errors.date_of_birth">
                    <DateInput id="filterDob" v-model="filters.form.date_of_birth" max-date="today" />
                </FilterField>

                <FilterField label="Status" for="filterStatus" :error="filters.form.errors.status">
                    <select
                        id="filterStatus"
                        v-model="filters.form.status"
                        class="form-select"
                        :class="{ 'is-invalid': filters.form.errors.status }"
                    >
                        <option value="">All statuses</option>
                        <option v-for="status in statuses" :key="status.value" :value="status.value">{{ status.label }}</option>
                    </select>
                </FilterField>
            </IndexFilters>

            <IndexFigures :items="figures" />

            <!-- :key restarts the infinite scroll from page 1 whenever the filters change -->
            <IndexTable
                :key="JSON.stringify($props.filters)"
                data="patients"
                :rows="patients.data"
                :total="total"
                :noun="w(':person')"
                :columns="[w(':Person'), 'Date of birth', 'Phone', w('Last :visit'), w('Next :visit'), 'Status']"
                :filtered="hasFilters"
                empty-icon="ti ti-users"
                :empty-message="w('No :people yet. Registered :people will appear here.')"
                @clear="filters.clear"
            >
                <template #row="{ row }">
                    <td>
                        <PatientCell :name="row.full_name" :mrn="row.mrn" :initials="row.initials" :href="`/patients/${row.ulid}`" />
                        <small v-if="row.together" class="list-together" title="Also seen with a partner or family"><i class="ti ti-users" aria-hidden="true"></i> together</small>
                    </td>
                    <td>
                        {{ row.date_of_birth }} <span class="text-muted">({{ row.age }}y)</span>
                    </td>
                    <td>{{ row.phone ?? '—' }}</td>
                    <td>
                        <template v-if="row.last_session">{{ row.last_session.date }}<small class="cell-sub">{{ row.last_session.ago }}</small></template>
                        <span v-else class="text-muted">Not seen yet</span>
                    </td>
                    <td>
                        <template v-if="row.next_session">{{ row.next_session.date }}<small class="cell-sub">{{ row.next_session.ago }}</small></template>
                        <span v-else class="text-muted">None booked</span>
                    </td>
                    <td><StatusBadge :status="row.status" /></td>
                </template>
            </IndexTable>
        </Card>
    </AppPage>
</template>
