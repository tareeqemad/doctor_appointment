<?php

namespace App\Support\Settings;

use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * Where everything in Settings lives: five places (each answering one question about the clinic) and
 * the tools, their pages, the sections on each page and the words
 * people search with. It drives the settings menu, the search and the overview; it never saves
 * anything (each page has its own controller and form request). A page with no route yet shows as
 * "Coming soon", so the shape of Settings is visible before the feature exists.
 *
 * Add a setting: a column on organization_settings (migration), a field in its page's form request and
 * page, and its words here so search finds it.
 */
final class SettingsMap
{
    /** @return list<array{key: string, label: string, icon: string, question: string, tools: bool, pages: list<array{key: string, label: string, icon: string, route: ?string, description: string, keywords: list<string>, sections: list<string>, can: string}>}> */
    public static function groups(): array
    {
        return [
            ['key' => 'clinic', 'label' => 'Clinic', 'icon' => 'ti-building-hospital', 'question' => clinic_words('Who you are, and where you see :people'), 'tools' => false, 'pages' => [
                self::page('profile', 'Clinic profile', 'ti-building', 'settings.profile', 'Name, legal name, NPI, tax id and time zone.', ['name', 'npi', 'legal', 'time zone', 'timezone', 'ein', 'tax id', 'tin'], ['Clinic', 'Time zone']),
                self::page('display', 'Words & display', 'ti-typography', 'settings.display', 'Patient or client, visit or session, on every screen; and whether record numbers (MRN) show.', ['patient', 'client', 'visit', 'session', 'appointment', 'wording', 'terminology', 'mrn', 'record number', 'display'], ['What you call them', 'What you call a booked time', 'Record numbers']),
                self::page('locations', 'Locations', 'ti-map-pin', 'settings.locations.index', clinic_words('Where :people are seen: address, phone, time zone.'), ['address', 'office', 'site', 'branch'], []),
            ]],
            ['key' => 'booking', 'label' => 'Booking', 'icon' => 'ti-calendar-time', 'question' => clinic_words('What can be booked, and what each :visit needs'), 'tools' => false, 'pages' => [
                self::page('booking', 'Booking & cancellations', 'ti-calendar-event', 'settings.booking', clinic_words('When times start, the online booking link, :visit requests, late cancellations.'), ['slot', 'step', 'online', 'link', 'website', 'approval', 'approve', 'request', 'returning', 'established', 'late', 'cancel', 'fee', 'no-show policy'], ['Booking times', 'Online booking', clinic_words(':Visit requests'), 'Booked at once', 'Late cancellations']),
                self::page('visit-types', clinic_words(':Visit types'), 'ti-list-details', 'settings.visit-types.index', 'What can be booked, how long it takes, who offers it, who waits for approval.', ['appointment type', 'duration', 'length', 'telehealth', 'approval', 'new patients'], []),
                self::page('notes', 'Progress notes', 'ti-notes', 'settings.notes', clinic_words('The format new notes start in, and which :visits need a note.'), ['note', 'notes', 'soap', 'dap', 'birp', 'documentation', 'progress', 'sign'], ['Note format', clinic_words('Which :visits need a note')]),
            ]],
            ['key' => 'receive', 'label' => clinic_words('What :people receive'), 'icon' => 'ti-message', 'question' => clinic_words('Every message and form, from booking to after the :visit'), 'tools' => false, 'pages' => [
                self::page('texts', clinic_words(':Person texts'), 'ti-message', 'settings.texts', clinic_words(':Visit reminders, what :people receive by text, and when.'), ['sms', 'text', 'reminder', 'message', 'confirm', 'quiet hours', 'night', 'minor', 'child', 'teen', 'guardian', 'parent'], ['Reminders', clinic_words(':People under 18'), 'Texting hours']),
                self::page('messages', 'Message wording', 'ti-message-2', 'settings.messages', clinic_words('What each message to :people says: booked, reminders, changes. Your words, or the suggested ones.'), ['wording', 'template', 'words', 'email', 'subject', 'customize', 'cancel message', 'reminder text'], []),
                self::page('forms', 'Intake forms', 'ti-forms', 'settings.forms.index', clinic_words('Questionnaires, consents and policies :people fill in and sign before their first :visit.'), ['intake', 'form', 'consent', 'signature', 'e-sign', 'esign', 'questionnaire', 'policy', 'hipaa', 'paperwork'], []),
                self::page('billing', 'Superbills', 'ti-file-invoice', 'settings.billing', clinic_words('What superbills print, how :visits by video are billed, and monthly superbills for :people.'), ['superbill', 'insurance', 'out of network', 'oon', 'reimbursement', 'billing address', 'place of service', 'pos', 'telehealth', 'monthly', 'pay to', 'signature', 'footer'], ['On every superbill', clinic_words(':Visits by video'), 'Monthly superbills']),
            ]],
            ['key' => 'pulse', 'label' => 'Pulse', 'icon' => 'ti-robot', 'question' => 'How your AI receptionist answers the phone', 'tools' => false, 'pages' => [
                self::page('pulse', 'Pulse status', 'ti-robot', 'settings.pulse', 'Whether Pulse is ready to take calls, and its connection.', ['ai', 'agent', 'receptionist', 'token', 'api', 'connect', 'ready'], ['Readiness', 'Connection']),
                self::page('pulse-safety', 'Safety rules', 'ti-shield-check', 'settings.pulse-safety.index', 'What Pulse does in a crisis and what it never handles.', ['crisis', 'suicide', '988', '911', 'emergency', 'script', 'approve'], []),
                self::page('caller-identity', 'Caller identity', 'ti-user-check', 'settings.caller-identity', clinic_words('How sure Pulse must be of a caller before showing or changing :visits.'), ['verify', 'identity', 'code', 'fraud', 'impersonation', 'caller name'], ['Checking callers', 'Names in the inbox']),
                self::page('crisis-alerts', 'Crisis alerts', 'ti-alert-triangle', 'settings.crisis-alerts', 'The clinician texted at once when Pulse takes a crisis call.', ['urgent', 'alert', 'on call', 'clinician', 'phone'], []),
            ]],
            ['key' => 'team', 'label' => 'Team & accounts', 'icon' => 'ti-users', 'question' => 'Who signs in, and the accounts you connected', 'tools' => false, 'pages' => [
                self::page('staff', 'Staff & roles', 'ti-users', 'settings.staff.index', 'Who can sign in to the clinic, and with which role.', ['users', 'team', 'roles', 'permissions', 'invite', 'add staff', 'remove'], [], 'staff.manage'),
                self::page('security', 'Security', 'ti-lock', null, 'Two-step verification for everyone, session length.', ['mfa', '2fa', 'password', 'session'], []),
                self::page('email', 'Email (your mailbox)', 'ti-mail', 'settings.email', clinic_words('Your own email address: emails to :people go from your mailbox, and replies come back to it.'), ['email', 'mailbox', 'gmail', 'outlook', 'smtp', 'sender', 'from address', 'reply', 'connect'], []),
                self::page('texting', 'Texting (Twilio)', 'ti-message-circle', 'settings.texting', clinic_words('Your own Twilio account and number: texts to :people go from it, billed to it.'), ['twilio', 'sms', 'number', 'balance', 'baa', '10dlc', 'connect', 'texting'], []),
                self::page('payments', 'Payments (Stripe)', 'ti-credit-card', 'settings.payments', clinic_words('Your own Stripe account: :people pay you directly, on the cards they already saved there.'), ['stripe', 'card', 'payment', 'charge', 'billing', 'invoice', 'pay'], []),
            ]],
            ['key' => 'tools', 'label' => 'Tools', 'icon' => 'ti-tool', 'question' => 'Now and then: lookup lists, imports, the audit log', 'tools' => true, 'pages' => [
                self::page('lookup-lists', 'Lookup lists', 'ti-list', 'settings.constants.index', 'The choices in forms: languages, relationships, reasons.', ['constants', 'dropdown', 'options', 'languages', 'disciplines'], []),
                self::page('import', clinic_words('Import :people'), 'ti-file-import', 'settings.import.index', clinic_words('Bring your :person list from another system (a CSV file).'), ['csv', 'excel', 'spreadsheet', 'migrate', 'import', 'clients', 'patients'], []),
                self::page('audit-log', 'Audit log', 'ti-history', null, 'Who saw or changed what, for HIPAA.', ['hipaa', 'audit', 'access log'], []),
            ]],
        ];
    }

    /**
     * What this person may see: pages they may open (or that are coming), with their URL.
     *
     * @return list<array<string, mixed>>
     */
    public static function forUser(User $user): array
    {
        return collect(self::groups())
            ->map(fn (array $group) => [...$group, 'pages' => collect($group['pages'])
                ->filter(fn (array $page) => $user->can($page['can']))
                ->map(fn (array $page) => [...$page, 'url' => $page['route'] && Route::has($page['route']) ? route($page['route']) : null])
                ->values()->all()])
            ->filter(fn (array $group) => $group['pages'] !== [])
            ->values()->all();
    }

    /** @return array{key: string, label: string, icon: string, route: ?string, description: string, keywords: list<string>, sections: list<string>, can: string} */
    private static function page(string $key, string $label, string $icon, ?string $route, string $description, array $keywords, array $sections, string $can = 'settings.manage'): array
    {
        return compact('key', 'label', 'icon', 'route', 'description', 'keywords', 'sections', 'can');
    }
}
