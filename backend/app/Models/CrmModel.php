<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

abstract class CrmModel extends Model
{
    use HasUuids;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    // Actions validate and allowlist fields before assigning model attributes.
    protected $guarded = [];
}
