<?php

namespace App\Models\Chevron;

use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChevronJobType extends Model
{
    use HasAuditUsers;

    protected $fillable = ['name', 'code', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function series(): HasMany
    {
        return $this->hasMany(ChevronJobTypeSeries::class, 'job_type_id');
    }

    /**
     * "Chittagong 00 / 00, Head Office 10 / 00": job and bill prefix of each branch with a rule.
     */
    public function prefixSummary(): string
    {
        return $this->series->loadMissing('branch')
            ->sortBy(fn (ChevronJobTypeSeries $series) => $series->branch?->name)
            ->map(fn (ChevronJobTypeSeries $series) => "{$series->branch?->name} {$series->job_prefix} / {$series->bill_prefix}")
            ->implode(', ');
    }
}
