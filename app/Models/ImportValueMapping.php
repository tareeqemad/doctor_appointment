<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** "Dr. Smith" in the old program → a provider, "FU" → an appointment type. */
class ImportValueMapping extends Model
{
    use BelongsToOrganization;

    protected $guarded = ['id'];
}
