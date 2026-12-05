<!--
  A client's portal home at one clinic: what's still to do (their details first, then each open form),
  their sessions ahead, and the forms they've done.
-->
<script setup>
import PortalShell from '@/components/portal/PortalShell.vue';
import { useVideoWindow } from '@/composables/useVideoWindow';
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    clinic: String,
    first_name: String,
    /** how many clinics the account opens: more than one shows "Switch clinic" */
    clinics: Number,
    needs_details: Boolean,
    to_do: Array,
    done: Array,
    sessions: Array,
    /** how many documents the clinic shared (superbills): 0 hides the section */
    documents: Number,
});

const video = useVideoWindow();   // the Join button appears when a session's video opens


const left = computed(() => props.to_do.length + (props.needs_details ? 1 : 0));
</script>

<template>
    <PortalShell title="Your portal" :clinic="clinic" signed-in>
        <h1>Hi, {{ first_name }}</h1>
        <p class="login-sub">
            Your portal at {{ clinic }}.
            <Link v-if="clinics > 1" href="/portal/clinics" class="login-link">Switch clinic</Link>
        </p>

        <section class="portal-section" aria-labelledby="portalToDo">
            <h2 id="portalToDo" class="portal-section-title">
                To do <span v-if="left" class="portal-count">{{ left }}</span>
            </h2>
            <ul v-if="left" class="forms-list">
                <li v-if="needs_details">
                    <Link href="/portal/details" class="forms-list-item portal-item is-first">
                        <span class="portal-item-icon"><i class="ti ti-id" aria-hidden="true" /></span>
                        <span class="portal-item-text">
                            Your details
                            <small>Contact, address and emergency contact</small>
                        </span>
                        <span class="forms-list-go">Start <i class="ti ti-arrow-right" aria-hidden="true" /></span>
                    </Link>
                </li>
                <li v-for="form in to_do" :key="form.ulid">
                    <Link :href="`/portal/forms/${form.ulid}`" class="forms-list-item portal-item">
                        <span class="portal-item-icon"><i class="ti ti-file-text" aria-hidden="true" /></span>
                        <span class="portal-item-text">
                            {{ form.name }}
                            <small>{{ form.is_started ? 'Started: pick up where you left off' : 'A form to fill in' }}</small>
                        </span>
                        <span class="forms-list-go">{{ form.is_started ? 'Continue' : 'Start' }} <i class="ti ti-arrow-right" aria-hidden="true" /></span>
                    </Link>
                </li>
            </ul>
            <p v-else class="portal-empty"><i class="ti ti-circle-check" aria-hidden="true" /> Nothing to do right now. Your clinic will email you when there’s something new.</p>
        </section>

        <section class="portal-section" aria-labelledby="portalSessions">
            <h2 id="portalSessions" class="portal-section-title">Upcoming sessions</h2>
            <ul v-if="sessions.length" class="portal-sessions">
                <li v-for="session in sessions" :key="session.ulid" class="portal-session">
                    <span class="portal-item-icon"><i class="ti" :class="session.is_video ? 'ti-video' : 'ti-calendar-event'" aria-hidden="true" /></span>
                    <span class="portal-item-text">
                        <b>{{ session.when }}</b>
                        <small>{{ session.what }} with {{ session.with }} · {{ session.where }}</small>
                        <small v-if="session.is_requested" class="portal-tag">Waiting for the clinic to confirm</small>
                    </span>
                    <a v-if="video.isOpen(session.video)" :href="session.video.video_url" target="_blank" rel="noopener" class="login-link portal-join">Join <i class="ti ti-external-link" aria-hidden="true" /></a>
                    <small v-else-if="video.isAhead(session.video)" class="portal-join-later">Join from {{ session.video.video_opens }}</small>
                </li>
            </ul>
            <p v-else class="portal-empty"><i class="ti ti-calendar" aria-hidden="true" /> No sessions booked yet. Your clinic will set them up with you.</p>
        </section>

        <section v-if="documents" class="portal-section" aria-labelledby="portalDocuments">
            <h2 id="portalDocuments" class="portal-section-title">Documents</h2>
            <ul class="forms-list">
                <li>
                    <Link href="/portal/documents" class="forms-list-item portal-item">
                        <span class="portal-item-icon"><i class="ti ti-file-invoice" aria-hidden="true" /></span>
                        <span class="portal-item-text">
                            Superbills
                            <small>{{ documents === 1 ? '1 document' : `${documents} documents` }} for your insurance company</small>
                        </span>
                        <span class="forms-list-go">Open <i class="ti ti-arrow-right" aria-hidden="true" /></span>
                    </Link>
                </li>
            </ul>
        </section>

        <section v-if="!needs_details || done.length" class="portal-section" aria-labelledby="portalDone">
            <h2 id="portalDone" class="portal-section-title">Done</h2>
            <ul class="forms-list">
                <li v-if="!needs_details">
                    <Link href="/portal/details" class="forms-list-item portal-item is-done">
                        <span class="portal-item-icon"><i class="ti ti-user-check" aria-hidden="true" /></span>
                        <span class="portal-item-text">
                            Your details
                            <small>Moved or new number? Update them any time</small>
                        </span>
                        <span class="forms-list-go">Edit <i class="ti ti-pencil" aria-hidden="true" /></span>
                    </Link>
                </li>
                <li v-for="form in done" :key="form.ulid">
                    <span class="forms-list-item portal-item is-done">
                        <span class="portal-item-icon"><i class="ti ti-file-check" aria-hidden="true" /></span>
                        <span class="portal-item-text">
                            {{ form.name }}
                            <small v-if="form.on">Sent {{ form.on }}</small>
                        </span>
                        <span class="forms-list-go"><i class="ti ti-circle-check" aria-hidden="true" /> Done</span>
                    </span>
                </li>
            </ul>
        </section>
    </PortalShell>
</template>
