<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Keeps the values the next migrations change (context/plans/048), so that each of them can be undone: the prefix of
 * every customer, and the number, serial and customer of every bill.
 */
return new class extends Migration
{
    private const TABLE = 'chevron_fix_048';

    public function up(): void
    {
        // A table without its migration record is a half finished run: nothing was changed after it.
        Schema::dropIfExists(self::TABLE);

        Schema::create(self::TABLE, function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10);
            $table->unsignedBigInteger('record_id');
            $table->string('prefix', 20)->nullable();
            $table->string('bill_no')->nullable();
            $table->unsignedInteger('bill_serial')->nullable();
            $table->string('old_bill_no')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();

            $table->unique(['kind', 'record_id']);
        });

        DB::table(self::TABLE)->insertUsing(
            ['kind', 'record_id', 'prefix'],
            DB::table('chevron_customers')->selectRaw("'customer', id, prefix"),
        );

        DB::table(self::TABLE)->insertUsing(
            ['kind', 'record_id', 'bill_no', 'bill_serial', 'old_bill_no', 'customer_id'],
            DB::table('chevron_bills')->selectRaw("'bill', id, bill_no, bill_serial, old_bill_no, customer_id"),
        );
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
