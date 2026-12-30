<?php

namespace App\Observers;

use App\Enums\NasFreights\CustomerBusinessTypeEnum;
use App\Models\Company;
use App\Models\NasFreights\NasFreightsCustomer;
use App\Services\Accounting\PartyLedgerService;

/**
 * Keeps a NAS Freights customer's own accounting ledgers in step with the customer, in every business it works in.
 * A new customer always gets the ledgers of its business: a role without a saved group uses the suggested one.
 * A failure is logged and never blocks the customer save; saving the customer again repairs it.
 */
class NasFreightsCustomerObserver
{
    use KeepsLedgersPerBusiness;

    public function created(NasFreightsCustomer $customer): void
    {
        $this->forEachBusiness(function (Company $company, PartyLedgerService $ledgers, CustomerBusinessTypeEnum $type) use ($customer) {
            if (in_array($type, $customer->businessTypes(), true)) {
                $ledgers->ensureAll($company, 'customer', $customer->id, $customer->name, setUpHeads: true);
            }
        });
    }

    /**
     * A customer whose type changed gets the ledgers of its new business and leaves the others. A rename follows to
     * the ledgers. Any save also creates a ledger the customer is still missing; it does nothing when all exist.
     */
    public function updated(NasFreightsCustomer $customer): void
    {
        $this->forEachBusiness(function (Company $company, PartyLedgerService $ledgers, CustomerBusinessTypeEnum $type) use ($customer) {
            $worksHere = in_array($type, $customer->businessTypes(), true);
            $typeChanged = $customer->wasChanged('business_type');

            // Before the rename, so that a chart ledger the customer leaves keeps its own name.
            if ($typeChanged && ! $worksHere) {
                $ledgers->leaveBusiness($company, 'customer', $customer->id);
            }
            if ($customer->wasChanged('name')) {
                $ledgers->rename($company, 'customer', $customer->id, $customer->name);
            }
            if ($worksHere) {
                $ledgers->ensureAll($company, 'customer', $customer->id, $customer->name, setUpHeads: $typeChanged);
            }
        });
    }

    public function deleted(NasFreightsCustomer $customer): void
    {
        $this->forEachBusiness(fn (Company $company, PartyLedgerService $ledgers) => $ledgers->retire($company, 'customer', $customer->id));
    }
}
