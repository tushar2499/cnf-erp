<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nas_freights_freight_import_booking_bills', function (Blueprint $table) {
            $table->id();
            $table->string('bill_no')->unique();
            $table->unsignedBigInteger('freight_booking_id');
            $table->unsignedBigInteger('branch_id');
            $table->string('bill_prefix_ref', 100)->nullable();
            $table->string('bill_prefix_job', 100)->nullable();
            $table->date('bill_date');
            $table->string('attention', 150)->nullable();
            $table->string('designation', 150)->nullable();
            $table->foreignId('bank_id')->nullable()->constrained('nas_freights_banks')->nullOnDelete();
            $table->string('currency', 10)->default('BDT');
            $table->decimal('exchange_rate', 12, 4)->default(1);
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->decimal('total_bdt_amount', 15, 2)->default(0);
            $table->string('vat_title')->nullable();
            $table->decimal('vat_amount', 15, 2)->default(0);
            $table->decimal('vat_amount_bdt', 15, 2)->default(0);
            $table->string('status')->default('Draft');
            $table->text('remarks')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'bill_date'], 'nf_fib_bills_branch_date_idx');
            $table->foreign('freight_booking_id', 'nf_fib_bills_booking_fk')
                ->references('id')
                ->on('nas_freights_freight_bookings')
                ->cascadeOnDelete();
        });

        Schema::create('nas_freights_freight_import_booking_bill_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('bill_id');
            $table->string('name');
            $table->string('note', 500)->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->decimal('amount_bdt', 15, 2)->default(0);
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->foreign('bill_id', 'nf_fib_bill_items_bill_fk')
                ->references('id')
                ->on('nas_freights_freight_import_booking_bills')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nas_freights_freight_import_booking_bill_items');
        Schema::dropIfExists('nas_freights_freight_import_booking_bills');
    }
};
