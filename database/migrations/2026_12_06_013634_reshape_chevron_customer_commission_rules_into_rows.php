<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Commission rules become one row per line (context/plans/026): a condition (case), what it is based on, an
     * "up to" value and a rate or a fixed amount. The tiers table and the maximum go. Rows that already exist
     * are not converted, so this stops instead of dropping them without anyone seeing.
     */
    public function up(): void
    {
        if (DB::table('chevron_customer_commission_rules')->exists()) {
            throw new RuntimeException('chevron_customer_commission_rules already holds rows. They use the old tier layout; convert or remove them before this migration.');
        }

        Schema::dropIfExists('chevron_customer_commission_tiers');

        Schema::table('chevron_customer_commission_rules', function (Blueprint $table) {
            $table->dropColumn('max_amount');
            $table->decimal('up_to', 15, 2)->nullable()->after('base');
            $table->decimal('rate', 8, 2)->nullable()->after('up_to');
            $table->decimal('fixed_amount', 15, 2)->nullable()->after('rate');
        });
    }

    public function down(): void
    {
        Schema::table('chevron_customer_commission_rules', function (Blueprint $table) {
            $table->dropColumn(['up_to', 'rate', 'fixed_amount']);
            $table->decimal('max_amount', 15, 2)->nullable();
        });

        Schema::create('chevron_customer_commission_tiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rule_id')->constrained('chevron_customer_commission_rules')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->decimal('from_value', 15, 2)->default(0);
            $table->decimal('to_value', 15, 2)->nullable();
            $table->decimal('rate', 8, 2)->nullable();
            $table->decimal('fixed_amount', 15, 2)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->foreignId('updated_by')->nullable()->constrained('users');
            $table->timestamps();

            $table->index(['rule_id', 'sort_order']);
        });
    }
};
