<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('nas_freights_export_money_receipts')) {
            Schema::create('nas_freights_export_money_receipts', function (Blueprint $table) {
                $table->id();
                $table->string('receipt_no', 20)->unique('nf_emr_receipt_no_unique');
                $table->unsignedBigInteger('branch_id');
                $table->date('receipt_date');
                $table->string('receipt_type', 10);
                $table->string('party_type', 20);
                $table->unsignedBigInteger('customer_id')->nullable();
                $table->unsignedBigInteger('overseas_agent_id')->nullable();
                $table->string('party_name');
                $table->string('currency', 10)->default('BDT');
                $table->decimal('exchange_rate', 12, 4)->default(1);
                $table->decimal('total_amount', 15, 2)->default(0);
                $table->text('description')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->index(['branch_id', 'receipt_date'], 'nf_emr_list_idx');
                $table->index(['customer_id', 'overseas_agent_id'], 'nf_emr_party_idx');
            });
        }

        if (! Schema::hasTable('nas_freights_export_money_receipt_items')) {
            Schema::create('nas_freights_export_money_receipt_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('receipt_id');
                $table->string('payment_type', 50);
                $table->unsignedBigInteger('bank_id')->nullable();
                $table->string('cheque_card_holder')->nullable();
                $table->string('cheque_card_no')->nullable();
                $table->decimal('amount', 15, 2)->default(0);
                $table->date('cheque_date')->nullable();
                $table->timestamps();

                $table->foreign('receipt_id', 'nf_emr_items_receipt_fk')->references('id')->on('nas_freights_export_money_receipts')->cascadeOnDelete();
                $table->foreign('bank_id', 'nf_emr_items_bank_fk')->references('id')->on('nas_freights_banks')->nullOnDelete();
            });
        }

        if (! Schema::hasTable('nas_freights_export_money_receipt_allocations')) {
            Schema::create('nas_freights_export_money_receipt_allocations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('receipt_id');
                $table->unsignedBigInteger('bill_id')->nullable();
                $table->unsignedBigInteger('booking_id')->nullable();
                $table->decimal('amount', 15, 2)->default(0);
                $table->decimal('ait_amount', 15, 2)->default(0);
                $table->decimal('vat_amount', 15, 2)->default(0);
                $table->decimal('settled_amount', 15, 2)->default(0);
                $table->decimal('excess_amount', 15, 2)->default(0);
                $table->boolean('is_settled')->default(false);
                $table->timestamps();

                // A collected bill or a booking with an advance cannot be removed under its receipt.
                $table->foreign('receipt_id', 'nf_emr_alloc_receipt_fk')->references('id')->on('nas_freights_export_money_receipts')->cascadeOnDelete();
                $table->foreign('bill_id', 'nf_emr_alloc_bill_fk')->references('id')->on('nas_freights_freight_export_booking_bills')->restrictOnDelete();
                $table->foreign('booking_id', 'nf_emr_alloc_booking_fk')->references('id')->on('nas_freights_freight_export_bookings')->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('nas_freights_export_money_receipt_allocations');
        Schema::dropIfExists('nas_freights_export_money_receipt_items');
        Schema::dropIfExists('nas_freights_export_money_receipts');
    }
};
