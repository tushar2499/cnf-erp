<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const BILL_COLUMNS = ['received_amount', 'received_ait', 'received_vat', 'settled_amount', 'excess_amount'];

    public function up(): void
    {
        if (! Schema::hasTable('nas_freights_transport_money_receipts')) {
            Schema::create('nas_freights_transport_money_receipts', function (Blueprint $table) {
                $table->id();
                $table->string('receipt_no', 20)->unique('nf_tmr_receipt_no_unique');
                $table->unsignedBigInteger('branch_id');
                $table->date('receipt_date');
                $table->string('receipt_type', 10);
                $table->unsignedBigInteger('customer_id')->nullable();
                $table->string('party_name');
                $table->string('hard_copy_no')->nullable();
                $table->decimal('total_amount', 15, 2)->default(0);
                $table->text('description')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->index(['branch_id', 'receipt_date'], 'nf_tmr_list_idx');
                $table->index(['customer_id'], 'nf_tmr_party_idx');
            });
        }

        if (! Schema::hasTable('nas_freights_transport_money_receipt_items')) {
            Schema::create('nas_freights_transport_money_receipt_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('receipt_id');
                $table->string('payment_type', 50);
                $table->unsignedBigInteger('bank_id')->nullable();
                $table->string('cheque_card_holder')->nullable();
                $table->string('cheque_card_no')->nullable();
                $table->decimal('amount', 15, 2)->default(0);
                $table->date('cheque_date')->nullable();
                $table->timestamps();

                $table->foreign('receipt_id', 'nf_tmr_items_receipt_fk')->references('id')->on('nas_freights_transport_money_receipts')->cascadeOnDelete();
                $table->foreign('bank_id', 'nf_tmr_items_bank_fk')->references('id')->on('nas_freights_banks')->nullOnDelete();
            });
        }

        if (! Schema::hasTable('nas_freights_transport_money_receipt_allocations')) {
            Schema::create('nas_freights_transport_money_receipt_allocations', function (Blueprint $table) {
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
                $table->foreign('receipt_id', 'nf_tmr_alloc_receipt_fk')->references('id')->on('nas_freights_transport_money_receipts')->cascadeOnDelete();
                $table->foreign('bill_id', 'nf_tmr_alloc_bill_fk')->references('id')->on('nas_freights_customer_bills')->restrictOnDelete();
                $table->foreign('booking_id', 'nf_tmr_alloc_booking_fk')->references('id')->on('nas_freights_bookings')->restrictOnDelete();
            });
        }

        Schema::table('nas_freights_customer_bills', function (Blueprint $table) {
            foreach (self::BILL_COLUMNS as $column) {
                if (! Schema::hasColumn('nas_freights_customer_bills', $column)) {
                    $table->decimal($column, 15, 2)->default(0);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('nas_freights_customer_bills', function (Blueprint $table) {
            $table->dropColumn(self::BILL_COLUMNS);
        });

        Schema::dropIfExists('nas_freights_transport_money_receipt_allocations');
        Schema::dropIfExists('nas_freights_transport_money_receipt_items');
        Schema::dropIfExists('nas_freights_transport_money_receipts');
    }
};
