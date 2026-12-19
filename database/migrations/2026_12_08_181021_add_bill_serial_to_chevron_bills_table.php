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
        // A database made before this migration was recorded has one or both columns already (context/plans/048).
        $hasSerial = Schema::hasColumn('chevron_bills', 'bill_serial');
        $hasOldNumber = Schema::hasColumn('chevron_bills', 'old_bill_no');

        if ($hasSerial && $hasOldNumber) {
            return;
        }

        Schema::table('chevron_bills', function (Blueprint $table) use ($hasSerial, $hasOldNumber) {
            if (! $hasSerial) {
                $table->unsignedInteger('bill_serial')->nullable()->unique()->after('bill_no');
            }

            if (! $hasOldNumber) {
                $table->string('old_bill_no')->nullable()->after('bill_serial');
            }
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
