<?php

namespace App\Models\NasFreights;

use Illuminate\Database\Eloquent\Model;

/**
 * A company buying rate or quote rate of an import RFQ, or its single Quote Rate (no company).
 */
class NasFreightsRfqRate extends Model
{
    public const BUY = 'buy';

    public const QUOTE = 'quote';

    protected $table = 'nas_freights_rfq_rates';

    protected $fillable = ['rfq_id', 'type', 'company_name', 'amount'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:3'];
    }
}
