<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A partial export job points at its parent job and holds its place among the parent's partials.
     */
    public function up(): void
    {
        Schema::table('nas_freights_freight_export_bookings', function (Blueprint $table) {
            $table->unsignedBigInteger('parent_booking_id')->nullable()->after('id');
            $table->unsignedSmallInteger('partial_seq')->nullable()->after('parent_booking_id');

            $table->foreign('parent_booking_id')->references('id')->on('nas_freights_freight_export_bookings')->restrictOnDelete();
            $table->unique(['parent_booking_id', 'partial_seq'], 'nf_feb_parent_partial_seq_unique');
        });
    }

    public function down(): void
    {
        Schema::table('nas_freights_freight_export_bookings', function (Blueprint $table) {
            $table->dropForeign(['parent_booking_id']);
            $table->dropUnique('nf_feb_parent_partial_seq_unique');
            $table->dropColumn(['parent_booking_id', 'partial_seq']);
        });
    }
};
