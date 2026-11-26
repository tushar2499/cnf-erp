<?php

namespace App\Services\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccPartyControlHead;
use App\Models\Accounting\AccVoucher;
use App\Models\Chevron\ChevronAccount;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronMoneyReceipt;
use App\Models\Chevron\ChevronMoneyReceiptItem;
use App\Models\Company;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Posts one Advance money receipt from the receipt list: debit the own ledger of each Cash or Bank account the money
 * was received in, credit the customer's "Advance Receipts Against Sales" ledger. The posted voucher locks the receipt.
 */
class MoneyReceiptVoucherService extends LedgerHeadVoucherService
{
    /**
     * What posting the receipt would create. "problems" is empty only when it can be posted. Creates nothing.
     *
     * @return array{problems: list<string>, lines: list<array<string, mixed>>}
     */
    public function preview(ChevronMoneyReceipt $receipt): array
    {
        if ($receipt->postedVoucher) {
            return $this->refused(["This receipt is already posted as {$receipt->postedVoucher->voucher_no}."]);
        }

        if ($receipt->receipt_type !== ChevronMoneyReceipt::TYPE_ADVANCE) {
            return $this->refused(['Only Advance receipts can be posted from the receipt list.']);
        }

        $company = $this->company();
        $problems = [];
        $customerLedger = $this->customerLedger($company, $receipt, $problems);
        $debits = $this->fundDebits($company, $receipt, $problems);

        if ($problems !== []) {
            return $this->refused(array_values(array_unique($problems)));
        }

        $total = round(array_sum(array_column($debits, 'amount')), 2);
        if ($total <= 0) {
            return $this->refused(['This receipt has no amount to post.']);
        }

        // Debit lines first, as the voucher is read.
        $lines = array_values(array_map(fn (array $debit) => $this->line($debit['ledger'], $receipt, debit: $debit['amount']), $debits));
        $lines[] = $this->line($customerLedger, $receipt, credit: $total);

        return ['problems' => [], 'lines' => $lines];
    }

    /**
     * Post the receipt's voucher.
     *
     * @throws ValidationException when the receipt cannot be posted
     */
    public function post(ChevronMoneyReceipt $receipt, ?int $userId): AccVoucher
    {
        return DB::transaction(function () use ($receipt, $userId) {
            // Edit and delete take the same row lock, so the receipt cannot change or be posted twice meanwhile.
            $receipt = ChevronMoneyReceipt::lockForUpdate()->findOrFail($receipt->id);

            $preview = $this->preview($receipt);
            if ($preview['problems'] !== []) {
                throw ValidationException::withMessages(['receipt' => $preview['problems']]);
            }

            return $this->vouchers->create([
                'company_id'    => $this->company()->id,
                'branch_id'     => $receipt->branch_id,
                'voucher_type'  => 'receipt',
                'voucher_date'  => $receipt->receipt_date,
                'narration'     => "Received from {$receipt->party_name} — MR {$receipt->receipt_no}",
                'source_type'   => ChevronMoneyReceipt::ACCOUNTING_SOURCE,
                'source_id'     => $receipt->id,
                // Same reference the Posting screen uses, so one receipt can never have two posted vouchers.
                'source_ref'        => ChevronMoneyReceipt::ACCOUNTING_SOURCE.':'.$receipt->id,
                'source_doc_no'     => $receipt->receipt_no,
                'source_updated_at' => $receipt->updated_at,
                'is_auto'           => true,
                'lines'             => $preview['lines'],
            ], $userId);
        });
    }

    /**
     * The customer's "Advance Receipts Against Sales" ledger.
     *
     * @param  list<string>  $problems
     */
    private function customerLedger(Company $company, ChevronMoneyReceipt $receipt, array &$problems): ?AccAccount
    {
        if (! $receipt->party_id || ! ChevronCustomer::whereKey($receipt->party_id)->exists()) {
            $problems[] = 'No customer is selected on this receipt. Edit it and pick the party from the list.';

            return null;
        }

        $ledger = $this->partyLedger($company, AccPartyControlHead::TYPE_CUSTOMER, (int) $receipt->party_id, AccPartyControlHead::ROLE_ADVANCE);
        $label = AccPartyControlHead::ROLES[AccPartyControlHead::ROLE_ADVANCE]['label'];

        return $this->usable($ledger, "{$receipt->party_name} has no {$label} ledger", 'Customer ledger heads', $problems);
    }

    /**
     * The amount received per fund ledger, from the payment rows.
     *
     * @param  list<string>  $problems
     * @return array<int, array{ledger: AccAccount, amount: float}> keyed by ledger id
     */
    private function fundDebits(Company $company, ChevronMoneyReceipt $receipt, array &$problems): array
    {
        $items = $receipt->items()->orderBy('id')->get()->values();
        $accounts = ChevronAccount::whereIn('id', $items->pluck('account_id')->filter())->get()->keyBy('id');
        $debits = [];

        foreach ($items as $index => $item) {
            $ledger = $this->fundLedger($company, $item, $accounts->get($item->account_id), 'Payment row '.($index + 1), $problems);
            if (! $ledger) {
                continue;
            }

            $debits[$ledger->id] ??= ['ledger' => $ledger, 'amount' => 0.0];
            $debits[$ledger->id]['amount'] = round($debits[$ledger->id]['amount'] + (float) $item->amount, 2);
        }

        return $debits;
    }

    /**
     * The own ledger of the account one payment row was received in (Cash at Office or Cash At Bank).
     *
     * @param  list<string>  $problems
     */
    private function fundLedger(Company $company, ChevronMoneyReceiptItem $item, ?ChevronAccount $account, string $row, array &$problems): ?AccAccount
    {
        $accountProblem = ChevronMoneyReceipt::accountProblem($item->payment_type, $account);
        if ($accountProblem !== null) {
            $problems[] = "{$row}: {$accountProblem}";

            return null;
        }

        if ($item->payment_type === 'Cheque' && $item->cheque_date?->isAfter(today())) {
            $problems[] = "{$row}: the cheque is dated {$item->cheque_date->format('d-M-Y')}. Post on or after that date.";

            return null;
        }

        $role = AccPartyControlHead::fundRoleFor($account->account_type);
        if (! $role) {
            $problems[] = "{$row}: {$account->account_type} account {$account->account_no} has no ledger. Only Cash and Bank accounts can be posted.";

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
    private function line(AccAccount $ledger, ChevronMoneyReceipt $receipt, float $debit = 0.0, float $credit = 0.0): array
    {
        $hasParty = $ledger->party_type !== null;

        return [
            'account_id'   => $ledger->id,
            'account_code' => $ledger->code,
            'account_name' => $ledger->name,
            'debit'        => $debit,
            'credit'       => $credit,
            'party_type'   => $hasParty ? AccPartyControlHead::TYPE_CUSTOMER : null,
            'party_id'     => $hasParty ? (int) $receipt->party_id : null,
            'party_name'   => $hasParty ? $receipt->party_name : null,
            'narration'    => null,
        ];
    }
}
