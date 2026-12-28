<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Receiptable or not, per bill item (context/plans/092). Saved items stay empty: the prints then follow the rule of
 * their format, as they did before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chevron_bill_items', function (Blueprint $table) {
            $table->string('receiptable', 3)->nullable()->after('apply_vat');
        });
    }

    public function down(): void
    {
        Schema::table('chevron_bill_items', function (Blueprint $table) {
            $table->dropColumn('receiptable');
        });
    }
};
