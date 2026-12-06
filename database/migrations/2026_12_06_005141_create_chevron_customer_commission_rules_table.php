<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Commission rules of a Chevron customer (context/plans/025). One rule per case: the base value it works on,
     * whether its tiers apply to the whole value or to each slice, and an optional minimum and maximum.
     * The tiers (value range, rate or fixed amount) are in chevron_customer_commission_tiers.
     */
    public function up(): void
    {
        Schema::create('chevron_customer_commission_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('chevron_customers')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('case_label', 100)->nullable();
            $table->string('base', 20);
            $table->boolean('is_sliced')->default(false);
            $table->decimal('min_amount', 15, 2)->nullable();
            $table->decimal('max_amount', 15, 2)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->foreignId('updated_by')->nullable()->constrained('users');
            $table->timestamps();

            $table->index(['customer_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chevron_customer_commission_rules');
    }
};
