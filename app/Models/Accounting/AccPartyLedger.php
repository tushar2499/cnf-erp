<?php

namespace App\Models\Accounting;

use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccPartyLedger extends Model
{
    use HasAuditUsers;

    protected $fillable = [
        'company_id', 'party_type', 'business_type', 'party_id', 'role', 'account_id',
    ];

    /**
     * Whether the ledger belongs to one business of its company (NAS Freights: Transport, Import, Export).
     */
    public function isForBusiness(): bool
    {
        return (string) $this->business_type !== '';
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(AccAccount::class, 'account_id');
    }
}
