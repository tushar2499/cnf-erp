<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nas_freights_freight_import_booking_bill_items', function (Blueprint $table) {
            $table->decimal('quantity', 12, 3)->default(1)->after('note');
            $table->decimal('rate', 15, 2)->default(0)->after('quantity');
        });
    }

    public function down(): void
    {
        Schema::table('nas_freights_freight_import_booking_bill_items', function (Blueprint $table) {
            $table->dropColumn(['quantity', 'rate']);
        });
    }
};
