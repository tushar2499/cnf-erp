<?php

namespace Tests\Feature\NasFreights;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Plan 058: the two migrations run on tables as they were before, and fill the new columns.
 */
class RfqBookingInformationMigrationTest extends TestCase
{
    private function migration(string $file): object
    {
        return require database_path('migrations/'.$file);
    }

    private function createOldRfqTables(): void
    {
        Schema::create('nas_freights_rfqs', function (Blueprint $table) {
            $table->id();
            $table->string('rfq_no');
            $table->string('type');
            $table->string('service_type')->nullable();
            $table->text('commodity_description')->nullable();
            $table->unsignedBigInteger('converted_freight_booking_id')->nullable();
            $table->timestamps();
        });

        Schema::create('nas_freights_rfq_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('rfq_id');
            $table->string('hs_code')->nullable();
            $table->string('commodity')->nullable();
            $table->string('country_of_origin')->nullable();
            $table->timestamps();
        });
    }

    public function test_import_rfqs_get_a_shipment_mode_and_header_values_from_their_rows(): void
    {
        $this->createOldRfqTables();
        DB::table('nas_freights_rfqs')->insert([
            ['rfq_no' => 'RFQ1', 'type' => 'import', 'service_type' => 'FCL'],
            ['rfq_no' => 'RFQ2', 'type' => 'import', 'service_type' => 'LCL'],
            ['rfq_no' => 'RFQ3', 'type' => 'import', 'service_type' => 'Truck'],
            ['rfq_no' => 'RFQ4', 'type' => 'import', 'service_type' => 'Air'],
            ['rfq_no' => 'RFQ5', 'type' => 'export', 'service_type' => 'FCL'],
        ]);
        DB::table('nas_freights_rfq_items')->insert([
            ['rfq_id' => 1, 'hs_code' => '6109', 'commodity' => 'Shirts', 'country_of_origin' => 'China'],
            ['rfq_id' => 1, 'hs_code' => ' 6109 ', 'commodity' => 'Shirts', 'country_of_origin' => 'India'],
            ['rfq_id' => 5, 'hs_code' => '9999', 'commodity' => 'Toys', 'country_of_origin' => 'China'],
        ]);

        $this->migration('2026_12_22_120001_add_booking_information_to_nas_freights_rfqs.php')->up();

        $rfq = fn (int $id) => DB::table('nas_freights_rfqs')->find($id);
        $this->assertSame(['Sea', 'FCL'], [$rfq(1)->service_type, $rfq(1)->cargo_service_type]);
        $this->assertSame(['Sea', 'LCL'], [$rfq(2)->service_type, $rfq(2)->cargo_service_type]);
        $this->assertSame(['Road', null], [$rfq(3)->service_type, $rfq(3)->cargo_service_type]);
        $this->assertSame('Air', $rfq(4)->service_type);
        $this->assertSame(['["6109"]', 'China, India', 'Shirts'], [$rfq(1)->hs_codes, $rfq(1)->country_of_origin, $rfq(1)->commodity_description]);
        $this->assertSame(['FCL', null], [$rfq(5)->service_type, $rfq(5)->hs_codes]);
        $this->assertTrue(Schema::hasTable('nas_freights_rfq_other_costs'));
        $this->assertTrue(Schema::hasColumns('nas_freights_rfq_items', ['container_no', 'seal_no', 'net_weight']));
    }

    public function test_jobs_get_one_lc_tt_cad_value_a_source_and_three_decimal_amounts(): void
    {
        Schema::create('nas_freights_rfqs', function (Blueprint $table) {
            $table->id();
            $table->string('rfq_no');
            $table->unsignedBigInteger('converted_freight_booking_id')->nullable();
        });
        Schema::create('nas_freights_freight_bookings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('rfq_id')->nullable();
            $table->string('rfq_no')->nullable();
            $table->string('lc_no')->nullable();
            $table->string('cad_no')->nullable();
            $table->string('tt_no')->nullable();
            foreach (['buy_amount', 'buy_bdt_amount', 'sell_amount', 'sell_bdt_amount', 'commission_amount', 'commission_bdt_amount', 'do_charge_bdt'] as $column) {
                $table->decimal($column, 15, 2)->nullable();
            }
        });
        Schema::create('nas_freights_freight_booking_other_costs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('freight_booking_id');
            $table->string('description');
            $table->decimal('amount_bdt', 15, 2);
        });

        DB::table('nas_freights_rfqs')->insert(['rfq_no' => 'RFQ000007', 'converted_freight_booking_id' => 1]);
        DB::table('nas_freights_freight_bookings')->insert([
            ['lc_no' => 'LC-1', 'tt_no' => null, 'cad_no' => 'CAD-1', 'buy_amount' => 1000.25],
            ['lc_no' => '', 'tt_no' => '', 'cad_no' => '', 'buy_amount' => null],
            ['lc_no' => null, 'tt_no' => 'TT-3', 'cad_no' => null, 'buy_amount' => null],
        ]);
        DB::table('nas_freights_freight_booking_other_costs')->insert(['freight_booking_id' => 1, 'description' => 'Port', 'amount_bdt' => 12.5]);

        $migration = $this->migration('2026_12_22_120002_add_job_source_and_three_decimals_to_nas_freights_freight_bookings.php');
        $migration->up();
        // The fill may run again: nothing is changed or doubled.
        (new \ReflectionMethod($migration, 'backfill'))->invoke($migration);

        $job = fn (int $id) => DB::table('nas_freights_freight_bookings')->find($id);
        $this->assertSame(['LC-1 / CAD-1', 'rfq', 1, 'RFQ000007'], [$job(1)->lc_tt_cad_no, $job(1)->job_source, $job(1)->rfq_id, $job(1)->rfq_no]);
        $this->assertSame([null, 'cfq', null], [$job(2)->lc_tt_cad_no, $job(2)->job_source, $job(2)->rfq_id]);
        $this->assertSame('TT-3', $job(3)->lc_tt_cad_no);
        $this->assertSame('LC-1', $job(1)->lc_no);
        $this->assertEquals(1000.25, $job(1)->buy_amount);
        $this->assertEquals(12.5, DB::table('nas_freights_freight_booking_other_costs')->value('amount_bdt'));

        DB::table('nas_freights_freight_bookings')->where('id', 2)->update(['buy_amount' => 1000.125]);
        $this->assertEquals(1000.125, $job(2)->buy_amount);

        $this->migration('2026_12_24_000004_rename_cfq_job_source_to_cfr.php')->up();
        $this->assertSame(['rfq', 'cfr'], [$job(1)->job_source, $job(2)->job_source]);
    }
}
