<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Several payment lines per money refund, like a money receipt (context/plans/139). The refund keeps its total.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chevron_money_refund_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('refund_id')->constrained('chevron_money_refunds')->cascadeOnDelete();
            $table->string('payment_type', 50);
            $table->foreignId('fund_id')->constrained('acc_funds')->restrictOnDelete();
            $table->string('cheque_card_holder')->nullable();
            $table->string('cheque_card_no', 100)->nullable();
            $table->decimal('amount', 15, 2);
            $table->date('cheque_date')->nullable();
            $table->timestamps();
        });

        Schema::table('chevron_money_refunds', function (Blueprint $table) {
            $table->string('pay_type', 50)->default('Cash')->after('customer_name');
        });
    }

    public function down(): void
    {
        Schema::table('chevron_money_refunds', function (Blueprint $table) {
            $table->dropColumn('pay_type');
        });

        Schema::dropIfExists('chevron_money_refund_items');
    }
};
