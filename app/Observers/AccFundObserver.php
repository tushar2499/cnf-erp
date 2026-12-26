<?php

namespace App\Observers;

use App\Models\Accounting\AccFund;
use App\Models\Accounting\AccPartyControlHead;
use App\Models\Company;
use App\Services\Accounting\PartyLedgerService;
use Closure;
use Throwable;

/**
 * Keeps a fund's own accounting ledger in step with the fund, for the fund's company.
 * A Cash or Bank account has its own ledger and a second one under Contra Assets; Mobile Banking and Others have none.
 * A new account always gets its ledger: when the groups are not saved yet, the other companies' or the suggested
 * ones are used. A failure is logged and never blocks the account save.
 */
class AccFundObserver
{
    /** Fields that make up the ledger name. */
    private const NAME_FIELDS = ['account_no', 'account_name', 'bank_name', 'branch_name', 'fund_type'];

    public function __construct(private PartyLedgerService $ledgers) {}

    public function created(AccFund $fund): void
    {
        $this->forCompany($fund, fn (Company $company) => $this->ledgers->ensureFund($company, $fund, setUpHead: true));
        $this->forCompany($fund, fn (Company $company) => $this->ledgers->ensureContra($company, $fund, setUpHead: true));
    }

    /**
     * A rename or a type change follows to the ledger. Any save also creates a ledger the account is still missing
     * (for example an account added before the groups were set); it does nothing when the ledger exists.
     */
    public function updated(AccFund $fund): void
    {
        $this->forCompany($fund, fn (Company $company) => $this->ledgers->refreshFund($company, $fund, $fund->wasChanged(self::NAME_FIELDS), $fund->wasChanged('fund_type')));
    }

    public function deleted(AccFund $fund): void
    {
        $this->forCompany($fund, fn (Company $company) => $this->ledgers->retire($company, AccPartyControlHead::TYPE_FUND, $fund->id));
        $this->forCompany($fund, fn (Company $company) => $this->ledgers->retire($company, AccPartyControlHead::TYPE_FUND_CONTRA, $fund->id));
    }

    /**
     * @param  Closure(Company): mixed  $work
     */
    private function forCompany(AccFund $fund, Closure $work): void
    {
        try {
            $company = $fund->company;
            if ($company) {
                $work($company);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
