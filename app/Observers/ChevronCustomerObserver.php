<?php

namespace App\Observers;

use App\Models\Chevron\ChevronCustomer;
use App\Models\Company;
use App\Services\Accounting\PartyLedgerService;
use Closure;
use Throwable;

/**
 * Keeps a Chevron customer's own accounting ledgers in step with the customer.
 * A new customer always gets their ledgers: a role without a saved group uses the suggested one.
 * A failure is logged and never blocks the customer save; saving the customer again repairs it.
 */
class ChevronCustomerObserver
{
    public const COMPANY_SLUG = 'chevron-lines';

    public function __construct(private PartyLedgerService $ledgers) {}

    public function created(ChevronCustomer $customer): void
    {
        $this->forCompany(fn (Company $company) => $this->ledgers->ensureAll($company, 'customer', $customer->id, $customer->name, setUpHeads: true));
    }

    /**
     * A rename follows to the ledgers. Any save also creates a ledger the customer is still missing
     * (for example a customer added before the heads were set); it does nothing when both ledgers exist.
     */
    public function updated(ChevronCustomer $customer): void
    {
        $this->forCompany(function (Company $company) use ($customer) {
            if ($customer->wasChanged('name')) {
                $this->ledgers->rename($company, 'customer', $customer->id, $customer->name);
            }

            $this->ledgers->ensureAll($company, 'customer', $customer->id, $customer->name);
        });
    }

    public function deleted(ChevronCustomer $customer): void
    {
        $this->forCompany(fn (Company $company) => $this->ledgers->retire($company, 'customer', $customer->id));
    }

    /**
     * @param  Closure(Company): mixed  $work
     */
    private function forCompany(Closure $work): void
    {
        try {
            $company = Company::where('slug', self::COMPANY_SLUG)->first();
            if ($company) {
                $work($company);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
