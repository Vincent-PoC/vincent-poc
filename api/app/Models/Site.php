<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One licence row of the latest import (exact duplicates removed).
 *
 * @property int $id
 * @property int $import_id
 * @property int $source_row
 * @property string $licence_no
 * @property string $holder_name
 * @property string $state
 * @property string $district
 * @property list<array{type: 'AC'|'DC', kw: float, units: int}> $chargers
 * @property bool $spec_parsed
 * @property int $units_total
 * @property int $units_ac
 * @property int $units_dc
 * @property string $capacity_kw
 * @property Carbon|null $valid_from
 * @property Carbon|null $valid_to
 */
class Site extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'chargers' => 'array',
            'spec_parsed' => 'boolean',
            'spec_kw' => 'decimal:2',
            'capacity_kw' => 'decimal:2',
            'valid_from' => 'date',
            'valid_to' => 'date',
        ];
    }
}
