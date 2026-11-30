<!--
  The clinic's AI assistant mascot on the sign-in page.
  mood: 'idle' | 'looking' (typing the email) | 'shy' (typing the password: covers its eyes) | 'sad' | 'happy'
-->
<script setup>
defineProps({
    mood: { type: String, default: 'idle' },
});
</script>

<template>
    <svg class="carebot" :class="`is-${mood}`" viewBox="0 0 120 120" aria-hidden="true">
        <!-- antenna with a beating heart -->
        <line x1="60" y1="30" x2="60" y2="16" stroke="#c5ccf2" stroke-width="3" stroke-linecap="round" />
        <path class="carebot-heart" d="M60 15c-3-5-10-3-9 2 1 4 9 8 9 8s8-4 9-8c1-5-6-7-9-2z" fill="#ff6b81" />

        <!-- ears -->
        <rect x="16" y="50" width="10" height="20" rx="4" fill="#7fe3ff" />
        <rect x="94" y="50" width="10" height="20" rx="4" fill="#7fe3ff" />

        <!-- head -->
        <rect x="22" y="28" width="76" height="62" rx="24" fill="#f4f6ff" />
        <rect x="22" y="28" width="76" height="62" rx="24" fill="url(#carebot-shade)" />
        <rect x="31" y="40" width="58" height="36" rx="16" fill="#1a2068" />

        <!-- eyes -->
        <g class="carebot-eyes">
            <ellipse cx="49" cy="56" rx="5" ry="6" fill="#7fe3ff" />
            <ellipse cx="71" cy="56" rx="5" ry="6" fill="#7fe3ff" />
            <circle cx="51" cy="54" r="1.6" fill="#fff" />
            <circle cx="73" cy="54" r="1.6" fill="#fff" />
        </g>

        <!-- mouth -->
        <path v-if="mood === 'sad'" d="M53 70q7-5 14 0" stroke="#7fe3ff" stroke-width="2.5" fill="none" stroke-linecap="round" />
        <path v-else-if="mood === 'happy'" d="M51 66q9 9 18 0z" fill="#7fe3ff" />
        <path v-else d="M53 67q7 5 14 0" stroke="#7fe3ff" stroke-width="2.5" fill="none" stroke-linecap="round" />

        <!-- cheeks -->
        <circle cx="38" cy="66" r="3.5" fill="#ff6b81" opacity=".55" />
        <circle cx="82" cy="66" r="3.5" fill="#ff6b81" opacity=".55" />

        <!-- body with a cross and a stethoscope -->
        <rect x="38" y="92" width="44" height="24" rx="10" fill="#e3e8fb" />
        <rect x="56" y="97" width="8" height="14" rx="2" fill="#ff6b81" />
        <rect x="53" y="100" width="14" height="8" rx="2" fill="#ff6b81" />
        <path d="M40 94q-4 14 10 18" stroke="#3aa6e8" stroke-width="2.5" fill="none" stroke-linecap="round" />
        <circle cx="51" cy="112" r="3.5" fill="#3aa6e8" />

        <!-- hands: rest on the card, cover the eyes while the password is typed -->
        <g class="carebot-hands">
            <rect class="carebot-hand left" x="24" y="96" width="16" height="12" rx="6" fill="#f4f6ff" />
            <rect class="carebot-hand right" x="80" y="96" width="16" height="12" rx="6" fill="#f4f6ff" />
        </g>

        <defs>
            <linearGradient id="carebot-shade" x1="0" y1="0" x2="1" y2="1">
                <stop offset="0" stop-color="#fff" stop-opacity=".0" />
                <stop offset="1" stop-color="#9fb0e8" stop-opacity=".45" />
            </linearGradient>
        </defs>
    </svg>
</template>
