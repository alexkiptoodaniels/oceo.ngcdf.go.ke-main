<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** FRD MD-04: an activity may be held in more than one place. */
class ActivityLocation extends Model
{
    use Auditable;

    protected $fillable = ['activity_id', 'region_id', 'county_id', 'constituency_id', 'country', 'venue', 'is_headquarters'];

    /** @return BelongsTo<Activity, $this> */
    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    /** @return BelongsTo<Region, $this> */
    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    /** @return BelongsTo<County, $this> */
    public function county(): BelongsTo
    {
        return $this->belongsTo(County::class);
    }

    /** @return BelongsTo<Constituency, $this> */
    public function constituency(): BelongsTo
    {
        return $this->belongsTo(Constituency::class);
    }

    protected function casts(): array
    {
        return ['is_headquarters' => 'boolean'];
    }

    public const HEADQUARTERS = 'NGCDF Board Headquarters';

    /** The county the Board's headquarters is in, which gives its region (the first constituency's). */
    public static function headquartersCounty(): ?County
    {
        return County::query()->where('name', 'Nairobi City')->first() ?? County::query()->where('name', 'like', 'Nairobi%')->first();
    }

    /** An international venue: a country typed in, no region, county or constituency. */
    public function isInternational(): bool
    {
        return filled($this->country);
    }

    public function label(): string
    {
        if ($this->is_headquarters) {
            return collect([$this->venue, self::HEADQUARTERS, $this->county?->name])->filter()->unique()->implode(', ');
        }

        return collect([$this->venue, $this->constituency?->name, $this->county?->name, $this->region?->name, $this->country])
            ->filter()
            ->unique()
            ->implode(', ');
    }
}
