<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tiers of a commission rule (context/plans/025). A tier covers the base value above from_value and up to
     * and including to_value (null: no limit), and gives either a rate % or a fixed amount, never both.
     */
    public function up(): void
    {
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

    public function down(): void
    {
        Schema::dropIfExists('chevron_customer_commission_tiers');
    }
};
