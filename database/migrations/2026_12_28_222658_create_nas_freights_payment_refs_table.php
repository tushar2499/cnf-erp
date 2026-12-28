<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Plan 103: an RFQ or a job holds several LC / TT / CAD numbers, one row each.
 * lc_tt_cad_no stays as their joined text, widened so several numbers fit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nas_freights_payment_refs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rfq_id')->nullable()->constrained('nas_freights_rfqs')->cascadeOnDelete();
            $table->foreignId('freight_booking_id')->nullable()->constrained('nas_freights_freight_bookings')->cascadeOnDelete();
            // Empty only for a value saved before types existed.
            $table->string('type', 3)->nullable();
            $table->string('ref_no');
            $table->timestamps();
        });

        foreach (['nas_freights_rfqs', 'nas_freights_freight_bookings'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->text('lc_tt_cad_no')->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        foreach (['nas_freights_rfqs', 'nas_freights_freight_bookings'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('lc_tt_cad_no')->nullable()->change();
            });
        }

        Schema::dropIfExists('nas_freights_payment_refs');
    }
};
