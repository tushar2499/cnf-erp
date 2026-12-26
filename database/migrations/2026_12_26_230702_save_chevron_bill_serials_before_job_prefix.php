<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Keeps the bill numbers and serials as they are before the job type prefix is added (context/plans/078). */
return new class extends Migration
{
    private const TABLE = 'chevron_fix_078_serials';

    public function up(): void
    {
        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->unsignedBigInteger('bill_id')->primary();
            $table->string('bill_no')->nullable();
            $table->unsignedInteger('bill_serial');
            $table->string('bill_suffix', 20)->nullable();
            $table->string('new_bill_no')->nullable();
        });

        DB::table(self::TABLE)->insertUsing(
            ['bill_id', 'bill_no', 'bill_serial', 'bill_suffix'],
            DB::table('chevron_bills')->whereNotNull('bill_serial')->select(['id', 'bill_no', 'bill_serial', 'bill_suffix']),
        );
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
