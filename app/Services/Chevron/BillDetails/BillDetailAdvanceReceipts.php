<?php

namespace App\Services\Chevron\BillDetails;

use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronMoneyReceipt;
use Illuminate\Support\Facades\DB;

/**
 * The Advance receipts of the old bill files (context/plans/046, decision D16). A customer gave the money before the
 * bill, so the receipt is saved first, on the date of the bill, and the bill then uses it. The customer's balance is
 * the same at the end of that day.
 *
 * The files do not say where the money was received, so the payment row is held against the branch's "Cash In Hand"
 * account until it is reconciled.
 */
final class BillDetailAdvanceReceipts
{
    /** The customer gave the money to Chevron: a receipt is made and the bill uses it. */
    public const TYPE_ADVANCE = 'ADVANCE';

    /** The customer paid the customs duty itself: no money came in, so there is no receipt. */
    public const TYPE_DUTY = 'DUTY';

    private const DESCRIPTION = 'Advance from old bill file, bill ';

    /**
     * The receipts this import made for these bills before.
     *
     * @param  list<string>  $billNos
     * @return array<string, string> Receipt number by upper case bill number.
     */
    public function existing(array $billNos): array
    {
        $descriptions = array_map(fn (string $billNo) => self::DESCRIPTION.$billNo, $billNos);

        return DB::table('chevron_money_receipts')
            ->where('receipt_type', ChevronMoneyReceipt::TYPE_ADVANCE)
            ->whereIn('description', $descriptions)
            ->pluck('receipt_no', 'description')
            ->mapWithKeys(fn ($receiptNo, $description) => [strtoupper(substr((string) $description, strlen(self::DESCRIPTION))) => (string) $receiptNo])
            ->all();
    }

    /**
     * Locks the customers, in the order the bill and receipt forms lock them. It must be the first read of the
     * transaction, before the bills, or two users could wait for each other.
     *
     * @param  list<int>  $customerIds
     */
    public function lockCustomers(array $customerIds): void
    {
        $ids = array_values(array_unique($customerIds));
        sort($ids);

        if ($ids !== []) {
            ChevronCustomer::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get(['id']);
        }
    }

    /**
     * Saves the receipt of one bill, linked to the bill's job.
     */
    public function create(string $billNo, string $billDate, int $branchId, int $customerId, int $jobId, float $amount): ChevronMoneyReceipt
    {
        $receipt = (new ChevronMoneyReceipt)->saveWithAudit([
            'receipt_no'     => ChevronMoneyReceipt::generateReceiptNo(),
            'branch_id'      => $branchId,
            'receipt_date'   => $billDate,
            'receipt_type'   => ChevronMoneyReceipt::TYPE_ADVANCE,
            'party_id'       => $customerId,
            'party_name'     => (string) ChevronCustomer::query()->whereKey($customerId)->value('name'),
            'pay_type'       => ChevronMoneyReceipt::OPENING_ADVANCE,
            'payable_amount' => 0,
            'total_amount'   => $amount,
            'description'    => self::DESCRIPTION.$billNo,
            'status'         => 'Active',
        ]);

        $receipt->items()->create([
            'payment_type' => ChevronMoneyReceipt::OPENING_ADVANCE,
            'fund_id'      => ChevronMoneyReceipt::openingAdvanceFundId($branchId),
            'amount'       => $amount,
        ]);
        $receipt->allocations()->create(['bill_id' => null, 'job_id' => $jobId, 'amount' => $amount]);

        return $receipt;
    }

    /**
     * The stored balance of the customers, worked out again from their receipts and bills.
     *
     * @param  list<int>  $customerIds
     */
    public function refreshBalances(array $customerIds): void
    {
        foreach (array_unique($customerIds) as $customerId) {
            ChevronCustomer::refreshAdvanceBalance($customerId);
        }
    }

    /**
     * The status the bill form gives a bill that uses an advance.
     */
    public static function billStatus(float $advanceUsed, float $due): string
    {
        return match (true) {
            $advanceUsed <= 0 => 'Active',
            $due <= 0         => 'Approved',
            default           => 'Submitted',
        };
    }
}
