<?php

namespace App\Services\Accounting\Sources\Chevron;

use App\Models\Chevron\ChevronMoneyReceipt;
use App\Services\Accounting\Sources\AccountingSource;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class MoneyReceiptSource extends AccountingSource
{
    public function key(): string
    {
        return ChevronMoneyReceipt::ACCOUNTING_SOURCE;
    }

    public function label(): string
    {
        return 'C&F Operation — Money Receipt';
    }

    public function companySlug(): string
    {
        return 'chevron-lines';
    }

    public function voucherType(): string
    {
        return 'receipt';
    }

    /**
     * A bill receipt collects against bills, an advance receipt is money kept for later,
     * and an "Advance Adjustment" row moves already received advance onto a bill (no cash).
     */
    public function components(): array
    {
        return [
            'received_bill'    => ['label' => 'Bill collection received', 'match' => 'chevron_account'],
            'received_advance' => ['label' => 'Advance received', 'match' => 'chevron_account'],
            'advance_adjust'   => ['label' => 'Advance adjusted against bills'],
        ];
    }

    public function entries(CarbonInterface $from, CarbonInterface $to): Collection
    {
        $receipts = DB::table('chevron_money_receipts')
            ->whereBetween('receipt_date', self::range($from, $to))
            ->orderBy('receipt_date')->orderBy('id')
            ->get();

        $items = DB::table('chevron_money_receipt_items')
            ->whereIn('receipt_id', $receipts->pluck('id'))
            ->get()
            ->groupBy('receipt_id');

        return $receipts->map(function ($mr) use ($items) {
            $entry = $this->entry($mr, (string) $mr->id, $mr->receipt_date, $mr->receipt_no, $mr->branch_id,
                'customer', $mr->party_id, $mr->party_name, "Received from {$mr->party_name} — MR {$mr->receipt_no}");

            $isAdvanceReceipt = $mr->receipt_type === ChevronMoneyReceipt::TYPE_ADVANCE;

            $groups = ($items[$mr->id] ?? collect())->groupBy(function ($item) use ($isAdvanceReceipt) {
                if ($item->payment_type === ChevronMoneyReceipt::ADVANCE_ADJUSTMENT) {
                    return 'advance_adjust|';
                }

                return ($isAdvanceReceipt ? 'received_advance' : 'received_bill').'|'.$item->account_id;
            });

            foreach ($groups as $key => $rows) {
                [$component, $accountId] = explode('|', $key, 2);
                $entry->addPart($component, $rows->sum('amount'), $accountId);
            }

            return $entry;
        });
    }
}
