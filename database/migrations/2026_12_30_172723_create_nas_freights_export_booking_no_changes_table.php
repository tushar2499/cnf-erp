<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What each converted export Booking/Job No was before: the way back, and the way to find a job
     * from a number printed on an older bill.
     */
    public function up(): void
    {
        Schema::create('nas_freights_export_booking_no_changes', function (Blueprint $table) {
            $table->id();
            $table->string('source', 20);
            $table->unsignedBigInteger('row_id');
            $table->string('old_no')->nullable();
            $table->string('new_no');
            $table->unique(['source', 'row_id']);
            $table->index('old_no');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nas_freights_export_booking_no_changes');
    }
};
