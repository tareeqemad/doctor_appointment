<script setup>
import { useWords } from '@/composables/useWords';
import FilterField from '@/components/index/FilterField.vue';
import SaveBar from '@/components/settings/SaveBar.vue';
import SettingsHistory from '@/components/settings/SettingsHistory.vue';
import SettingsLayout from '@/components/settings/SettingsLayout.vue';
import SettingsSection from '@/components/settings/SettingsSection.vue';
import { useSettingsForm } from '@/composables/useSettingsForm';

const { w } = useWords();

const props = defineProps({
    values: Object,
    version: String,
    history: Array,
    timezones: Array,
});

const { form, save } = useSettingsForm(props, '/settings/profile');
const zoneName = (value) => props.timezones.find((z) => z.value === value)?.label ?? value;
</script>

<template>
    <SettingsLayout title="Clinic profile" :description="w('Who the clinic is: the name :people see, the details on claims, its home time zone.')">
        <template #actions>
            <SettingsHistory
                :history="history"
                :format="(field, value) => (field === 'timezone' ? zoneName(value) : (value ?? 'empty'))"
                @restore="(field, value) => (form[field] = value)"
            />
        </template>

        <SettingsSection title="Clinic" description="The name is on every text, the booking page and Pulse's greeting. The legal name, NPI and tax id go on superbills and claims.">
            <div class="form-grid">
                <FilterField :label="w('Name :people see')" for="profileName" :error="form.errors.name">
                    <input id="profileName" v-model="form.name" v-autofocus class="form-control" :class="{ 'is-invalid': form.errors.name }" maxlength="150" />
                </FilterField>
                <FilterField label="Legal name" for="profileLegal" :error="form.errors.legal_name">
                    <input
                        id="profileLegal"
                        v-model="form.legal_name"
                        class="form-control"
                        :class="{ 'is-invalid': form.errors.legal_name }"
                        maxlength="200"
                        placeholder="As registered"
                    />
                </FilterField>
                <FilterField label="NPI (organization)" for="profileNpi" :error="form.errors.npi">
                    <input
                        id="profileNpi"
                        v-model="form.npi"
                        class="form-control"
                        :class="{ 'is-invalid': form.errors.npi }"
                        inputmode="numeric"
                        maxlength="10"
                        placeholder="10 digits"
                    />
                </FilterField>
                <FilterField label="Tax id (EIN)" for="profileEin" :error="form.errors.ein">
                    <input
                        id="profileEin"
                        v-model="form.ein"
                        class="form-control"
                        :class="{ 'is-invalid': form.errors.ein }"
                        inputmode="numeric"
                        maxlength="10"
                        placeholder="12-3456789"
                    />
                </FilterField>
            </div>
        </SettingsSection>

        <SettingsSection
            title="Time zone"
            description="The clinic's home time. Each location keeps its own; this one is used for new locations and clinic-wide messages."
            effect="Visits keep their time: only where they show in local time changes, for new locations."
        >
            <div class="form-grid">
                <FilterField label="Time zone" for="profileZone" :error="form.errors.timezone">
                    <select id="profileZone" v-model="form.timezone" class="form-select" :class="{ 'is-invalid': form.errors.timezone }">
                        <option v-for="z in timezones" :key="z.value" :value="z.value">{{ z.label }}</option>
                    </select>
                </FilterField>
            </div>
        </SettingsSection>

        <SaveBar :form="form" @save="save" />
    </SettingsLayout>
</template>
