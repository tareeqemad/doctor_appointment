<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** "Pt Name" in the old program → first_name / last_name. */
class ImportColumnMapping extends Model
{
    use BelongsToOrganization;

    protected $guarded = ['id'];
}
