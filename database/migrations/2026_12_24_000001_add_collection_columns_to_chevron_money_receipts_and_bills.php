<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const ALLOCATION_COLUMNS = ['ait_amount', 'vat_amount', 'settled_amount', 'excess_amount'];

    private const BILL_COLUMNS = ['received_ait', 'received_vat', 'settled_amount', 'excess_amount'];

    public function up(): void
    {
        Schema::table('chevron_money_receipt_allocations', function (Blueprint $table) {
            foreach (self::ALLOCATION_COLUMNS as $column) {
                $table->decimal($column, 15, 2)->default(0);
            }
            $table->boolean('is_settled')->default(false);
        });

        Schema::table('chevron_bills', function (Blueprint $table) {
            foreach (self::BILL_COLUMNS as $column) {
                $table->decimal($column, 15, 2)->default(0);
            }
        });
    }

    public function down(): void
    {
        Schema::table('chevron_money_receipt_allocations', function (Blueprint $table) {
            $table->dropColumn([...self::ALLOCATION_COLUMNS, 'is_settled']);
        });

        Schema::table('chevron_bills', function (Blueprint $table) {
            $table->dropColumn(self::BILL_COLUMNS);
        });
    }
};
