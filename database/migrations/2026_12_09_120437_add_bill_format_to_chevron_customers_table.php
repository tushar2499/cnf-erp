<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The print format of a customer's bills (context/plans/035). The code of a format in
 * App\Services\Chevron\BillFormats; empty means the General print.
 */
return new class extends Migration
{
    public function up(): void
    {
        // A database made before this migration was recorded has the column already (context/plans/048).
        if (Schema::hasColumn('chevron_customers', 'bill_format')) {
            return;
        }

        Schema::table('chevron_customers', function (Blueprint $table) {
            $table->string('bill_format', 30)->nullable()->after('code');
        });
    }

    public function down(): void
    {
        Schema::table('chevron_customers', function (Blueprint $table) {
            $table->dropColumn('bill_format');
        });
    }
};
