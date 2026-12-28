<?php

namespace App\Models\Chevron;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One container or LCL line of a job. The job holds the container totals. */
class ChevronJobCargoLine extends Model
{
    public const CONTAINER = 'container';

    public const LCL = 'lcl';

    public const LOAD_TYPES = [self::CONTAINER => 'Container', self::LCL => 'LCL'];

    /** What a line says about the cargo, without its job. */
    public const COLUMNS = ['load_type', 'cargo_type_id', 'quantity', 'container_no'];

    protected $fillable = ['job_id', ...self::COLUMNS];

    protected function casts(): array
    {
        return ['quantity' => 'integer'];
    }

    public function cargoType(): BelongsTo
    {
        return $this->belongsTo(ChevronCargoType::class, 'cargo_type_id');
    }
}
