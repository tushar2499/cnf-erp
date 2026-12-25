<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Copies the receipts of the old transport screen into the transport receipt tables, keeping their numbers,
 * and fills what each bill has collected (context/plans/069). The old table stays. A receipt number that is
 * already there is skipped, so a second run adds nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $billIds = [];

            foreach (DB::table('nas_freights_money_receipts')->orderBy('id')->get() as $old) {
                if (DB::table('nas_freights_transport_money_receipts')->where('receipt_no', $old->receipt_no)->exists()) {
                    continue;
                }

                $bill = $old->bill_id ? DB::table('nas_freights_customer_bills')->where('id', $old->bill_id)->first() : null;
                $amount = round((float) $old->amount_received, 2);
                $stamps = ['created_at' => $old->created_at, 'updated_at' => $old->updated_at];
                $lostBill = $bill ? null : 'Old bill '.($old->bill_no ?: 'unknown');

                // The id stays: posted accounting vouchers name a receipt by it.
                $receiptId = DB::table('nas_freights_transport_money_receipts')->insertGetId([
                    'id'            => $old->id,
                    'receipt_no'    => $old->receipt_no,
                    // 1 is the main branch, the one the old imports wrote.
                    'branch_id'     => $old->branch_id ?? $bill?->branch_id ?? 1,
                    'receipt_date'  => $old->receipt_date,
                    'receipt_type'  => 'Bill',
                    'customer_id'   => $old->customer_id,
                    'party_name'    => $old->customer_name ?: '—',
                    'hard_copy_no'  => $old->hard_copy_no,
                    'total_amount'  => $amount,
                    'description'   => implode(' — ', array_filter([$old->note, $lostBill])) ?: null,
                    'created_by'    => $old->created_by,
                    'updated_by'    => $old->updated_by,
                ] + $stamps);

                if ($amount > 0) {
                    DB::table('nas_freights_transport_money_receipt_items')->insert([
                        'receipt_id'     => $receiptId,
                        'payment_type'   => $old->payment_mode === 'Online' ? 'Mobile Banking' : $old->payment_mode,
                        'cheque_card_no' => $old->reference_no,
                        'amount'         => $amount,
                    ] + $stamps);
                }

                if ($bill) {
                    $covered = (float) DB::table('nas_freights_transport_money_receipt_allocations')->where('bill_id', $bill->id)
                        ->sum(DB::raw('amount - excess_amount'));
                    $balance = max(0, round((float) $bill->total_amount - $covered, 2));

                    DB::table('nas_freights_transport_money_receipt_allocations')->insert([
                        'receipt_id'    => $receiptId,
                        'bill_id'       => $bill->id,
                        'amount'        => $amount,
                        'excess_amount' => max(0, round($amount - $balance, 2)),
                    ] + $stamps);

                    $billIds[$bill->id] = (float) $bill->total_amount;
                }
            }

            foreach ($billIds as $billId => $total) {
                $sums = DB::table('nas_freights_transport_money_receipt_allocations')->where('bill_id', $billId)
                    ->selectRaw('SUM(amount) as received, SUM(excess_amount) as excess')->first();
                $received = round((float) $sums->received, 2);
                $excess = round((float) $sums->excess, 2);

                DB::table('nas_freights_customer_bills')->where('id', $billId)->update([
                    'received_amount' => $received,
                    'excess_amount'   => $excess,
                    // The old screen called any payment "Paid": a bill that is still short goes back to Confirmed.
                    'status'          => round($total - ($received - $excess), 2) <= 0 ? 'Paid' : 'Approved',
                ]);
            }
        });
    }

    /** The copied rows go with their tables; the old table was never changed. */
    public function down(): void {}
};
