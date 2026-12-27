<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nas_freights_branches', function (Blueprint $table) {
            $table->string('sea_license_no', 50)->nullable()->after('phone');
            $table->string('air_license_no', 50)->nullable()->after('sea_license_no');
            $table->string('road_license_no', 50)->nullable()->after('air_license_no');
        });
    }

    public function down(): void
    {
        Schema::table('nas_freights_branches', function (Blueprint $table) {
            $table->dropColumn(['sea_license_no', 'air_license_no', 'road_license_no']);
        });
    }
};
