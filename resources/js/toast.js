/*
 | Toast messages with a short sound. Use them through '@/helpers':
 |
 |   success_msg('Appointment booked');
 |   danger_msg('Could not save', 'Error', { duration: 10000 });
 |   info_msg('Synced', '', { sound: false });
 |
 | Look: resources/css/app.css "Toasts". Hovering a toast pauses it.
 | The sound is made with the Web Audio API (no audio files). Browsers allow it only after
 | the first click or key on the page; a toast shown before that chimes then.
 */

const TYPES = {
    success: {
        icon: "ti-circle-check",
        title: "Success",
        duration: 5000,
        notes: [660, 880],
    },
    info: {
        icon: "ti-info-circle",
        title: "Info",
        duration: 5000,
        notes: [740],
    },
    warning: {
        icon: "ti-alert-triangle",
        title: "Warning",
        duration: 7000,
        notes: [520, 520],
    },
    danger: {
        icon: "ti-alert-circle",
        title: "Error",
        duration: 9000,
        notes: [440, 330],
    },
};

const MAX_VISIBLE = 4;

/** Loud enough to hear over a busy front desk, soft enough not to startle (0–1). */
const VOLUME = 0.35;

export function show_msg(
    type,
    message,
    title = "",
    { duration, sound = true } = {},
) {
    const config = TYPES[type] ?? TYPES.info;

    const toast = document.createElement("div");
    toast.className = `app-toast app-toast-${type}`;
    toast.role = type === "danger" ? "alert" : "status";
    toast.style.setProperty(
        "--toast-duration",
        `${duration ?? config.duration}ms`,
    );
    toast.innerHTML = `
        <span class="app-toast-icon"><i class="ti ${config.icon}"></i></span>
        <div class="app-toast-text">
            <strong class="app-toast-title"></strong>
            <p class="app-toast-message"></p>
        </div>
        <button type="button" class="app-toast-close" aria-label="Close"><i class="ti ti-x"></i></button>
        <span class="app-toast-timer"></span>`;

    // textContent, never innerHTML: messages may contain text that came from the server
    toast.querySelector(".app-toast-title").textContent = title || config.title;
    toast.querySelector(".app-toast-message").textContent = message;

    toast
        .querySelector(".app-toast-close")
        .addEventListener("click", () => close(toast));
    toast
        .querySelector(".app-toast-timer")
        .addEventListener("animationend", () => close(toast));

    const stack = container();
    stack.append(toast);
    [...stack.children].slice(0, -MAX_VISIBLE).forEach(close);

    if (sound) {
        play(config.notes, toast);
    }

    return toast;
}

function container() {
    let stack = document.getElementById("app-toasts");
    if (!stack) {
        stack = document.createElement("div");
        stack.id = "app-toasts";
        stack.className = "app-toasts";
        stack.ariaLive = "polite";
        document.body.append(stack);
    }
    return stack;
}

function close(toast) {
    if (toast.classList.contains("is-leaving")) return;
    toast.classList.add("is-leaving");
    toast.addEventListener(
        "animationend",
        (event) => event.target === toast && toast.remove(),
    );
}

let audio = null;
let waiting = null;

/**
 * A short bell-like chime: each note is a tone plus a soft overtone, 130 ms apart.
 * Browsers block sound until the person has clicked or typed on the page; a toast that appears
 * before that (e.g. a message right after a page load) chimes on their first click or key,
 * if it is still on screen.
 */
function play(notes, toast) {
    try {
        audio ??= new AudioContext();
        if (audio.state === "running") return chime(notes);

        waiting = { notes, toast };
        audio.resume().then(() => {
            if (waiting && audio.state === "running") {
                chime(waiting.notes);
                waiting = null;
            }
        });
    } catch {
        // no Web Audio support: the toast still shows
    }
}

function chime(notes) {
    const out = audio.createGain();
    out.gain.value = VOLUME;
    out.connect(audio.destination);

    notes.forEach((frequency, index) => {
        const start = audio.currentTime + index * 0.13;
        [
            [frequency, 1],
            [frequency * 2, 0.25],
        ].forEach(([pitch, level]) => {
            const oscillator = audio.createOscillator();
            const gain = audio.createGain();

            oscillator.type = "sine";
            oscillator.frequency.value = pitch;
            gain.gain.setValueAtTime(0.0001, start);
            gain.gain.exponentialRampToValueAtTime(level, start + 0.015);
            gain.gain.exponentialRampToValueAtTime(0.0001, start + 0.45);

            oscillator.connect(gain).connect(out);
            oscillator.start(start);
            oscillator.stop(start + 0.5);
        });
    });
}

/** First click or key on the page: the browser now allows sound; chime for a toast still showing. */
function unlock() {
    if (!audio || audio.state === "running") return;
    audio.resume().then(() => {
        if (
            waiting?.toast.isConnected &&
            !waiting.toast.classList.contains("is-leaving")
        )
            chime(waiting.notes);
        waiting = null;
    });
}
document.addEventListener("pointerdown", unlock, { capture: true });
document.addEventListener("keydown", unlock, { capture: true });
