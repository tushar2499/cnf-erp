<?php

namespace Tests\Feature\NasFreights;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Plan 103: the saved LC / TT / CAD values become rows.
 */
class PaymentRefMigrationTest extends TestCase
{
    private function migration(string $file): object
    {
        return require database_path('migrations/'.$file);
    }

    public function test_saved_values_become_rows_once(): void
    {
        Schema::create('nas_freights_rfqs', function (Blueprint $table) {
            $table->id();
            $table->string('lc_tt_cad_no')->nullable();
        });
        Schema::create('nas_freights_freight_bookings', function (Blueprint $table) {
            $table->id();
            $table->string('lc_no')->nullable();
            $table->string('tt_no')->nullable();
            $table->string('cad_no')->nullable();
            $table->string('lc_tt_cad_no')->nullable();
        });

        DB::table('nas_freights_rfqs')->insert([['lc_tt_cad_no' => '900'], ['lc_tt_cad_no' => null], ['lc_tt_cad_no' => '']]);
        DB::table('nas_freights_freight_bookings')->insert([
            ['lc_no' => '111', 'tt_no' => null, 'cad_no' => '222', 'lc_tt_cad_no' => '111 / 222'],
            ['lc_no' => null, 'tt_no' => '333', 'cad_no' => null, 'lc_tt_cad_no' => '333'],
            // Changed after the old columns: the type is no longer known.
            ['lc_no' => 'OLD', 'tt_no' => null, 'cad_no' => null, 'lc_tt_cad_no' => 'NEW'],
        ]);

        $this->migration('2026_12_28_222658_create_nas_freights_payment_refs_table.php')->up();
        $backfill = $this->migration('2026_12_28_222659_backfill_nas_freights_payment_refs.php');
        $backfill->up();
        $backfill->up();

        $rows = DB::table('nas_freights_payment_refs')->orderBy('id')->get()
            ->map(fn (object $row) => [$row->rfq_id, $row->freight_booking_id, $row->type, $row->ref_no])
            ->all();

        $this->assertEquals([
            [1, null, null, '900'],
            [null, 1, 'LC', '111'],
            [null, 1, 'CAD', '222'],
            [null, 2, 'TT', '333'],
            [null, 3, null, 'NEW'],
        ], $rows);
        $this->assertSame('111 / 222', DB::table('nas_freights_freight_bookings')->value('lc_tt_cad_no'));
    }
}
