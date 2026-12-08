<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nas_freights_freight_bookings', function (Blueprint $table) {
            $table->string('cargo_service_type', 20)->nullable()->after('service_type');
            $table->string('move_type', 20)->nullable()->after('voyage_no');
            $table->string('consignment_note_no')->nullable()->after('hbl_hawb_date');
            $table->date('consignment_note_date')->nullable()->after('consignment_note_no');
            $table->string('country_of_origin')->nullable()->after('commodity_description');
            $table->decimal('commission_amount', 15, 2)->nullable()->after('sell_bdt_amount');
            $table->decimal('commission_exchange_rate', 15, 6)->nullable()->after('commission_amount');
            $table->decimal('commission_bdt_amount', 15, 2)->nullable()->after('commission_exchange_rate');
            $table->decimal('do_charge_bdt', 15, 2)->nullable()->after('commission_bdt_amount');
        });
    }

    public function down(): void
    {
        Schema::table('nas_freights_freight_bookings', function (Blueprint $table) {
            $table->dropColumn([
                'cargo_service_type', 'move_type', 'consignment_note_no', 'consignment_note_date', 'country_of_origin',
                'commission_amount', 'commission_exchange_rate', 'commission_bdt_amount', 'do_charge_bdt',
            ]);
        });
    }
};
