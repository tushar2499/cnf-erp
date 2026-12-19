<?php

namespace App\Services\Chevron\BillDetails;

use Illuminate\Support\Facades\DB;

/**
 * The statement bills of some customers, by year and serial, for the matcher.
 */
final class BillDetailBillIndex
{
    /**
     * The names of the customers that match the patterns, with or without bills.
     *
     * @param  list<string>  $namePatterns
     * @return list<string>
     */
    public function customerNames(array $namePatterns): array
    {
        return DB::table('chevron_customers')
            ->where(function ($query) use ($namePatterns) {
                foreach ($namePatterns as $pattern) {
                    $query->orWhere('name', 'like', $pattern);
                }
            })
            ->orderBy('id')
            ->pluck('name')
            ->map(fn ($name) => (string) $name)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Customers whose name starts like one of the patterns (SQL `like`, for example `ARISTO%`).
     *
     * @param  list<string>  $namePatterns
     * @return array<string, list<BillDetailBillCandidate>> By `year|serial`.
     */
    public function forCustomerNames(array $namePatterns): array
    {
        $customers = DB::table('chevron_customers')
            ->where(function ($query) use ($namePatterns) {
                foreach ($namePatterns as $pattern) {
                    $query->orWhere('name', 'like', $pattern);
                }
            })
            ->pluck('name', 'id');

        if ($customers->isEmpty()) {
            return [];
        }

        $bills = DB::table('chevron_bills')
            ->whereIn('customer_id', $customers->keys()->all())
            ->selectRaw('id, COALESCE(statement_bill_no, bill_no) as bill_no, bill_type,net_payable, advance_amount, customer_id, exists (select 1 from chevron_bill_items where chevron_bill_items.bill_id = chevron_bills.id) as has_items')
            ->orderBy('id')
            ->get();

        $index = [];
        foreach ($bills as $bill) {
            if (! preg_match('#^(\d{4})/0*(\d+)#', (string) $bill->bill_no, $parts)) {
                continue;
            }

            $index[$parts[1].'|'.$parts[2]][] = new BillDetailBillCandidate(
                id: (int) $bill->id,
                billNo: (string) $bill->bill_no,
                billType: (string) $bill->bill_type,
                // A bill filled by the import uses its advance, so its net payable is above the statement amount.
                net: round((float) $bill->net_payable - (float) $bill->advance_amount, 2),
                hasItems: (bool) $bill->has_items,
                customer: (string) $customers[$bill->customer_id],
            );
        }

        return $index;
    }
}
