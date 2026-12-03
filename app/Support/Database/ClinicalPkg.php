<?php

namespace App\Support\Database;

/**
 * PHP side of clinical_pkg (docs/DATABASE.md §3, Packages): clinical records and who may read them.
 * Its triggers run on their own; this holds what policies and queries name.
 */
final class ClinicalPkg
{
    /** Whether the acting user may read a record of this row's specialty (RowLevelSecurity::clinical). */
    public const CAN_SEE_ROW_SPECIALTY = 'clinical_pkg.can_see_specialty(specialty_id)';
}
