<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Plan 110: the company buying rates and quote rates of an import RFQ, one row each. They are
 * never added up. The single Buying Rate stays in nas_freights_rfqs.buy_amount; the single
 * Quote Rate is a quote row without a company.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nas_freights_rfq_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rfq_id')->constrained('nas_freights_rfqs')->cascadeOnDelete();
            // buy or quote.
            $table->string('type', 5);
            // Empty for the single Quote Rate.
            $table->string('company_name')->nullable();
            $table->decimal('amount', 16, 3);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nas_freights_rfq_rates');
    }
};
