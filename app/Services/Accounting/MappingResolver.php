<?php

namespace App\Services\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccPartyControlHead;
use App\Models\Accounting\AccPartyLedger;
use App\Models\Accounting\AccTransactionMapping;
use App\Models\Company;
use App\Services\Accounting\Sources\MatchOptions;
use App\Services\Accounting\Sources\SourceEntry;
use Illuminate\Support\Collection;

/**
 * Turns a source entry's amount parts into proposed voucher lines using the transaction mappings.
 * A rule for the exact match key (expense head, payment mode...) wins over the part's default rule.
 * A rule head that is a party control group ("Per customer") becomes the document customer's own ledger.
 */
class MappingResolver
{
    /** @var Collection<string, AccTransactionMapping>|null */
    private ?Collection $mappings = null;

    /** @var Collection<string, AccPartyControlHead>|null company id|group id => head */
    private ?Collection $heads = null;

    /** @var Collection<string, AccPartyLedger>|null company id|party type|party id|role => link */
    private ?Collection $partyLedgers = null;

    /** @var Collection<string, int>|null */
    private ?Collection $companyIds = null;

    /**
     * @return array{lines: list<array<string, mixed>>, unmapped: list<array{component: string, match_key: string, amount: float, reason: ?string}>}
     */
    public function resolve(SourceEntry $entry): array
    {
        $lines = [];
        $unmapped = [];

        foreach ($entry->parts as $part) {
            $mapping = $this->find($entry->sourceType, $part['component'], $part['match_key']);
            if (! $mapping) {
                $unmapped[] = ['component' => $part['component'], 'match_key' => $part['match_key'], 'amount' => $part['amount'], 'reason' => null];

                continue;
            }

            $debitAccount = $this->ledgerFor($mapping->debitAccount, $entry, $part);
            $creditAccount = $this->ledgerFor($mapping->creditAccount, $entry, $part);
            if (! $debitAccount || ! $creditAccount) {
                $missing = $debitAccount ? $mapping->creditAccount : $mapping->debitAccount;
                $unmapped[] = ['component' => $part['component'], 'match_key' => $part['match_key'], 'amount' => $part['amount'], 'reason' => $this->missingLedgerReason($missing, $entry, $part)];

                continue;
            }

            $amount = $part['amount'];
            // A negative part (e.g. a deduction larger than the charge) swaps the sides.
            if ($amount < 0) {
                [$debitAccount, $creditAccount] = [$creditAccount, $debitAccount];
            }
            $amount = abs($amount);

            $this->addLine($lines, $debitAccount, 'debit', $amount, $entry);
            $this->addLine($lines, $creditAccount, 'credit', $amount, $entry);
        }

        return ['lines' => array_values($lines), 'unmapped' => $unmapped];
    }

    public function find(string $sourceType, string $component, string $matchKey): ?AccTransactionMapping
    {
        $mappings = $this->mappings();

        return $mappings->get("{$sourceType}|{$component}|{$matchKey}")
            ?? $mappings->get("{$sourceType}|{$component}|");
    }

    /**
     * Forget the cached party ledgers, e.g. after ledgers were created for the document's customer.
     */
    public function reset(): void
    {
        $this->heads = null;
        $this->partyLedgers = null;
    }

    /**
     * A ledger stays as it is. A party control group becomes the document party's ledger for that group's role.
     * A fund control group ("Per fund") becomes the ledger of the fund account the part was received in.
     *
     * @param  array{component: string, match_key: string, amount: float, narration: ?string}  $part
     */
    private function ledgerFor(AccAccount $account, SourceEntry $entry, array $part): ?AccAccount
    {
        if (! $account->is_group) {
            return $account;
        }

        $companyId = $this->companyId($entry->companySlug);
        $head = $this->heads()->get("{$companyId}|{$account->id}");
        if (! $head) {
            return null;
        }

        if ($head->party_type === AccPartyControlHead::TYPE_FUND) {
            return $this->fundLedger($companyId, $part['match_key']);
        }

        if (! $entry->partyId || $entry->partyType !== $head->party_type) {
            return null;
        }

        return $this->partyLedgers()->get("{$companyId}|{$head->party_type}|{$entry->partyId}|{$head->role}")?->account;
    }

    /**
     * A fund has one ledger, under the role of its account type, so any role of the fund is looked at.
     */
    private function fundLedger(?int $companyId, string $fundId): ?AccAccount
    {
        if ($fundId === '') {
            return null;
        }

        foreach (array_keys(AccPartyControlHead::FUND_ROLES) as $role) {
            $account = $this->partyLedgers()->get("{$companyId}|".AccPartyControlHead::TYPE_FUND."|{$fundId}|{$role}")?->account;
            if ($account) {
                return $account;
            }
        }

        return null;
    }

    /**
     * @param  array{component: string, match_key: string, amount: float, narration: ?string}  $part
     */
    private function missingLedgerReason(AccAccount $head, SourceEntry $entry, array $part): string
    {
        $isFund = $head->is_group && $this->heads()->get($this->companyId($entry->companySlug).'|'.$head->id)?->party_type === AccPartyControlHead::TYPE_FUND;

        if ($isFund) {
            return $part['match_key'] === ''
                ? 'The document has no fund account'
                : 'Account '.MatchOptions::label('chevron_account', $part['match_key']).' has no ledger yet';
        }

        return $entry->partyId
            ? ($entry->partyName ?: 'The party').' has no ledger yet'
            : 'The document has no customer';
    }

    /**
     * @param  array<string, array<string, mixed>>  $lines
     */
    private function addLine(array &$lines, AccAccount $account, string $side, float $amount, SourceEntry $entry): void
    {
        $withParty = $account->party_type !== null && $entry->partyId;
        $key = $account->id.'|'.$side;

        if (! isset($lines[$key])) {
            $lines[$key] = [
                'account_id'   => $account->id,
                'account_code' => $account->code,
                'account_name' => $account->name,
                'debit'        => 0.0,
                'credit'       => 0.0,
                'party_type'   => $withParty ? $entry->partyType : null,
                'party_id'     => $withParty ? $entry->partyId : null,
                'party_name'   => $withParty ? $entry->partyName : null,
                'narration'    => null,
            ];
        }

        $lines[$key][$side] = round($lines[$key][$side] + $amount, 2);
    }

    /**
     * @return Collection<string, AccTransactionMapping>
     */
    private function mappings(): Collection
    {
        return $this->mappings ??= AccTransactionMapping::with(['debitAccount', 'creditAccount'])
            ->where('is_active', true)
            ->get()
            ->keyBy(fn ($m) => "{$m->source_type}|{$m->component}|{$m->match_key}");
    }

    /**
     * @return Collection<string, AccPartyControlHead>
     */
    private function heads(): Collection
    {
        return $this->heads ??= AccPartyControlHead::where('is_active', true)
            ->get()
            ->keyBy(fn ($h) => "{$h->company_id}|{$h->group_account_id}");
    }

    /**
     * @return Collection<string, AccPartyLedger>
     */
    private function partyLedgers(): Collection
    {
        return $this->partyLedgers ??= AccPartyLedger::with('account')
            ->get()
            ->keyBy(fn ($l) => "{$l->company_id}|{$l->party_type}|{$l->party_id}|{$l->role}");
    }

    private function companyId(string $slug): ?int
    {
        return ($this->companyIds ??= Company::pluck('id', 'slug'))->get($slug);
    }
}
