/*
 | Toast messages with a short sound. Use them through '@/helpers':
 |
 |   success_msg('Appointment booked');
 |   danger_msg('Could not save', 'Error', { duration: 10000 });
 |   info_msg('Synced', '', { sound: false });
 |   set_toast_sound(false);          // staff preference, remembered in this browser
 |
 | Look: resources/css/app.css "Toasts". Hovering a toast pauses it.
 | The sound is made with the Web Audio API (no audio files). Browsers stay silent
 | until the user has clicked or typed on the page once.
 */

const TYPES = {
    success: { icon: 'ti-circle-check', title: 'Success', duration: 5000, notes: [660, 880] },
    info: { icon: 'ti-info-circle', title: 'Info', duration: 5000, notes: [740] },
    warning: { icon: 'ti-alert-triangle', title: 'Warning', duration: 7000, notes: [520, 520] },
    danger: { icon: 'ti-alert-circle', title: 'Error', duration: 9000, notes: [440, 330] },
};

const MAX_VISIBLE = 4;
const SOUND_KEY = 'clinic-toast-sound';

export function show_msg(type, message, title = '', { duration, sound = true } = {}) {
    const config = TYPES[type] ?? TYPES.info;

    const toast = document.createElement('div');
    toast.className = `app-toast app-toast-${type}`;
    toast.role = type === 'danger' ? 'alert' : 'status';
    toast.style.setProperty('--toast-duration', `${duration ?? config.duration}ms`);
    toast.innerHTML = `
        <span class="app-toast-icon"><i class="ti ${config.icon}"></i></span>
        <div class="app-toast-text">
            <strong class="app-toast-title"></strong>
            <p class="app-toast-message"></p>
        </div>
        <button type="button" class="app-toast-close" aria-label="Close"><i class="ti ti-x"></i></button>
        <span class="app-toast-timer"></span>`;

    // textContent, never innerHTML: messages may contain text that came from the server
    toast.querySelector('.app-toast-title').textContent = title || config.title;
    toast.querySelector('.app-toast-message').textContent = message;

    toast.querySelector('.app-toast-close').addEventListener('click', () => close(toast));
    toast.querySelector('.app-toast-timer').addEventListener('animationend', () => close(toast));

    const stack = container();
    stack.append(toast);
    [...stack.children].slice(0, -MAX_VISIBLE).forEach(close);

    if (sound && sound_enabled()) {
        play(config.notes);
    }

    return toast;
}

function container() {
    let stack = document.getElementById('app-toasts');
    if (!stack) {
        stack = document.createElement('div');
        stack.id = 'app-toasts';
        stack.className = 'app-toasts';
        stack.ariaLive = 'polite';
        document.body.append(stack);
    }
    return stack;
}

function close(toast) {
    if (toast.classList.contains('is-leaving')) return;
    toast.classList.add('is-leaving');
    toast.addEventListener('animationend', (event) => event.target === toast && toast.remove());
}

export function set_toast_sound(on) {
    try {
        localStorage.setItem(SOUND_KEY, on ? 'on' : 'off');
    } catch {
        // storage unavailable (private mode)
    }
}

export function sound_enabled() {
    try {
        return localStorage.getItem(SOUND_KEY) !== 'off';
    } catch {
        return true;
    }
}

let audio = null;

/** A soft chime: one short sine note per frequency, 120 ms apart. */
function play(notes) {
    try {
        audio ??= new AudioContext();
        if (audio.state === 'suspended') audio.resume();

        notes.forEach((frequency, index) => {
            const start = audio.currentTime + index * 0.12;
            const oscillator = audio.createOscillator();
            const gain = audio.createGain();

            oscillator.type = 'sine';
            oscillator.frequency.value = frequency;
            gain.gain.setValueAtTime(0.0001, start);
            gain.gain.exponentialRampToValueAtTime(0.08, start + 0.02);
            gain.gain.exponentialRampToValueAtTime(0.0001, start + 0.25);

            oscillator.connect(gain).connect(audio.destination);
            oscillator.start(start);
            oscillator.stop(start + 0.26);
        });
    } catch {
        // no Web Audio support: the toast still shows
    }
}
