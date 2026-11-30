<?php

namespace App\Models;

use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;

class Company extends Model
{
    use HasAuditUsers;

    protected $fillable = [
        'name', 'slug', 'type', 'logo', 'address', 'phone', 'email', 'is_active',
    ];

    public function permissions()
    {
        return $this->hasMany(Permission::class);
    }

    public function roles()
    {
        return $this->belongsToMany(Role::class, 'role_company');
    }
}
