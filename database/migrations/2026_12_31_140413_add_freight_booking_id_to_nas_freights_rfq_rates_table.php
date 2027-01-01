<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Plan 154: an import booking job holds company buying and selling rate rows too. A row belongs to an
 * RFQ or to a job, in the same table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nas_freights_rfq_rates', function (Blueprint $table) {
            $table->unsignedBigInteger('rfq_id')->nullable()->change();
            $table->foreignId('freight_booking_id')->nullable()->after('rfq_id')->constrained('nas_freights_freight_bookings')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        // A job's rows have no RFQ, so they cannot stay once rfq_id is required again.
        DB::table('nas_freights_rfq_rates')->whereNull('rfq_id')->delete();

        Schema::table('nas_freights_rfq_rates', function (Blueprint $table) {
            $table->dropConstrainedForeignId('freight_booking_id');
            $table->unsignedBigInteger('rfq_id')->nullable(false)->change();
        });
    }
};
