<?php

namespace App\Models\Chevron;

use Illuminate\Database\Eloquent\Model;

/** One line of a job's pack quantity and weights. The job holds the totals. */
class ChevronJobPacking extends Model
{
    protected $fillable = ['job_id', 'pack_quantity', 'gross_weight', 'net_weight', 'chargeable_weight'];
}
