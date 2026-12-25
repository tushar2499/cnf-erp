<?php

namespace App\Services\Accounting\Sources\NasFreights;

use App\Services\Accounting\Sources\AccountingSource;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class MoneyReceiptSource extends AccountingSource
{
    public function key(): string
    {
        return 'freights.money_receipt';
    }

    public function label(): string
    {
        return 'Local Logistics — Money Receipt';
    }

    public function companySlug(): string
    {
        return 'nas-freights';
    }

    public function voucherType(): string
    {
        return 'receipt';
    }

    public function components(): array
    {
        return [
            'received' => ['label' => 'Amount received', 'match' => 'freights_payment_mode'],
        ];
    }

    public function entries(CarbonInterface $from, CarbonInterface $to): Collection
    {
        $receipts = DB::table('nas_freights_transport_money_receipts')
            ->whereBetween('receipt_date', self::range($from, $to))
            ->orderBy('receipt_date')->orderBy('id')
            ->get();

        // Money rows only: an advance adjustment uses money that was posted when it came in.
        $payments = DB::table('nas_freights_transport_money_receipt_items')
            ->whereIn('receipt_id', $receipts->pluck('id'))
            ->where('payment_type', '!=', 'Advance Adjustment')
            ->orderBy('id')
            ->get()
            ->groupBy('receipt_id');

        $billNos = DB::table('nas_freights_transport_money_receipt_allocations as allocation')
            ->join('nas_freights_customer_bills as bill', 'bill.id', '=', 'allocation.bill_id')
            ->whereIn('allocation.receipt_id', $receipts->pluck('id'))
            ->orderBy('allocation.id')
            ->get(['allocation.receipt_id', 'bill.bill_no'])
            ->groupBy('receipt_id');

        return $receipts->map(function (object $receipt) use ($payments, $billNos) {
            $rows = $payments->get($receipt->id, collect());
            $against = $billNos->has($receipt->id) ? 'against bill '.$billNos[$receipt->id]->pluck('bill_no')->implode(', ') : 'as advance';
            $narration = "Received from {$receipt->party_name} {$against} (".$rows->pluck('payment_type')->unique()->implode(', ').')';

            $entry = $this->entry($receipt, (string) $receipt->id, $receipt->receipt_date, $receipt->receipt_no, $receipt->branch_id,
                'customer', $receipt->customer_id, $receipt->party_name, $narration);

            foreach ($rows as $row) {
                $entry->addPart('received', $row->amount, $row->payment_type);
            }

            return $entry;
        });
    }
}
