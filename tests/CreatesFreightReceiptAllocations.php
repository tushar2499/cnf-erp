<?php

namespace Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Freight bill and booking/job writes ask whether money receipts exist (context/plans/068). Tests that build
 * their tables by hand and do not collect money need only the table that question reads.
 */
trait CreatesFreightReceiptAllocations
{
    protected function createFreightReceiptAllocationTable(): void
    {
        Schema::create('nas_freights_freight_receipt_allocations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receipt_id')->nullable();
            $table->unsignedBigInteger('export_bill_id')->nullable();
            $table->unsignedBigInteger('import_bill_id')->nullable();
            $table->unsignedBigInteger('export_booking_id')->nullable();
            $table->unsignedBigInteger('import_booking_id')->nullable();
        });
    }
}
