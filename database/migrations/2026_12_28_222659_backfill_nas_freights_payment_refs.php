<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Plan 103: saved LC / TT / CAD values become rows. Safe to run again: a record that
 * already has rows is skipped. lc_tt_cad_no itself is not rewritten.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['nas_freights_rfqs' => 'rfq_id', 'nas_freights_freight_bookings' => 'freight_booking_id'] as $table => $ownerKey) {
            DB::table($table)
                ->whereNotNull('lc_tt_cad_no')
                ->where('lc_tt_cad_no', '<>', '')
                ->whereNotExists(fn ($query) => $query->selectRaw('1')
                    ->from('nas_freights_payment_refs')
                    ->whereColumn('nas_freights_payment_refs.'.$ownerKey, $table.'.id'))
                ->eachById(function (object $record) use ($ownerKey) {
                    foreach ($this->rows($record) as $row) {
                        DB::table('nas_freights_payment_refs')->insert($row + [
                            $ownerKey    => $record->id,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                });
        }
    }

    public function down(): void
    {
        // The rows go with their table in the migration before this one.
    }

    /**
     * The type is known only when the value is still the join of the old lc_no, tt_no and cad_no.
     *
     * @return list<array{type: ?string, ref_no: string}>
     */
    private function rows(object $record): array
    {
        $old = collect([
            'LC'  => $record->lc_no ?? null,
            'TT'  => $record->tt_no ?? null,
            'CAD' => $record->cad_no ?? null,
        ])->map(fn ($value) => trim((string) $value))->filter();

        if (mb_substr($old->implode(' / '), 0, 255) === $record->lc_tt_cad_no) {
            return $old->map(fn (string $value, string $type) => ['type' => $type, 'ref_no' => $value])->values()->all();
        }

        return [['type' => null, 'ref_no' => $record->lc_tt_cad_no]];
    }
};
