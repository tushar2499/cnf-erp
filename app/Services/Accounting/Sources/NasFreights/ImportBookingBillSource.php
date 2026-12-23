<?php

namespace App\Services\Accounting\Sources\NasFreights;

use App\Services\Accounting\Sources\AccountingSource;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Freight import booking / job bills to the customer (BDT values).
 */
class ImportBookingBillSource extends AccountingSource
{
    public function key(): string
    {
        return 'freights.import_bill';
    }

    public function label(): string
    {
        return 'Freight Import — Bill';
    }

    public function companySlug(): string
    {
        return 'nas-freights';
    }

    public function components(): array
    {
        return [
            'charges' => ['label' => 'Bill charges (BDT)'],
            'vat'     => ['label' => 'VAT (BDT)'],
        ];
    }

    public function entries(CarbonInterface $from, CarbonInterface $to): Collection
    {
        return DB::table('nas_freights_freight_import_booking_bills as b')
            ->join('nas_freights_freight_bookings as fb', 'fb.id', '=', 'b.freight_booking_id')
            ->leftJoin('nas_freights_customers as c', 'c.id', '=', 'fb.customer_id')
            ->whereBetween('b.bill_date', self::range($from, $to))
            ->orderBy('b.bill_date')->orderBy('b.id')
            ->get(['b.*', 'fb.freight_booking_no', 'fb.customer_id', 'c.name as customer_name'])
            ->map(fn ($bill) => $this->entry($bill, (string) $bill->id, $bill->bill_date, $bill->bill_no, $bill->branch_id,
                'customer', $bill->customer_id, $bill->customer_name,
                "Import bill {$bill->bill_no} — job {$bill->freight_booking_no}".($bill->customer_name ? " — {$bill->customer_name}" : ''))
                ->addPart('charges', $bill->total_bdt_amount)
                ->addPart('vat', $bill->vat_amount_bdt));
    }
}
