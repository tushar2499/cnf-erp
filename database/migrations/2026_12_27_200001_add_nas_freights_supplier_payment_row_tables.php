<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Supplier payments take many payment rows and many bills, like transport money receipts (context/plans/083).
 */
return new class extends Migration
{
    private const BILL_COLUMNS = ['received_amount', 'received_ait', 'received_vat', 'settled_amount', 'excess_amount'];

    private const PAYMENT_COLUMNS = ['payment_for', 'supplier_mr_no', 'supplier_mr_date'];

    public function up(): void
    {
        Schema::table('nas_freights_supplier_payments', function (Blueprint $table) {
            if (! Schema::hasColumn('nas_freights_supplier_payments', 'payment_for')) {
                $table->string('payment_for', 10)->default('Bill');
            }
            if (! Schema::hasColumn('nas_freights_supplier_payments', 'supplier_mr_no')) {
                $table->string('supplier_mr_no', 100)->nullable();
            }
            if (! Schema::hasColumn('nas_freights_supplier_payments', 'supplier_mr_date')) {
                $table->date('supplier_mr_date')->nullable();
            }
        });

        if (! Schema::hasTable('nas_freights_supplier_payment_items')) {
            Schema::create('nas_freights_supplier_payment_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('payment_id');
                $table->string('payment_type', 50);
                $table->foreignId('fund_id')->nullable()->constrained('acc_funds', indexName: 'nf_sp_items_fund_fk')->restrictOnDelete();
                $table->string('cheque_card_holder')->nullable();
                $table->string('cheque_card_no')->nullable();
                $table->decimal('amount', 15, 2)->default(0);
                $table->date('cheque_date')->nullable();
                $table->timestamps();

                $table->foreign('payment_id', 'nf_sp_items_payment_fk')->references('id')->on('nas_freights_supplier_payments')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('nas_freights_supplier_payment_allocations')) {
            Schema::create('nas_freights_supplier_payment_allocations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('payment_id');
                $table->unsignedBigInteger('bill_id')->nullable();
                $table->unsignedBigInteger('booking_id')->nullable();
                $table->decimal('amount', 15, 2)->default(0);
                $table->decimal('ait_amount', 15, 2)->default(0);
                $table->decimal('vat_amount', 15, 2)->default(0);
                $table->decimal('settled_amount', 15, 2)->default(0);
                $table->decimal('excess_amount', 15, 2)->default(0);
                $table->boolean('is_settled')->default(false);
                $table->timestamps();

                // A paid bill or a booking with an advance cannot be removed under its payment.
                $table->foreign('payment_id', 'nf_sp_alloc_payment_fk')->references('id')->on('nas_freights_supplier_payments')->cascadeOnDelete();
                $table->foreign('bill_id', 'nf_sp_alloc_bill_fk')->references('id')->on('nas_freights_supplier_bills')->restrictOnDelete();
                $table->foreign('booking_id', 'nf_sp_alloc_booking_fk')->references('id')->on('nas_freights_bookings')->restrictOnDelete();
            });
        }

        Schema::table('nas_freights_supplier_bills', function (Blueprint $table) {
            foreach (self::BILL_COLUMNS as $column) {
                if (! Schema::hasColumn('nas_freights_supplier_bills', $column)) {
                    $table->decimal($column, 15, 2)->default(0);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('nas_freights_supplier_bills', function (Blueprint $table) {
            $table->dropColumn(self::BILL_COLUMNS);
        });

        Schema::dropIfExists('nas_freights_supplier_payment_allocations');
        Schema::dropIfExists('nas_freights_supplier_payment_items');

        Schema::table('nas_freights_supplier_payments', function (Blueprint $table) {
            $table->dropColumn(self::PAYMENT_COLUMNS);
        });
    }
};
