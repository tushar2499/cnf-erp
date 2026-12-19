<?php

namespace App\Models\Chevron;

use Illuminate\Database\Eloquent\Model;

/** One assessable value of a job. The job holds the total. */
class ChevronJobAssessableValue extends Model
{
    protected $fillable = ['job_id', 'assessable_value'];
}
