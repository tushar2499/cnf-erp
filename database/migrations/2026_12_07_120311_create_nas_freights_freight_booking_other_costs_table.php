<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nas_freights_freight_booking_other_costs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('freight_booking_id');
            $table->string('description');
            $table->decimal('amount_bdt', 15, 2);
            $table->timestamps();

            // Named by hand: the generated name is longer than MySQL allows.
            $table->foreign('freight_booking_id', 'nf_fb_other_costs_booking_fk')
                ->references('id')->on('nas_freights_freight_bookings')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nas_freights_freight_booking_other_costs');
    }
};
