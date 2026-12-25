<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Copies the export receipts of the shared tables into their own tables, keeping every id, so old links and
 * receipt numbers stay (context/plans/069). The shared rows are left as a backup.
 */
return new class extends Migration
{
    private const RECEIPT_COLUMNS = [
        'id', 'receipt_no', 'branch_id', 'receipt_date', 'receipt_type', 'party_type', 'customer_id', 'overseas_agent_id', 'party_name',
        'currency', 'exchange_rate', 'total_amount', 'description', 'created_by', 'updated_by', 'created_at', 'updated_at',
    ];

    private const ITEM_COLUMNS = [
        'id', 'receipt_id', 'payment_type', 'bank_id', 'cheque_card_holder', 'cheque_card_no', 'amount', 'cheque_date',
        'created_at', 'updated_at',
    ];

    private const ALLOCATION_COLUMNS = [
        'id', 'receipt_id', 'export_bill_id as bill_id', 'export_booking_id as booking_id', 'amount', 'ait_amount', 'vat_amount',
        'settled_amount', 'excess_amount', 'is_settled', 'created_at', 'updated_at',
    ];

    public function up(): void
    {
        DB::transaction(function () {
            $receiptIds = DB::table('nas_freights_freight_receipts')->where('direction', 'export')->pluck('id')->all();

            $this->copy(
                DB::table('nas_freights_freight_receipts')->whereIn('id', $receiptIds)->orderBy('id')->get(self::RECEIPT_COLUMNS),
                'nas_freights_export_money_receipts', 'total_amount',
            );
            $this->copy(
                DB::table('nas_freights_freight_receipt_items')->whereIn('receipt_id', $receiptIds)->orderBy('id')->get(self::ITEM_COLUMNS),
                'nas_freights_export_money_receipt_items', 'amount',
            );
            $this->copy(
                DB::table('nas_freights_freight_receipt_allocations')->whereIn('receipt_id', $receiptIds)->orderBy('id')->get(self::ALLOCATION_COLUMNS),
                'nas_freights_export_money_receipt_allocations', 'amount',
            );
        });
    }

    /** The copied rows go with their tables, when the table migration is rolled back. */
    public function down(): void {}

    /**
     * Inserts the rows that are not there yet, then checks that every source row arrived with its money.
     *
     * @param  Collection<int, object>  $rows
     */
    private function copy(Collection $rows, string $target, string $moneyColumn): void
    {
        $there = DB::table($target)->whereIn('id', $rows->pluck('id'))->pluck('id')->flip();

        foreach ($rows->reject(fn (object $row) => $there->has($row->id))->chunk(200) as $chunk) {
            DB::table($target)->insert($chunk->map(fn (object $row) => (array) $row)->values()->all());
        }

        $copied = DB::table($target)->whereIn('id', $rows->pluck('id'));
        $sum = round((float) $rows->sum($moneyColumn), 2);

        if ($copied->count() !== $rows->count() || round((float) $copied->sum($moneyColumn), 2) !== $sum) {
            throw new RuntimeException("Copy to {$target} does not match: {$rows->count()} rows and {$sum} expected.");
        }
    }
};
