<?php

namespace App\Support\Tenancy;

use Closure;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;

/**
 * Blueprint macros for tenant-owned tables (mixed into Blueprint by AppServiceProvider).
 *
 *     $table->tenant();                                     organization_id + UNIQUE (organization_id, id)
 *     $table->tenantForeignId('patient_id', 'patients');    composite FK (organization_id, patient_id) + its index
 *     $table->auditColumns();                              created_by_user_id, created_at, updated_by_user_id, updated_at
 *
 * The composite FK makes it impossible for a row to point at another organization's data,
 * even for code that bypasses RLS (see docs/DATABASE.md §3).
 *
 * @mixin Blueprint
 */
class TenantBlueprint
{
    public function tenant(): Closure
    {
        return function (): ColumnDefinition {
            /** @var Blueprint $this */
            $column = $this->foreignId('organization_id');
            $this->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $this->unique(['organization_id', 'id']);

            return $column;
        };
    }

    public function tenantForeignId(): Closure
    {
        return function (string $column, string $on, string $onDelete = 'restrict', bool $index = true): ColumnDefinition {
            /** @var Blueprint $this */
            $definition = $this->unsignedBigInteger($column);

            $this->foreign(['organization_id', $column])
                ->references(['organization_id', 'id'])
                ->on($on)
                ->onDelete($onDelete);

            // Pass index: false when a wider index already starts with (organization_id, column).
            if ($index) {
                $this->index(['organization_id', $column]);
            }

            return $definition;
        };
    }

    /**
     * Who added the row and when, who changed it last and when (gfc's ENTRY_USER / ENTRY_DATE /
     * UPDATE_USER / UPDATE_DATE). The times come from the database clock: created_at defaults to
     * now(); updated_at and the user ids are set by the database (Stamps::on in the table's migration).
     */
    public function auditColumns(): Closure
    {
        return function (): void {
            /** @var Blueprint $this */
            $this->foreignId('created_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $this->timestampTz('created_at')->useCurrent();
            $this->foreignId('updated_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $this->timestampTz('updated_at')->useCurrent();
        };
    }
}
