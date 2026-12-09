<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The serial of the new bill number in its own column (context/plans/034), and a place for the number
 * an existing bill had before it was renumbered.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chevron_bills', function (Blueprint $table) {
            $table->unsignedInteger('bill_serial')->nullable()->unique()->after('bill_no');
            $table->string('old_bill_no')->nullable()->after('bill_serial');
        });
    }

    public function down(): void
    {
        Schema::table('chevron_bills', function (Blueprint $table) {
            $table->dropUnique(['bill_serial']);
            $table->dropColumn(['bill_serial', 'old_bill_no']);
        });
    }
};
