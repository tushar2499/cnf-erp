<?php

namespace App\Models\Chevron;

use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;

class ChevronDepartment extends Model
{
    use HasAuditUsers;

    protected $table = 'chevron_departments';

    protected $fillable = ['name', 'status'];

    public function employees()
    {
        return $this->hasMany(ChevronEmployee::class, 'department_id');
    }
}
