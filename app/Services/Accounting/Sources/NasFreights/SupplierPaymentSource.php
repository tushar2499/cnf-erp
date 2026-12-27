<?php

namespace App\Services\Accounting\Sources\NasFreights;

use App\Services\Accounting\Sources\AccountingSource;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SupplierPaymentSource extends AccountingSource
{
    public function key(): string
    {
        return 'freights.supplier_payment';
    }

    public function label(): string
    {
        return 'Local Logistics — Supplier Payment';
    }

    public function companySlug(): string
    {
        return 'nas-freights';
    }

    public function voucherType(): string
    {
        return 'payment';
    }

    public function components(): array
    {
        return [
            'paid' => ['label' => 'Amount paid', 'match' => 'freights_payment_mode'],
        ];
    }

    public function entries(CarbonInterface $from, CarbonInterface $to): Collection
    {
        $payments = DB::table('nas_freights_supplier_payments')
            ->whereBetween('payment_date', self::range($from, $to))
            ->orderBy('payment_date')->orderBy('id')
            ->get();

        // Money rows only: an advance adjustment uses money that was posted when it went out.
        $rows = DB::table('nas_freights_supplier_payment_items')
            ->whereIn('payment_id', $payments->pluck('id'))
            ->where('payment_type', '!=', 'Advance Adjustment')
            ->orderBy('id')
            ->get()
            ->groupBy('payment_id');

        $billNos = DB::table('nas_freights_supplier_payment_allocations as allocation')
            ->join('nas_freights_supplier_bills as bill', 'bill.id', '=', 'allocation.bill_id')
            ->whereIn('allocation.payment_id', $payments->pluck('id'))
            ->orderBy('allocation.id')
            ->get(['allocation.payment_id', 'bill.pay_order_no'])
            ->groupBy('payment_id');

        return $payments->map(function (object $payment) use ($rows, $billNos) {
            $money = $rows->get($payment->id, collect());
            $against = match (true) {
                $billNos->has($payment->id)         => 'against bill '.$billNos[$payment->id]->pluck('pay_order_no')->implode(', '),
                $payment->payment_for === 'Advance' => 'as advance',
                default                             => 'for supplier dues',
            };
            $narration = "Paid to {$payment->supplier_name} {$against} (".$money->pluck('payment_type')->unique()->implode(', ').')';

            $entry = $this->entry($payment, (string) $payment->id, $payment->payment_date, $payment->payment_no, $payment->branch_id,
                'supplier', $payment->supplier_id, $payment->supplier_name, $narration);

            foreach ($money as $row) {
                $entry->addPart('paid', $row->amount, $row->payment_type);
            }

            return $entry;
        });
    }
}
