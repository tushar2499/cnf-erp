<?php

namespace App\Models\NasFreights;

use Illuminate\Database\Eloquent\Model;

/**
 * One LC, TT, CAD, PI or PO number of an import RFQ or a freight import booking job.
 */
class NasFreightsPaymentRef extends Model
{
    protected $table = 'nas_freights_payment_refs';

    protected $fillable = ['rfq_id', 'freight_booking_id', 'type', 'ref_no'];

    /**
     * @return list<string>
     */
    public static function types(): array
    {
        return ['LC', 'TT', 'CAD', 'PI', 'PO'];
    }

    /**
     * The text kept in lc_tt_cad_no, e.g. "LC: 123, TT: 456".
     *
     * @param  array<int, array{type?: ?string, ref_no?: ?string}>  $rows
     */
    public static function joined(array $rows): ?string
    {
        return collect($rows)
            ->filter(fn (array $row) => filled($row['ref_no'] ?? null))
            ->map(fn (array $row) => filled($row['type'] ?? null) ? "{$row['type']}: {$row['ref_no']}" : $row['ref_no'])
            ->implode(', ') ?: null;
    }
}
