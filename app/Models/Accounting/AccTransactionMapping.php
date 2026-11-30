<?php

namespace App\Models\Accounting;

use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccTransactionMapping extends Model
{
    use HasAuditUsers;

    protected $fillable = [
        'source_type', 'component', 'match_key',
        'debit_account_id', 'debit_head_type', 'credit_account_id', 'credit_head_type', 'is_active', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function debitAccount(): BelongsTo
    {
        return $this->belongsTo(AccAccount::class, 'debit_account_id');
    }

    public function creditAccount(): BelongsTo
    {
        return $this->belongsTo(AccAccount::class, 'credit_account_id');
    }
}
