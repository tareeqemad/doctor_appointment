<?php

namespace App\Support\Settings;

use App\Enums\ConnectionStatus;
use App\Enums\StripePermission;
use App\Models\AgentEscalationRule;
use App\Models\AppointmentType;
use App\Models\Constant;
use App\Models\FormTemplate;
use App\Models\Location;
use App\Models\Organization;
use App\Models\OrganizationEmailAccount;
use App\Models\OrganizationMessagingAccount;
use App\Models\OrganizationPaymentAccount;
use App\Models\OrganizationSettings;
use App\Models\OrganizationUser;

/**
 * The Settings home: a line on how each page is set today ("Reminder 24 hours before"), whether it
 * needs attention (the steps a new clinic still has to take are SetupChecklist's). A few counts per
 * clinic: cheap enough to work out on every visit.
 */
final class SettingsOverview
{
    /** @return array<string, array{text: string, attention: bool}> page key => summary */
    public static function summaries(): array
    {
        $clinic = Organization::current();
        $settings = OrganizationSettings::current();
        $rules = AgentEscalationRule::where('is_active', true);
        $approved = (clone $rules)->whereNotNull('approved_at')->count();
        $total = (clone $rules)->count();
        $ready = PulseReadiness::check();

        return [
            'profile' => ['text' => $clinic->name.' · '.(config('ui.timezones')[$clinic->timezone] ?? $clinic->timezone).' time', 'attention' => false],
            'locations' => ['text' => self::count(Location::where('is_active', true)->count(), 'location').' open', 'attention' => ! Location::where('is_active', true)->exists()],
            'booking' => ['text' => "Times every {$settings->slot_step_minutes} min · ".($settings->late_cancel_hours > 0 ? "late within {$settings->late_cancel_hours} h" : 'no late-cancellation policy'), 'attention' => false],
            'texts' => ['text' => $settings->reminder_hours > 0 ? clinic_words("Reminder {$settings->reminder_hours} hours before each :visit") : 'No reminders', 'attention' => false],
            'visit-types' => ['text' => self::count(AppointmentType::where('is_active', true)->count(), clinic_words(':visit type')).' · '.AppointmentType::where('is_active', true)->where('can_patient_book', true)->count().' online', 'attention' => ! AppointmentType::where('is_active', true)->exists()],
            'forms' => ['text' => self::count(FormTemplate::ownForms()->offered()->count(), 'form').' in use · '.FormTemplate::ownForms()->offered()->where('is_for_new_patients', true)->count().clinic_words(' sent to new :people'), 'attention' => false],
            'pulse' => ['text' => $ready['ready'] ? 'Ready to take calls' : 'Not ready: '.count($ready['missing']).' to do', 'attention' => ! $ready['ready']],
            'pulse-safety' => ['text' => "{$approved} of {$total} rules approved", 'attention' => ! AgentEscalationRule::crisisRulesApproved()],
            'caller-identity' => ['text' => $settings->identity_check->label(), 'attention' => false],
            'crisis-alerts' => ['text' => $settings->urgent_alert_phone ? 'Texts '.phone_format($settings->urgent_alert_phone) : 'No one is alerted', 'attention' => $settings->urgent_alert_phone === null],
            'notes' => ['text' => 'New notes start as '.$settings->note_format->label(), 'attention' => false],
            'staff' => ['text' => self::count(OrganizationUser::where('is_active', true)->count(), 'person', 'people').' can sign in', 'attention' => false],
            'email' => self::connection('Email', OrganizationEmailAccount::first()?->status),
            'texting' => self::connection('Texting', OrganizationMessagingAccount::first()?->status),
            'payments' => self::payments(OrganizationPaymentAccount::first()),
            'lookup-lists' => ['text' => self::count(Constant::count(), 'list'), 'attention' => false],
        ];
    }

    /** @return array{text: string, attention: bool} Stripe: connected, and whether its key lacks a permission */
    private static function payments(?OrganizationPaymentAccount $account): array
    {
        return match (true) {
            $account === null => ['text' => 'Stripe not connected', 'attention' => false],
            $account->missing_permissions->isNotEmpty() => ['text' => 'Stripe key missing '.$account->missing_permissions->map(fn (StripePermission $permission) => $permission->label())->join(', ', ' and '), 'attention' => true],
            default => ['text' => 'Stripe connected', 'attention' => false],
        };
    }

    /** @return array{text: string, attention: bool} a connected account: on, not on yet, or stopped sending (which needs the clinic) */
    private static function connection(string $what, ?ConnectionStatus $status): array
    {
        return match ($status) {
            null => ['text' => "{$what} not connected", 'attention' => false],
            ConnectionStatus::On => ['text' => "{$what} connected and on", 'attention' => false],
            ConnectionStatus::Off => ['text' => "{$what} connected, not turned on yet", 'attention' => true],
            ConnectionStatus::Paused => ['text' => "{$what} paused: nothing is sent", 'attention' => true],
        };
    }

    private static function count(int $count, string $noun, ?string $plural = null): string
    {
        return $count.' '.($count === 1 ? $noun : ($plural ?? $noun.'s'));
    }
}
