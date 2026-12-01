/*
 | The sign-in scene's story, played round after round: a patient reaches the clinic (a call, a text,
 | a web request), the request travels to Pulse, Pulse thinks, and the visit lands in the schedule
 | (and a pulse runs down the cable to the sign-in card). After three rounds the day is full and the
 | next one starts. Sample people only, never real patients.
 |
 |   const story = useBookingStory({ live: () => wideScreen && !reducedMotion });
 |   story.state.phase   incoming | travel | thinking | booked   (idle when not live)
 |
 | Not live (phones, reduced motion): one finished round, standing still.
 */
import { computed, onBeforeUnmount, onMounted, reactive } from 'vue';

/** When each phase starts, in ms from the start of a round. */
const AT = { travel: 1900, thinking: 2700, booked: 4000, next: 7200 };

const SCENARIOS = [
    {
        channel: 'call',
        slot: '10:30',
        label: 'Maria L. · New patient',
        narration: { incoming: 'Picking up a call…', travel: 'Picking up a call…', thinking: "Checking Dr. Rivera's day…", booked: 'Booked Maria for 10:30!' },
    },
    {
        channel: 'text',
        slot: '11:15',
        label: 'James P. · Follow-up',
        message: 'Can I come in tomorrow morning?',
        narration: { incoming: 'A text just came in.', travel: 'A text just came in.', thinking: '11:15 is free. Holding it…', booked: 'Booked James for 11:15!' },
    },
    {
        channel: 'web',
        slot: '2:00',
        label: 'Sara K. · Telehealth',
        narration: { incoming: 'Someone is booking online.', travel: 'Someone is booking online.', thinking: 'Matching the visit type…', booked: 'Booked Sara for 2:00!' },
    },
];

const emptyDay = () => [
    { time: '9:00', label: 'Follow-up', by: 'staff', fresh: false },
    { time: '10:30', label: 'Open', by: null, fresh: false },
    { time: '11:15', label: 'Open', by: null, fresh: false },
    { time: '2:00', label: 'Open', by: null, fresh: false },
];

export function useBookingStory({ live }) {
    const state = reactive({
        round: -1,
        phase: 'idle',
        day: 'Today',
        slots: emptyDay(),
        typed: SCENARIOS[1].message,
        picked: 1,
        cableShot: 0,
    });
    let timers = [];

    const scenario = computed(() => (state.round < 0 ? null : SCENARIOS[state.round % SCENARIOS.length]));
    const narration = computed(() => scenario.value?.narration[state.phase] ?? null);

    const later = (ms, step) => timers.push(setTimeout(step, ms));
    const stop = () => {
        timers.forEach(clearTimeout);
        timers = [];
    };

    function book(current, fresh = true) {
        state.slots.forEach((slot) => (slot.fresh = false));
        Object.assign(state.slots.find((slot) => slot.time === current.slot), { label: current.label, by: 'pulse', fresh });
    }

    function playRound() {
        stop();
        state.round++;
        if (state.round > 0 && state.round % SCENARIOS.length === 0) {
            state.day = state.day === 'Today' ? 'Tomorrow' : 'Today';
            state.slots = emptyDay();
        }

        const current = scenario.value;
        state.phase = 'incoming';
        state.slots.forEach((slot) => (slot.fresh = false));

        if (current.channel === 'text') {
            state.typed = '';
            [...current.message].forEach((letter, index) => later(150 + index * 45, () => (state.typed += letter)));
        }
        if (current.channel === 'web') {
            later(1000, () => (state.picked = (state.picked + 1) % 4));
        }

        later(AT.travel, () => (state.phase = 'travel'));
        later(AT.thinking, () => (state.phase = 'thinking'));
        later(AT.booked, () => {
            state.phase = 'booked';
            book(current);
            state.cableShot++;
        });
        later(AT.next, playRound);
    }

    /** A hidden tab doesn't play; coming back starts the next round. */
    const onVisibility = () => (document.hidden ? stop() : playRound());

    onMounted(() => {
        if (live()) {
            playRound();
            document.addEventListener('visibilitychange', onVisibility);
        } else {
            book(SCENARIOS[0]);
        }
    });

    onBeforeUnmount(() => {
        stop();
        document.removeEventListener('visibilitychange', onVisibility);
    });

    return { state, scenario, narration };
}
