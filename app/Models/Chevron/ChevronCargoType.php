<?php

namespace App\Models\Chevron;

use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A container type (load_type container) or a package type (load_type lcl) of the job cargo lines. */
class ChevronCargoType extends Model
{
    use HasAuditUsers;

    protected $fillable = ['load_type', 'name', 'description', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    public function cargoLines(): HasMany
    {
        return $this->hasMany(ChevronJobCargoLine::class, 'cargo_type_id');
    }
}
