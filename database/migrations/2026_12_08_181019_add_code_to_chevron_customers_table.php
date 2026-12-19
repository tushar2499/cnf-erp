<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The customer code (context/plans/034). Nullable in the database: the form and the model fill it,
 * and the next migration fills the customers that already exist.
 */
return new class extends Migration
{
    public function up(): void
    {
        // A database made before this migration was recorded has the column already (context/plans/048).
        if (Schema::hasColumn('chevron_customers', 'code')) {
            return;
        }

        Schema::table('chevron_customers', function (Blueprint $table) {
            $table->string('code', 20)->nullable()->unique()->after('customer_id');
        });
    }

    public function down(): void
    {
        Schema::table('chevron_customers', function (Blueprint $table) {
            $table->dropUnique(['code']);
            $table->dropColumn('code');
        });
    }
};
