<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A bill number series belongs to a job branch and a year (context/plans/048), so the serial alone is no longer
 * unique: two branches both have a serial 1. `statement_bill_no` is the number the statement file gives a bill.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chevron_bills', function (Blueprint $table) {
            $table->dropUnique(['bill_serial']);
            $table->unsignedBigInteger('serial_branch_id')->nullable()->after('bill_serial');
            $table->unsignedSmallInteger('bill_year')->nullable()->after('serial_branch_id');
            $table->string('bill_suffix', 8)->default('')->after('bill_year');
            $table->string('statement_bill_no')->nullable()->index()->after('old_bill_no');
        });
    }

    public function down(): void
    {
        Schema::table('chevron_bills', function (Blueprint $table) {
            $table->dropIndex(['statement_bill_no']);
            $table->dropColumn(['serial_branch_id', 'bill_year', 'bill_suffix', 'statement_bill_no']);
            $table->unique('bill_serial');
        });
    }
};
