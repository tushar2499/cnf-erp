<?php

namespace App\Services\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccFund;
use App\Models\Accounting\AccPartyControlHead;
use App\Models\Accounting\AccVoucher;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronMoneyRefund;
use App\Models\Company;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Posts one money refund from the refund list, the reverse of an advance receipt: debit the customer's
 * "Advance Receipts Against Sales" ledger, credit the own ledger of each Cash or Bank account the money left.
 * The posted voucher locks the refund.
 */
class MoneyRefundVoucherService extends LedgerHeadVoucherService
{
    /**
     * What posting the refund would create. "problems" is empty only when it can be posted. Creates nothing.
     *
     * @return array{problems: list<string>, lines: list<array<string, mixed>>}
     */
    public function preview(ChevronMoneyRefund $refund): array
    {
        if ($refund->postedVoucher) {
            return $this->refused(["This refund is already posted as {$refund->postedVoucher->voucher_no}."]);
        }

        $company = $this->company();
        $problems = [];
        $customerLedger = $this->customerLedger($company, $refund, $problems);
        $credits = [];

        if ($refund->items->isEmpty()) {
            $problems[] = 'This refund has no payment line. Edit it and add one.';
        }

        // One credit per account, however many lines paid from it.
        foreach ($refund->items->groupBy('fund_id') as $fundId => $rows) {
            if ($ledger = $this->fundLedger($company, (int) $fundId, $problems)) {
                $credits[] = [$ledger, round((float) $rows->sum('amount'), 2)];
            }
        }

        if ($problems !== []) {
            return $this->refused($problems);
        }

        $amount = round((float) $refund->amount, 2);

        // Debit line first, as the voucher is read.
        return ['problems' => [], 'lines' => [
            $this->line($customerLedger, $refund, debit: $amount),
            ...array_map(fn (array $credit) => $this->line($credit[0], $refund, credit: $credit[1]), $credits),
        ]];
    }

    /**
     * Post the refund's voucher.
     *
     * @throws ValidationException when the refund cannot be posted
     */
    public function post(ChevronMoneyRefund $refund, ?int $userId): AccVoucher
    {
        return DB::transaction(function () use ($refund, $userId) {
            // Edit and delete take the same row lock, so the refund cannot change or be posted twice meanwhile.
            $refund = ChevronMoneyRefund::lockForUpdate()->findOrFail($refund->id);

            $preview = $this->preview($refund);
            if ($preview['problems'] !== []) {
                throw ValidationException::withMessages(['refund' => $preview['problems']]);
            }

            return $this->vouchers->create([
                'company_id'        => $this->company()->id,
                'branch_id'         => $refund->branch_id,
                'voucher_type'      => 'payment',
                'voucher_date'      => $refund->refund_date,
                'narration'         => "Refunded to {$refund->customer_name} — RF {$refund->refund_no}",
                'source_type'       => ChevronMoneyRefund::ACCOUNTING_SOURCE,
                'source_id'         => $refund->id,
                'source_ref'        => ChevronMoneyRefund::ACCOUNTING_SOURCE.':'.$refund->id,
                'source_doc_no'     => $refund->refund_no,
                'source_updated_at' => $refund->updated_at,
                'is_auto'           => true,
                'lines'             => $preview['lines'],
            ], $userId);
        });
    }

    /**
     * @param  list<string>  $problems
     */
    private function customerLedger(Company $company, ChevronMoneyRefund $refund, array &$problems): ?AccAccount
    {
        if (! ChevronCustomer::whereKey($refund->customer_id)->exists()) {
            $problems[] = 'The customer of this refund no longer exists. Edit it and pick the customer again.';

            return null;
        }

        $ledger = $this->partyLedger($company, AccPartyControlHead::TYPE_CUSTOMER, (int) $refund->customer_id, AccPartyControlHead::ROLE_ADVANCE);
        $label = AccPartyControlHead::ROLES[AccPartyControlHead::ROLE_ADVANCE]['label'];

        return $this->usable($ledger, "{$refund->customer_name} has no {$label} ledger", 'Customer ledger heads', $problems);
    }

    /**
     * The own ledger of an account the money left (Cash at Office or Cash At Bank).
     *
     * @param  list<string>  $problems
     */
    private function fundLedger(Company $company, int $fundId, array &$problems): ?AccAccount
    {
        $account = AccFund::forCompany($company->id)->find($fundId);

        if (! $account) {
            $problems[] = 'Select the account the money was paid from.';

            return null;
        }

        $role = AccPartyControlHead::fundRoleFor($account->fund_type);
        if (! $role) {
            $problems[] = "{$account->fund_type} account {$account->account_no} has no ledger. Only Cash and Bank accounts can be posted.";

            return null;
        }

        $ledger = $this->partyLedger($company, AccPartyControlHead::TYPE_FUND, $account->id, $role);

        return $this->usable($ledger, "Account {$account->account_no} has no ledger", 'Fund ledger heads', $problems);
    }

    /**
     * One voucher line. The party goes on ledgers that belong to a party (the customer), not on fund ledgers.
     *
     * @return array<string, mixed>
     */
    private function line(AccAccount $ledger, ChevronMoneyRefund $refund, float $debit = 0.0, float $credit = 0.0): array
    {
        $hasParty = $ledger->party_type !== null;

        return [
            'account_id'   => $ledger->id,
            'account_code' => $ledger->code,
            'account_name' => $ledger->name,
            'debit'        => $debit,
            'credit'       => $credit,
            'party_type'   => $hasParty ? AccPartyControlHead::TYPE_CUSTOMER : null,
            'party_id'     => $hasParty ? (int) $refund->customer_id : null,
            'party_name'   => $hasParty ? $refund->customer_name : null,
            'narration'    => null,
        ];
    }
}
