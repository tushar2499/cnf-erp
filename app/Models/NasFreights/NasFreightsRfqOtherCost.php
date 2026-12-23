<?php

namespace App\Models\NasFreights;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NasFreightsRfqOtherCost extends Model
{
    protected $table = 'nas_freights_rfq_other_costs';

    protected $fillable = ['rfq_id', 'description', 'amount_bdt'];

    protected function casts(): array
    {
        return ['amount_bdt' => 'decimal:3'];
    }

    public function rfq(): BelongsTo
    {
        return $this->belongsTo(NasFreightsRfq::class, 'rfq_id');
    }
}
