<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Plan 105: a bill prints the address of the bank it asks to be paid into.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('acc_funds', 'bank_address')) {
            return;
        }

        Schema::table('acc_funds', function (Blueprint $table) {
            $table->string('bank_address')->nullable()->after('branch_name');
        });
    }

    public function down(): void
    {
        Schema::table('acc_funds', function (Blueprint $table) {
            $table->dropColumn('bank_address');
        });
    }
};
