<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Keeps the job values every bill holds before the columns are removed (context/plans/131). Only the rollback of the
 * next two migrations reads this table.
 */
return new class extends Migration
{
    private const TABLE = 'chevron_fix_131';

    private const COLUMNS = [
        'delivery_date', 'goods_description', 'mate_code', 'po_no', 'quantity', 'quantity_unit', 'gross_weight',
        'gross_weight_unit', 'lc_no', 'lc_ref', 'be_no', 'be_date', 'invoice_no', 'invoice_ref', 'invoice_date',
        'bl_no', 'bl_ref', 'bl_date', 'assessable_value', 'invoice_value_bdt', 'invoice_value', 'currency_type',
        'currency_rate',
    ];

    public function up(): void
    {
        // A table without its migration record is a half finished run: nothing was changed after it.
        Schema::dropIfExists(self::TABLE);
        Schema::create(self::TABLE, function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10);
            $table->unsignedBigInteger('record_id');
            $table->longText('payload');
            $table->unique(['kind', 'record_id']);
        });

        // The columns are gone already, on a database changed before this migration was recorded.
        if (! Schema::hasColumns('chevron_bills', self::COLUMNS)) {
            return;
        }

        DB::table('chevron_bills')->select(['id', ...self::COLUMNS])->chunkById(500, function (Collection $bills): void {
            DB::table(self::TABLE)->insert($bills->map(fn (object $bill): array => [
                'kind'      => 'bill',
                'record_id' => $bill->id,
                'payload'   => json_encode(array_diff_key((array) $bill, ['id' => null]), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ])->all());
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
