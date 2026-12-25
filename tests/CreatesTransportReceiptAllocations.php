<?php

namespace Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Transport customer bill and booking writes ask whether money receipts exist (context/plans/069). Tests that
 * build their tables by hand and do not collect money need only the table that question reads.
 */
trait CreatesTransportReceiptAllocations
{
    protected function createTransportReceiptAllocationTable(): void
    {
        Schema::create('nas_freights_transport_money_receipt_allocations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receipt_id')->nullable();
            $table->unsignedBigInteger('bill_id')->nullable();
            $table->unsignedBigInteger('booking_id')->nullable();
        });
    }
}
