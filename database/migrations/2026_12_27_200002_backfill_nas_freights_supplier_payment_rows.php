<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Old supplier payments hold one mode, one amount and one bill on the payment itself. This copies them into
 * the payment and bill rows (context/plans/083). Payments that already have a payment row are left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $payments = DB::table('nas_freights_supplier_payments')
                ->whereNotIn('id', DB::table('nas_freights_supplier_payment_items')->select('payment_id'))
                ->orderBy('payment_date')->orderBy('id')
                ->get();

            $this->paymentRows($payments);
            $this->billRows($payments->whereNotNull('bill_id'));
        });
    }

    /** The old columns are never changed, so there is nothing to put back. */
    public function down(): void {}

    private function paymentRows(iterable $payments): void
    {
        foreach ($payments as $payment) {
            DB::table('nas_freights_supplier_payment_items')->insert([
                'payment_id'     => $payment->id,
                'payment_type'   => $payment->payment_mode ?: 'Cash',
                'cheque_card_no' => $payment->reference_no,
                'amount'         => $payment->amount_paid,
                'created_at'     => $payment->created_at,
                'updated_at'     => $payment->updated_at,
            ]);
        }
    }

    private function billRows(iterable $payments): void
    {
        foreach (collect($payments)->groupBy('bill_id') as $billId => $billPayments) {
            $bill = DB::table('nas_freights_supplier_bills')->where('id', $billId)->first();

            if (! $bill) {
                continue;
            }

            $balance = round((float) $bill->total_amount - (float) $bill->received_amount, 2);
            $last = $billPayments->last();

            foreach ($billPayments as $payment) {
                $paid = round((float) $payment->amount_paid, 2);
                $used = min($paid, max($balance, 0));
                $balance = round($balance - $used, 2);
                // The old screen marked a bill Paid on any amount. It stays Paid: the rest was settled.
                $settled = $payment->id === $last->id && $bill->status === 'Paid' ? max($balance, 0) : 0;

                DB::table('nas_freights_supplier_payment_allocations')->insert([
                    'payment_id'     => $payment->id,
                    'bill_id'        => $billId,
                    'amount'         => $paid,
                    'excess_amount'  => round($paid - $used, 2),
                    'settled_amount' => $settled,
                    'is_settled'     => $settled > 0,
                    'created_at'     => $payment->created_at,
                    'updated_at'     => $payment->updated_at,
                ]);
            }

            $sums = DB::table('nas_freights_supplier_payment_allocations')->where('bill_id', $billId)
                ->selectRaw('SUM(amount) as paid, SUM(settled_amount) as settled, SUM(excess_amount) as excess')
                ->first();

            $covered = round((float) $sums->paid + (float) $sums->settled - (float) $sums->excess, 2);
            $status = $bill->status;

            if (in_array($status, ['Approved', 'Paid'], true)) {
                $status = $covered > 0 && round((float) $bill->total_amount - $covered, 2) <= 0 ? 'Paid' : 'Approved';
            }

            DB::table('nas_freights_supplier_bills')->where('id', $billId)->update([
                'received_amount' => $sums->paid,
                'settled_amount'  => $sums->settled,
                'excess_amount'   => $sums->excess,
                'status'          => $status,
            ]);
        }
    }
};
