<?php

namespace App\Actions\Access;

use App\Enums\Permission;
use App\Models\Role;

/**
 * The built-in roles every clinic can use (organization_id NULL, is_system). Safe to run again:
 * names and permissions are brought up to date. Clinics can add their own roles on top.
 */
class InstallSystemRoles
{
    /** Given to the person who signs a clinic up. */
    public const CLINIC_ADMIN = 'clinic_admin';

    /** @return array<string, array{name: string, permissions: list<Permission>}> */
    public static function definitions(): array
    {
        return [
            self::CLINIC_ADMIN => [
                'name' => 'Clinic admin',
                'permissions' => Permission::cases(),
            ],
            'front_desk' => [
                'name' => 'Front desk',
                'permissions' => [Permission::PatientsView, Permission::PatientsEdit, Permission::AppointmentsView, Permission::AppointmentsBook, Permission::TasksWork, Permission::AgentReview],
            ],
            'provider' => [
                'name' => 'Provider',
                'permissions' => [Permission::PatientsView, Permission::PatientsEdit, Permission::AppointmentsView, Permission::NotesWrite, Permission::TasksWork, Permission::ReportsView],
            ],
            'medical_assistant' => [
                'name' => 'Medical assistant',
                'permissions' => [Permission::PatientsView, Permission::AppointmentsView, Permission::AppointmentsBook, Permission::TasksWork],
            ],
            'billing' => [
                'name' => 'Billing',
                'permissions' => [Permission::PatientsView, Permission::AppointmentsView, Permission::BillingView, Permission::BillingCharge, Permission::ReportsView],
            ],
        ];
    }

    public function handle(): void
    {
        foreach (self::definitions() as $slug => $role) {
            Role::updateOrCreate(
                ['organization_id' => null, 'slug' => $slug],
                [
                    'name' => $role['name'],
                    'permissions' => array_column($role['permissions'], 'value'),
                    'is_system' => true,
                ],
            );
        }
    }
}
