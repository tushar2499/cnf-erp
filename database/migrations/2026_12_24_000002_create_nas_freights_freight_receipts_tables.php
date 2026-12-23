<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const BILL_TABLES = ['nas_freights_freight_export_booking_bills', 'nas_freights_freight_import_booking_bills'];

    private const BILL_COLUMNS = ['received_amount', 'received_ait', 'received_vat', 'settled_amount', 'excess_amount'];

    public function up(): void
    {
        Schema::create('nas_freights_freight_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('direction', 10);
            $table->string('receipt_no', 20)->unique();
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

            $table->index(['direction', 'branch_id', 'receipt_date'], 'nf_fr_list_idx');
            $table->index(['customer_id', 'overseas_agent_id'], 'nf_fr_party_idx');
        });

        Schema::create('nas_freights_freight_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receipt_id');
            $table->string('payment_type', 50);
            $table->unsignedBigInteger('bank_id')->nullable();
            $table->string('cheque_card_holder')->nullable();
            $table->string('cheque_card_no', 100)->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->date('cheque_date')->nullable();
            $table->timestamps();

            $table->foreign('receipt_id', 'nf_fr_items_receipt_fk')->references('id')->on('nas_freights_freight_receipts')->cascadeOnDelete();
            $table->foreign('bank_id', 'nf_fr_items_bank_fk')->references('id')->on('nas_freights_banks')->nullOnDelete();
        });

        Schema::create('nas_freights_freight_receipt_allocations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receipt_id');
            $table->unsignedBigInteger('export_bill_id')->nullable();
            $table->unsignedBigInteger('import_bill_id')->nullable();
            $table->unsignedBigInteger('export_booking_id')->nullable();
            $table->unsignedBigInteger('import_booking_id')->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->decimal('ait_amount', 15, 2)->default(0);
            $table->decimal('vat_amount', 15, 2)->default(0);
            $table->decimal('settled_amount', 15, 2)->default(0);
            $table->decimal('excess_amount', 15, 2)->default(0);
            $table->boolean('is_settled')->default(false);
            $table->timestamps();

            // A collected bill or a booking with an advance cannot be removed under its receipt.
            $table->foreign('receipt_id', 'nf_fr_alloc_receipt_fk')->references('id')->on('nas_freights_freight_receipts')->cascadeOnDelete();
            $table->foreign('export_bill_id', 'nf_fr_alloc_ebill_fk')->references('id')->on('nas_freights_freight_export_booking_bills')->restrictOnDelete();
            $table->foreign('import_bill_id', 'nf_fr_alloc_ibill_fk')->references('id')->on('nas_freights_freight_import_booking_bills')->restrictOnDelete();
            $table->foreign('export_booking_id', 'nf_fr_alloc_ebook_fk')->references('id')->on('nas_freights_freight_export_bookings')->restrictOnDelete();
            $table->foreign('import_booking_id', 'nf_fr_alloc_ibook_fk')->references('id')->on('nas_freights_freight_bookings')->restrictOnDelete();
        });

        foreach (self::BILL_TABLES as $billTable) {
            Schema::table($billTable, function (Blueprint $table) {
                foreach (self::BILL_COLUMNS as $column) {
                    $table->decimal($column, 15, 2)->default(0);
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::BILL_TABLES as $billTable) {
            Schema::table($billTable, function (Blueprint $table) {
                $table->dropColumn(self::BILL_COLUMNS);
            });
        }

        Schema::dropIfExists('nas_freights_freight_receipt_allocations');
        Schema::dropIfExists('nas_freights_freight_receipt_items');
        Schema::dropIfExists('nas_freights_freight_receipts');
    }
};
