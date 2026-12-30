<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The bank account a Chevron bill prints for payment (context/plans/142).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chevron_bills', function (Blueprint $table) {
            $table->foreignId('bank_fund_id')->nullable()->constrained('acc_funds')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('chevron_bills', function (Blueprint $table) {
            $table->dropConstrainedForeignId('bank_fund_id');
        });
    }
};
