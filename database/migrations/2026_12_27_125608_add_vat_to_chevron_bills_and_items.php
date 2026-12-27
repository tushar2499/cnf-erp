<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * VAT of a C&F bill (context/plans/079): a percentage on the bill and a tick on each item it applies to. The amount is
 * worked out and kept on the bill. Saved bills keep their totals, since every default means "no VAT".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chevron_bills', function (Blueprint $table) {
            $table->decimal('vat_rate', 5, 2)->nullable()->after('commission_amount');
            $table->decimal('vat_amount', 15, 2)->default(0)->after('vat_rate');
        });

        Schema::table('chevron_bill_items', function (Blueprint $table) {
            $table->boolean('apply_vat')->default(false)->after('amount');
        });
    }

    public function down(): void
    {
        Schema::table('chevron_bill_items', function (Blueprint $table) {
            $table->dropColumn('apply_vat');
        });

        Schema::table('chevron_bills', function (Blueprint $table) {
            $table->dropColumn(['vat_rate', 'vat_amount']);
        });
    }
};
