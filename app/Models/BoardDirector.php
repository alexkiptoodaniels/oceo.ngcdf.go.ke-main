<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\IsLookup;
use Illuminate\Database\Eloquent\Model;

/** A member of the NGCDF Board, known to the system so that availability is checked for them as for staff. */
class BoardDirector extends Model
{
    use Auditable;
    use IsLookup;

    public const ORGANISATION = 'NGCDF Board';

    protected $fillable = ['name', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
