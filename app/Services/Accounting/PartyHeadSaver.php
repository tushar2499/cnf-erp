<?php

namespace App\Services\Accounting;

use App\Models\Accounting\AccPartyControlHead;
use App\Models\Company;
use Illuminate\Support\Str;

/**
 * Saves one "Ledger heads" card of the Transaction Mapping page and words the result for the user.
 */
class PartyHeadSaver
{
    public function __construct(
        private PartyLedgerService $partyLedgers,
        private JobCostLedgerService $jobCostLedgers,
    ) {}

    /**
     * The same saver for the cards of one business of a company.
     */
    public function forBusiness(string $businessType): static
    {
        $saver = clone $this;
        $saver->partyLedgers = $this->partyLedgers->forBusiness($businessType);
        $saver->jobCostLedgers = $this->jobCostLedgers->forBusiness($businessType);

        return $saver;
    }

    /**
     * @param  array<string, array<string, mixed>>  $heads  Validated input, keyed by role.
     * @return string The success message.
     */
    public function save(Company $company, string $partyType, array $heads, int $userId): string
    {
        return match ($partyType) {
            AccPartyControlHead::TYPE_JOB_COST    => $this->saveJobCost($company, $heads, $userId),
            AccPartyControlHead::TYPE_BRANCH      => $this->saveBranch($company, $heads, $userId),
            default                               => $this->saveCustomer($company, $heads, $userId),
        };
    }

    /** The company card attaches existing ledgers instead of saving control groups. */
    private function saveJobCost(Company $company, array $heads, int $userId): string
    {
        $created = $this->jobCostLedgers->save($company, $heads, $userId);
        $note = $created > 0 ? " {$created} new ".Str::plural('ledger', $created).' created.' : '';

        return 'Company ledger heads saved.'.$note;
    }

    /** The branch group can change, so its ledgers are moved and created in the same transaction. */
    private function saveBranch(Company $company, array $heads, int $userId): string
    {
        ['moved' => $moved, 'created' => $created] = $this->partyLedgers->saveBranchHead($company, $heads[AccPartyControlHead::ROLE_PARKING], $userId);

        return 'Branch parking ledger head saved.'.$this->movedNote($moved).$this->createdNote($created, 'branches');
    }

    /**
     * Own and contra fund heads are one setup for all companies: save the groups, then give every fund account
     * its missing ledger.
     *
     * @param  array<string, array<string, mixed>>  $heads  Validated input, keyed by role.
     */
    public function saveCommonFunds(string $partyType, array $heads, int $userId): string
    {
        ['moved' => $moved, 'created' => $created] = $this->partyLedgers->saveCommonFundHeads($partyType, $heads, $userId);

        $saved = $partyType === AccPartyControlHead::TYPE_FUND_CONTRA ? 'Contra Assets ledger head saved.' : 'Fund ledger heads saved.';

        return $saved.$this->movedNote($moved).$this->createdNote($created, 'accounts');
    }

    private function saveCustomer(Company $company, array $heads, int $userId): string
    {
        $moved = 0;
        $this->partyLedgers->saveHeads($company, AccPartyControlHead::TYPE_CUSTOMER, $heads, $userId, $moved);

        return 'Customer ledger heads saved.'.$this->movedNote($moved);
    }

    private function movedNote(int $moved): string
    {
        return $moved > 0 ? " {$moved} ".Str::plural('ledger', $moved).' moved to the new group.' : '';
    }

    private function createdNote(int $created, string $owners): string
    {
        return $created > 0 ? " {$created} ".Str::plural('ledger', $created)." created for existing {$owners}." : '';
    }
}
