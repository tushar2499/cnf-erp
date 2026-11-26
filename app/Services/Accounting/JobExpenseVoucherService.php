<?php

namespace App\Services\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccPartyControlHead;
use App\Models\Accounting\AccVoucher;
use App\Models\Chevron\ChevronJobExpense;
use App\Models\Chevron\ChevronJobExpenseItem;
use App\Models\Company;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Posts one approved job expense from the expense list: debit "Job In Work in Process" (company ledger heads), credit
 * the "Job In Work in Process Parking" ledger of the expense's branch (branch parking ledger head). The amount is the
 * sum of the rows' approved amounts. The posted voucher locks the expense.
 */
class JobExpenseVoucherService extends LedgerHeadVoucherService
{
    /**
     * What posting the expense would create. "problems" is empty only when it can be posted. Creates nothing.
     *
     * @return array{problems: list<string>, lines: list<array<string, mixed>>}
     */
    public function preview(ChevronJobExpense $expense): array
    {
        if ($voucher = $expense->wipVoucher()) {
            return $this->refused(["This expense is already posted as {$voucher->voucher_no}."]);
        }

        if ($expense->status !== ChevronJobExpense::STATUS_APPROVED) {
            return $this->refused(['Only Approved expenses can be posted.']);
        }

        $company = $this->company();
        $problems = [];
        $debit = $this->workInProcessLedger($company, $problems);
        $credit = $this->parkingLedger($company, $expense, $problems);
        $amount = $this->approvedAmount($expense->items()->orderBy('id')->get(), $problems);

        if ($problems !== []) {
            return $this->refused($problems);
        }

        return ['problems' => [], 'lines' => [
            $this->line($debit, debit: $amount),
            $this->line($credit, credit: $amount),
        ]];
    }

    /**
     * Post the expense's voucher.
     *
     * @throws ValidationException when the expense cannot be posted
     */
    public function post(ChevronJobExpense $expense, ?int $userId): AccVoucher
    {
        return DB::transaction(function () use ($expense, $userId) {
            // Edit and delete take the same row lock, so the expense cannot change or be posted twice meanwhile.
            $expense = ChevronJobExpense::lockForUpdate()->findOrFail($expense->id);

            $preview = $this->preview($expense);
            if ($preview['problems'] !== []) {
                throw ValidationException::withMessages(['expense' => $preview['problems']]);
            }

            return $this->vouchers->create([
                'company_id'        => $this->company()->id,
                'branch_id'         => $expense->branch_id,
                'voucher_type'      => 'journal',
                'voucher_date'      => $expense->date,
                'narration'         => $this->narration($expense),
                'source_type'       => ChevronJobExpense::WIP_SOURCE,
                'source_id'         => $expense->id,
                'source_ref'        => ChevronJobExpense::WIP_SOURCE.':'.$expense->id,
                'source_doc_no'     => $expense->expense_no,
                'source_updated_at' => $expense->updated_at,
                'is_auto'           => true,
                'lines'             => $preview['lines'],
            ], $userId);
        });
    }

    /**
     * The company's "Job In Work in Process" ledger.
     *
     * @param  list<string>  $problems
     */
    private function workInProcessLedger(Company $company, array &$problems): ?AccAccount
    {
        $ledger = $this->partyLedger($company, AccPartyControlHead::TYPE_JOB_COST, $company->id, AccPartyControlHead::ROLE_WIP);
        $label = AccPartyControlHead::JOB_COST_ROLES[AccPartyControlHead::ROLE_WIP]['label'];

        return $this->usable($ledger, "The {$label} ledger is not set up", 'Company ledger heads', $problems);
    }

    /**
     * The parking ledger of the expense's own branch.
     *
     * @param  list<string>  $problems
     */
    private function parkingLedger(Company $company, ChevronJobExpense $expense, array &$problems): ?AccAccount
    {
        if (! $expense->branch_id) {
            $problems[] = 'This expense has no branch.';

            return null;
        }

        $ledger = $this->partyLedger($company, AccPartyControlHead::TYPE_BRANCH, (int) $expense->branch_id, AccPartyControlHead::ROLE_PARKING);
        $label = AccPartyControlHead::BRANCH_ROLES[AccPartyControlHead::ROLE_PARKING]['label'];
        $branch = $expense->branch?->name ?? "#{$expense->branch_id}";

        return $this->usable($ledger, "Branch {$branch} has no {$label} ledger", 'Branch parking ledger head', $problems);
    }

    /**
     * The sum of the approved amounts. The header total is not trusted.
     *
     * @param  Collection<int, ChevronJobExpenseItem>  $items
     * @param  list<string>  $problems
     */
    private function approvedAmount(Collection $items, array &$problems): float
    {
        foreach ($items->values() as $index => $item) {
            if ((float) $item->approved_amount < 0) {
                $problems[] = 'Row '.($index + 1).': the approved amount is negative. Correct it before posting.';
            }
        }

        $amount = round((float) $items->sum('approved_amount'), 2);
        if ($amount <= 0) {
            $problems[] = 'This expense has no approved amount to post.';
        }

        return $amount;
    }

    private function narration(ChevronJobExpense $expense): string
    {
        return collect([
            "Job expense {$expense->expense_no}",
            $expense->job_no ? "job {$expense->job_no}" : null,
            $expense->employee?->name,
        ])->filter()->implode(' — ');
    }

    /**
     * One voucher line. Neither ledger belongs to a party.
     *
     * @return array<string, mixed>
     */
    private function line(AccAccount $ledger, float $debit = 0.0, float $credit = 0.0): array
    {
        return [
            'account_id'   => $ledger->id,
            'account_code' => $ledger->code,
            'account_name' => $ledger->name,
            'debit'        => $debit,
            'credit'       => $credit,
            'party_type'   => null,
            'party_id'     => null,
            'party_name'   => null,
            'narration'    => null,
        ];
    }
}
