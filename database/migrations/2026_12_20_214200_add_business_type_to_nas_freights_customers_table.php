<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * No data update: old customers keep an empty business type. A name is kept unique
     * inside its type by the customer form requests, not by an index.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('nas_freights_customers', 'business_type')) {
            Schema::table('nas_freights_customers', function (Blueprint $table) {
                $table->string('business_type', 20)->nullable()->after('branch_id');
            });
        }
    }

    public function down(): void
    {
        Schema::table('nas_freights_customers', function (Blueprint $table) {
            $table->dropColumn('business_type');
        });
    }
};
