<?php

namespace App\Observers;

use App\Models\Accounting\AccPartyControlHead;
use App\Models\Chevron\ChevronBranch;
use App\Models\Company;
use App\Services\Accounting\PartyLedgerService;
use Closure;
use Throwable;

/**
 * Keeps a Chevron branch's job expense parking ledger in step with the branch. A branch gets its ledger once the
 * parking group is saved on the Transaction Mapping page. A failure is logged and never blocks the branch save.
 */
class ChevronBranchObserver
{
    public function __construct(private PartyLedgerService $ledgers) {}

    public function created(ChevronBranch $branch): void
    {
        $this->forCompany(fn (Company $company) => $this->ledgers->ensureBranch($company, $branch->id));
    }

    /**
     * A rename follows to the ledger. Any save also creates a ledger the branch is still missing.
     */
    public function updated(ChevronBranch $branch): void
    {
        $this->forCompany(function (Company $company) use ($branch) {
            if ($branch->wasChanged('name')) {
                $this->ledgers->rename($company, AccPartyControlHead::TYPE_BRANCH, $branch->id, $branch->name);
            }

            $this->ledgers->ensureBranch($company, $branch->id);
        });
    }

    public function deleted(ChevronBranch $branch): void
    {
        $this->forCompany(fn (Company $company) => $this->ledgers->retire($company, AccPartyControlHead::TYPE_BRANCH, $branch->id));
    }

    /**
     * @param  Closure(Company): mixed  $work
     */
    private function forCompany(Closure $work): void
    {
        try {
            $company = Company::where('slug', ChevronCustomerObserver::COMPANY_SLUG)->first();
            if ($company) {
                $work($company);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
