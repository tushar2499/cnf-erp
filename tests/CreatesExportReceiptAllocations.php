<?php

namespace Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Freight export bill and booking/job writes ask whether money receipts exist (context/plans/069). Tests that
 * build their tables by hand and do not collect money need only the table that question reads.
 */
trait CreatesExportReceiptAllocations
{
    protected function createExportReceiptAllocationTable(): void
    {
        Schema::create('nas_freights_export_money_receipt_allocations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receipt_id')->nullable();
            $table->unsignedBigInteger('bill_id')->nullable();
            $table->unsignedBigInteger('booking_id')->nullable();
        });
    }
}
