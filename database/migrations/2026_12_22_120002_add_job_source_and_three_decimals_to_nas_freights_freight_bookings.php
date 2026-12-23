<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Plan 058: one LC / TT / CAD input, an RFQ or CFQ job, and amounts with 3 decimals.
 * The old lc_no, tt_no, cad_no columns stay and keep their data.
 */
return new class extends Migration
{
    /** @var list<string> */
    private array $amountColumns = [
        'buy_amount', 'buy_bdt_amount', 'sell_amount', 'sell_bdt_amount',
        'commission_amount', 'commission_bdt_amount', 'do_charge_bdt',
    ];

    public function up(): void
    {
        Schema::table('nas_freights_freight_bookings', function (Blueprint $table) {
            $table->string('lc_tt_cad_no')->nullable()->after('cad_no');
            $table->string('job_source', 10)->default('cfq')->after('rfq_no');
        });

        Schema::table('nas_freights_freight_bookings', function (Blueprint $table) {
            foreach ($this->amountColumns as $column) {
                $table->decimal($column, 16, 3)->nullable()->change();
            }
        });

        Schema::table('nas_freights_freight_booking_other_costs', function (Blueprint $table) {
            $table->decimal('amount_bdt', 16, 3)->change();
        });

        $this->backfill();
    }

    /**
     * Safe to run again: only a row still empty is filled.
     */
    private function backfill(): void
    {
        DB::table('nas_freights_rfqs')->whereNotNull('converted_freight_booking_id')->eachById(function ($rfq) {
            DB::table('nas_freights_freight_bookings')
                ->where('id', $rfq->converted_freight_booking_id)
                ->whereNull('rfq_id')
                ->update(['rfq_id' => $rfq->id, 'rfq_no' => $rfq->rfq_no]);
        });

        DB::table('nas_freights_freight_bookings')->whereNotNull('rfq_id')->update(['job_source' => 'rfq']);

        DB::table('nas_freights_freight_bookings')->whereNull('lc_tt_cad_no')->eachById(function ($job) {
            $joined = collect([$job->lc_no, $job->tt_no, $job->cad_no])
                ->map(fn ($value) => trim((string) $value))->filter()->implode(' / ');

            if ($joined !== '') {
                DB::table('nas_freights_freight_bookings')->where('id', $job->id)->update(['lc_tt_cad_no' => mb_substr($joined, 0, 255)]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('nas_freights_freight_booking_other_costs', function (Blueprint $table) {
            $table->decimal('amount_bdt', 15, 2)->change();
        });

        Schema::table('nas_freights_freight_bookings', function (Blueprint $table) {
            foreach ($this->amountColumns as $column) {
                $table->decimal($column, 15, 2)->nullable()->change();
            }
        });

        Schema::table('nas_freights_freight_bookings', function (Blueprint $table) {
            $table->dropColumn(['lc_tt_cad_no', 'job_source']);
        });
    }
};
