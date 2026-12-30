<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Unused customer advance paid back from a fund account (context/plans/133).
 * customer_id has no foreign key, so deleting a customer behaves as it did before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chevron_money_refunds', function (Blueprint $table) {
            $table->id();
            $table->string('refund_no', 20)->unique();
            $table->foreignId('branch_id')->constrained('chevron_branches')->restrictOnDelete();
            $table->date('refund_date');
            $table->unsignedBigInteger('customer_id');
            $table->string('customer_name');
            $table->foreignId('fund_id')->constrained('acc_funds')->restrictOnDelete();
            $table->decimal('amount', 15, 2);
            $table->string('note', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->index(['customer_id', 'branch_id']);
            $table->index(['branch_id', 'refund_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chevron_money_refunds');
    }
};
