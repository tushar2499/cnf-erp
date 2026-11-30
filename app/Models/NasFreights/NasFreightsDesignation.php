<?php

namespace App\Models\NasFreights;

use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;

class NasFreightsDesignation extends Model
{
    use HasAuditUsers;

    protected $table = 'nas_freights_designations';

    protected $fillable = ['name', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function employees()
    {
        return $this->hasMany(NasFreightsEmployee::class, 'designation_id');
    }
}
