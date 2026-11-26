<?php

namespace App\Services\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccPartyLedger;
use App\Models\Company;
use App\Observers\ChevronCustomerObserver;

/**
 * Base for a Chevron document posted from its own list. The heads come from the ledger head cards on the Transaction
 * Mapping page, never from the posting rules. A missing ledger blocks the voucher; none is created while posting.
 */
abstract class LedgerHeadVoucherService
{
    public function __construct(protected VoucherService $vouchers) {}

    /**
     * The ledger when a voucher can be posted to it, otherwise null with the card to fix it on.
     *
     * @param  list<string>  $problems
     */
    protected function usable(?AccAccount $ledger, string $missing, string $card, array &$problems): ?AccAccount
    {
        if (! $ledger) {
            $problems[] = "{$missing}. Set it up under Transaction Mapping → {$card}.";

            return null;
        }

        if ($ledger->is_group || ! $ledger->is_active) {
            $problems[] = "Ledger {$ledger->code} {$ledger->name} is inactive or a group. Check it in the Chart of Accounts.";

            return null;
        }

        return $ledger;
    }

    /**
     * The ledger a head card linked to one party (customer, fund account, branch or the company itself).
     */
    protected function partyLedger(Company $company, string $partyType, int $partyId, string $role): ?AccAccount
    {
        return AccPartyLedger::with('account')
            ->where(['company_id' => $company->id, 'party_type' => $partyType, 'party_id' => $partyId, 'role' => $role])
            ->first()
            ?->account;
    }

    /**
     * @param  list<string>  $problems
     * @return array{problems: list<string>, lines: array{}}
     */
    protected function refused(array $problems): array
    {
        return ['problems' => $problems, 'lines' => []];
    }

    protected function company(): Company
    {
        return Company::where('slug', ChevronCustomerObserver::COMPANY_SLUG)->firstOrFail();
    }
}
