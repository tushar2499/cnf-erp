<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nas_freights_freight_booking_items', function (Blueprint $table) {
            $table->string('vehicle_size', 100)->nullable()->after('container_size');
        });
    }

    public function down(): void
    {
        Schema::table('nas_freights_freight_booking_items', function (Blueprint $table) {
            $table->dropColumn('vehicle_size');
        });
    }
};
