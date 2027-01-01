<?php

namespace App\Models\NasFreights;

use Illuminate\Database\Eloquent\Model;

/**
 * A company rate row: a buying or quote rate of an import RFQ (or its single Quote Rate, with no
 * company), or a buying or selling rate of an import booking job (plan 154).
 */
class NasFreightsRfqRate extends Model
{
    public const BUY = 'buy';

    public const QUOTE = 'quote';

    public const SELL = 'sell';

    protected $table = 'nas_freights_rfq_rates';

    protected $fillable = ['rfq_id', 'freight_booking_id', 'type', 'company_name', 'amount'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:3'];
    }
}
