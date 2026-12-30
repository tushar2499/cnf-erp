<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** One van of a transport booking can be rejected or refunded (context/plans/130). Saved vans become Active. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nas_freights_booking_items', function (Blueprint $table) {
            $table->string('status', 20)->default('Active')->after('location_to');
            $table->string('status_reason', 500)->nullable()->after('status');
            $table->unsignedBigInteger('status_changed_by')->nullable()->after('status_reason');
            $table->timestamp('status_changed_at')->nullable()->after('status_changed_by');
        });
    }

    public function down(): void
    {
        Schema::table('nas_freights_booking_items', function (Blueprint $table) {
            $table->dropColumn(['status', 'status_reason', 'status_changed_by', 'status_changed_at']);
        });
    }
};
