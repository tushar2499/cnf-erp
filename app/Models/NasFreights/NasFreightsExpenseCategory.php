<?php

namespace App\Models\NasFreights;

use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;

class NasFreightsExpenseCategory extends Model
{
    use HasAuditUsers;

    protected $table = 'nas_freights_expense_categories';

    protected $fillable = ['name', 'description', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function expenseHeads()
    {
        return $this->hasMany(NasFreightsExpenseHead::class, 'expense_category_id');
    }
}
