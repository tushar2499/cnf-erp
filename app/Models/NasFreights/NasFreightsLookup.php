<?php

namespace App\Models\NasFreights;

use App\Enums\NasFreights\LookupTypeEnum;
use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class NasFreightsLookup extends Model
{
    use HasAuditUsers;

    protected $table = 'nas_freights_lookups';

    protected $fillable = ['type', 'name', 'description', 'extra', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return [
            'type'       => LookupTypeEnum::class,
            'extra'      => 'array',
            'is_active'  => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * The values one dropdown offers, in their order.
     *
     * @return Collection<int, string>
     */
    public static function names(LookupTypeEnum $type): Collection
    {
        return static::query()
            ->where('type', $type)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->pluck('name');
    }
}
