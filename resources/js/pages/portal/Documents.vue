<!-- The documents a clinic put in a client's portal: their superbills, each a PDF to download and send to their insurer. -->
<script setup>
import PortalShell from '@/components/portal/PortalShell.vue';
import { money } from '@/helpers';
import { Link } from '@inertiajs/vue3';

defineProps({
    clinic: String,
    documents: Array,
});
</script>

<template>
    <PortalShell title="Documents" :clinic="clinic" signed-in>
        <Link href="/portal" class="login-link portal-back"><i class="ti ti-arrow-left" aria-hidden="true" /> Back to your portal</Link>
        <h1>Documents</h1>
        <p class="login-sub">Superbills from {{ clinic }}. Send one to your insurance company to ask to be paid back for your sessions.</p>

        <ul v-if="documents.length" class="forms-list">
            <li v-for="document in documents" :key="document.ulid">
                <a :href="`/portal/documents/${document.ulid}/pdf`" class="forms-list-item portal-item" :class="{ 'is-voided': document.is_voided }">
                    <span class="portal-item-icon"><i class="ti ti-file-invoice" aria-hidden="true" /></span>
                    <span class="portal-item-text">
                        {{ document.name }}
                        <small>{{ document.period }} · {{ money(document.total_cents) }}</small>
                        <small v-if="document.is_voided" class="portal-tag">Cancelled by your clinic: don’t send this one</small>
                    </span>
                    <span class="forms-list-go">PDF <i class="ti ti-download" aria-hidden="true" /></span>
                </a>
            </li>
        </ul>
        <p v-else class="portal-empty"><i class="ti ti-file" aria-hidden="true" /> No documents yet. Your clinic will email you when there’s one here.</p>
    </PortalShell>
</template>
