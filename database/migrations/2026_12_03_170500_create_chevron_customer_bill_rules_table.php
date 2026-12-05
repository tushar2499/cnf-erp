<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Billing notes of a Chevron customer (context/plans/024). One row is one rule: the charge it is about,
     * the case it applies to and what to bill. The bill page shows them as a guide, nothing is enforced.
     */
    public function up(): void
    {
        Schema::create('chevron_customer_bill_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('chevron_customers')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('charge', 150)->nullable();
            $table->string('applies_when', 255)->nullable();
            $table->string('instruction', 500);
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->foreignId('updated_by')->nullable()->constrained('users');
            $table->timestamps();

            $table->index(['customer_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chevron_customer_bill_rules');
    }
};
