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

const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

/**
 * POST (by default) to a Laravel route and return its JSON.
 * POST keeps patient data out of URLs and server logs, like our filters.
 *
 * Errors are shown as a message and re-thrown. A 422 has the Laravel validation
 * errors on error.errors, so the caller can show them next to the fields.
 */
export async function get_data(url, data = {}, { method = 'POST', loading = true } = {}) {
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
        danger_msg(errorMessage(error));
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

/** Toast messages (Bootstrap toasts, top-end corner). */
export const success_msg = (message, title = 'Done') => show_msg('success', message, title);
export const danger_msg = (message, title = 'Error') => show_msg('danger', message, title);
export const warning_msg = (message, title = 'Warning') => show_msg('warning', message, title);
export const info_msg = (message, title = 'Info') => show_msg('info', message, title);

const ICONS = { success: 'ti-circle-check', danger: 'ti-alert-circle', warning: 'ti-alert-triangle', info: 'ti-info-circle' };

export function show_msg(type, message, title) {
    let container = document.getElementById('toasts');
    if (!container) {
        container = document.createElement('div');
        container.id = 'toasts';
        container.className = 'toast-container position-fixed top-0 end-0 p-3';
        document.body.append(container);
    }

    const toast = document.createElement('div');
    toast.className = 'toast';
    toast.role = type === 'danger' ? 'alert' : 'status';
    toast.innerHTML = `
        <div class="toast-header">
            <i class="ti ${ICONS[type]} text-${type} me-2"></i>
            <strong class="me-auto"></strong>
            <button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="Close"></button>
        </div>
        <div class="toast-body"></div>`;
    toast.querySelector('strong').textContent = title; // textContent: never inject server text as HTML
    toast.querySelector('.toast-body').textContent = message;
    container.append(toast);

    toast.addEventListener('hidden.bs.toast', () => toast.remove());
    new window.bootstrap.Toast(toast, { delay: 6000 }).show();
}

/** 1234.5 → "1,234.50" */
export const num_format = (number, decimals = 2) =>
    Number(number).toLocaleString('en-US', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });

/** Integer cents → "$12.50" (money is stored in cents). */
export const money = (cents) =>
    (Number(cents) / 100).toLocaleString('en-US', { style: 'currency', currency: 'USD' });
