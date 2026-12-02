<?php

namespace App\Enums;

/**
 * What a clinic role can do. Stored as the value in roles.permissions; checked with
 * Gate / @can / ->can('patients.view') and the route middleware can:patients.view.
 */
enum Permission: string
{
    case PatientsView = 'patients.view';
    case PatientsEdit = 'patients.edit';
    case AppointmentsView = 'appointments.view';
    case AppointmentsBook = 'appointments.book';
    case NotesWrite = 'notes.write';
    case SchedulesManage = 'schedules.manage';
    case TasksWork = 'tasks.work';
    case AgentReview = 'agent.review';
    case BillingView = 'billing.view';
    case BillingCharge = 'billing.charge';
    case ReportsView = 'reports.view';
    case StaffManage = 'staff.manage';
    case SettingsManage = 'settings.manage';

    public function label(): string
    {
        return match ($this) {
            self::PatientsView => 'View patients',
            self::PatientsEdit => 'Edit patients',
            self::AppointmentsView => 'View appointments',
            self::AppointmentsBook => 'Book and change appointments',
            self::NotesWrite => 'Read and write clinical notes',
            self::SchedulesManage => 'Manage provider schedules',
            self::TasksWork => 'Work on tasks',
            self::AgentReview => 'Review AI agent conversations',
            self::BillingView => 'View billing',
            self::BillingCharge => 'Charge clients\' saved cards',
            self::ReportsView => 'View reports',
            self::StaffManage => 'Manage staff and roles',
            self::SettingsManage => 'Manage clinic settings',
        };
    }
}
