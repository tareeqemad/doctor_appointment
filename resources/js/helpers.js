/*
 | General front-end helpers (the Vue version of gfc's ajax.js / function.js).
 |
 |   import { get_data, success_msg, danger_msg, num_format } from '@/helpers';
 |
 |   const slots = await get_data('/appointments/available-slots', { provider: ulid, date: '2026-12-07' });
 |
 | Pages and forms don't need these: use Inertia's useForm / router (they handle CSRF,
 | validation errors and the progress bar). get_data is for small JSON calls inside a page
 | (look-ups, lists for a select, a status check).
 */
import { progress } from '@inertiajs/vue3';
import { show_msg } from './toast';

const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

/**
 * POST (by default) to a Laravel route and return its JSON.
 * POST keeps patient data out of URLs and server logs, like our filters.
 *
 * Errors are shown as a message and re-thrown. A 422 has the Laravel validation
 * errors on error.errors, so the caller can show them next to the fields.
 */
export async function get_data(url, data = {}, { method = 'POST', loading = true, signal } = {}) {
    if (loading) progress.start();

    try {
        const response = await fetch(url, {
            method,
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: method === 'GET' ? undefined : JSON.stringify(data),
            signal,
        });

        const body = await response.json().catch(() => null);

        if (!response.ok) {
            const error = new Error(body?.message ?? `HTTP ${response.status}`);
            error.status = response.status;
            error.errors = body?.errors ?? {};
            throw error;
        }

        return body;
    } catch (error) {
        if (error.name !== 'AbortError') danger_msg(errorMessage(error));   // called off by the caller: nothing to tell
        throw error;
    } finally {
        if (loading) progress.finish();
    }
}

function errorMessage(error) {
    switch (error.status) {
        case 401:
        case 403:
            return "You don't have permission to do this.";
        case 419:
            return 'Your session expired. Reload the page and try again.';
        case 422:
            return error.message;
        case undefined:
            return 'Could not reach the server. Check your connection.';
        default:
            return 'Something went wrong. Please try again.';
    }
}

/**
 * Toast messages with a short sound: (message, title?, { duration, sound }).
 * The look and the sound live in toast.js.
 */
export const success_msg = (message, title, options) => show_msg('success', message, title, options);
export const danger_msg = (message, title, options) => show_msg('danger', message, title, options);
export const warning_msg = (message, title, options) => show_msg('warning', message, title, options);
export const info_msg = (message, title, options) => show_msg('info', message, title, options);
export { show_msg };

/** Product name from APP_NAME (VITE_APP_NAME mirrors it in .env). */
export const app_name = import.meta.env.VITE_APP_NAME || 'Vistora';

/** 1234.5 → "1,234.50" */
export const num_format = (number, decimals = 2) =>
    Number(number).toLocaleString('en-US', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });

/** 1 → "1st", 12 → "12th", 22 → "22nd" (a day of the month). */
export const ordinal = (n) => {
    const tens = n % 100;
    const suffix = tens >= 11 && tens <= 13 ? 'th' : ({ 1: 'st', 2: 'nd', 3: 'rd' }[n % 10] ?? 'th');
    return `${n}${suffix}`;
};

/** Integer cents → "$12.50" (money is stored in cents). whole: true → "$2,094" for summaries and KPIs. */
export const money = (cents, { whole = false } = {}) =>
    (Number(cents) / 100).toLocaleString('en-US', {
        style: 'currency',
        currency: 'USD',
        minimumFractionDigits: whole ? 0 : 2,
        maximumFractionDigits: whole ? 0 : 2,
    });
