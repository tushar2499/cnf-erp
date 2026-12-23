<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('nas_freights_freight_export_booking_bill_items', function (Blueprint $table) {
            $table->string('note', 500)->nullable()->after('name');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('nas_freights_freight_export_booking_bill_items', function (Blueprint $table) {
            $table->dropColumn('note');
        });
    }
};
