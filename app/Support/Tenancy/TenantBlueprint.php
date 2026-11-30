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
}
