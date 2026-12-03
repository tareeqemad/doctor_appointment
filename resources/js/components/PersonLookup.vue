<!--
    Find a person on file by name, MRN or phone (POSTed, never in a URL; audited) and pick one.
    <PersonLookup id="bookingPatient" :invalid="Boolean(form.errors.patient)" :exclude="[patient.ulid]" @pick="pickPatient" />
    Each match is the patient's booking data (Patient::forBooking): ulid, name, detail, provider, type, groups.
-->
<script setup>
import { useWords } from '@/composables/useWords';
import { get_data } from '@/helpers';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    id: { type: String, required: true },
    invalid: Boolean,
    exclude: { type: Array, default: () => [] }, // ulids not to offer (already picked)
});
const emit = defineEmits(['pick']);
const { w, showMrn, peoplePath } = useWords();

const search = ref('');
const found = ref([]);
const matches = computed(() => found.value.filter((person) => !props.exclude.includes(person.ulid)));
let timer = null;
let asked = 0; // the newest search: an older answer arriving late is dropped
watch(search, (text) => {
    clearTimeout(timer);
    const mine = ++asked;
    if (text.trim().length < 2) return (found.value = []);
    timer = setTimeout(async () => {
        const matches = await get_data(peoplePath('/lookup'), { search: text }, { loading: false });
        if (mine === asked) found.value = matches;
    }, 300);
});
/** Esc clears what was typed first; with nothing typed it is the pop-up's (Modal closes). */
function clearOnEscape(event) {
    if (!search.value) return;
    event.preventDefault();
    search.value = '';
}
function pick(person) {
    emit('pick', person);
    search.value = '';
    found.value = [];
}
</script>

<template>
    <div class="patient-lookup">
        <input
            :id="id"
            v-model="search"
            v-autofocus
            type="search"
            class="form-control"
            :class="{ 'is-invalid': invalid }"
            :placeholder="showMrn() ? 'Name, MRN or phone' : 'Name or phone'"
            autocomplete="off"
            @keydown.esc="clearOnEscape"
        />
        <ul v-if="matches.length" class="patient-matches">
            <li v-for="person in matches" :key="person.ulid">
                <button type="button" @click="pick(person)">
                    <strong>{{ person.name }}</strong>
                    <small>{{ person.detail }}</small>
                </button>
            </li>
        </ul>
        <small v-else-if="search.trim().length >= 2" class="text-muted">{{ w('No :person matches yet.') }}</small>
    </div>
</template>
