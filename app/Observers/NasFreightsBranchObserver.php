<?php

namespace App\Observers;

use App\Models\Accounting\AccPartyControlHead;
use App\Models\Company;
use App\Models\NasFreights\NasFreightsBranch;
use App\Services\Accounting\PartyLedgerService;

/**
 * Keeps a NAS Freights branch's job expense parking ledgers in step with the branch, one per business. A branch gets
 * the ledger of a business once the parking group of that business is saved on the Transaction Mapping page. A failure
 * is logged and never blocks the branch save.
 */
class NasFreightsBranchObserver
{
    use KeepsLedgersPerBusiness;

    public function created(NasFreightsBranch $branch): void
    {
        $this->forEachBusiness(fn (Company $company, PartyLedgerService $ledgers) => $ledgers->ensureBranch($company, $branch->id));
    }

    /**
     * A rename follows to the ledgers. Any save also creates a ledger the branch is still missing.
     */
    public function updated(NasFreightsBranch $branch): void
    {
        $this->forEachBusiness(function (Company $company, PartyLedgerService $ledgers) use ($branch) {
            if ($branch->wasChanged('name')) {
                $ledgers->rename($company, AccPartyControlHead::TYPE_BRANCH, $branch->id, $branch->name);
            }

            $ledgers->ensureBranch($company, $branch->id);
        });
    }

    public function deleted(NasFreightsBranch $branch): void
    {
        $this->forEachBusiness(fn (Company $company, PartyLedgerService $ledgers) => $ledgers->retire($company, AccPartyControlHead::TYPE_BRANCH, $branch->id));
    }
}
