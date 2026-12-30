<?php

namespace App\Services\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccPartyControlHead;
use App\Models\Accounting\AccPartyLedger;
use App\Models\Accounting\AccTransactionMapping;
use App\Models\Chevron\ChevronBranch;
use App\Models\Company;
use App\Services\Accounting\Sources\MatchOptions;
use App\Services\Accounting\Sources\SourceEntry;
use Illuminate\Support\Collection;

/**
 * Turns a source entry's amount parts into proposed voucher lines using the transaction mappings.
 * A rule for the exact match key (expense head, payment mode...) wins over the part's default rule.
 * A rule head that is a party control group ("Per customer") becomes the document customer's own ledger;
 * "Per fund" and "Per branch" heads become the ledger of the document's fund account or branch.
 */
class MappingResolver
{
    /** @var Collection<string, AccTransactionMapping>|null */
    private ?Collection $mappings = null;

    /** @var Collection<string, AccPartyControlHead>|null company id|group id|party type => head */
    private ?Collection $heads = null;

    /** @var Collection<string, AccPartyLedger>|null company id|party type|party id|role => link */
    private ?Collection $partyLedgers = null;

    /** @var Collection<string, int>|null */
    private ?Collection $companyIds = null;

    /** @var Collection<int, string>|null branch id => name */
    private ?Collection $branchNames = null;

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

            $debitAccount = $this->ledgerFor($mapping->debitAccount, $mapping->debit_head_type, $entry, $part);
            $creditAccount = $this->ledgerFor($mapping->creditAccount, $mapping->credit_head_type, $entry, $part);
            if (! $debitAccount || ! $creditAccount) {
                [$missing, $headType] = $debitAccount
                    ? [$mapping->creditAccount, $mapping->credit_head_type]
                    : [$mapping->debitAccount, $mapping->debit_head_type];
                $unmapped[] = ['component' => $part['component'], 'match_key' => $part['match_key'], 'amount' => $part['amount'], 'reason' => $this->missingLedgerReason($missing, $headType, $entry, $part)];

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
     * A fund control group ("Per fund") becomes the ledger of the fund account the part was received in, and a
     * branch control group ("Per branch") the ledger of the document's branch.
     *
     * @param  ?string  $headType  which head of the group the rule means
     * @param  array{component: string, match_key: string, amount: float, narration: ?string}  $part
     */
    private function ledgerFor(AccAccount $account, ?string $headType, SourceEntry $entry, array $part): ?AccAccount
    {
        if (! $account->is_group) {
            return $account;
        }

        $companyId = $this->companyId($entry->companySlug);
        $head = $this->head($companyId, $account->id, $headType);
        if (! $head) {
            return null;
        }

        if ($head->party_type === AccPartyControlHead::TYPE_FUND) {
            return $this->fundLedger($companyId, $part['match_key']);
        }

        if ($head->party_type === AccPartyControlHead::TYPE_BRANCH) {
            return $this->partyLedgers()->get("{$companyId}|{$head->party_type}|{$entry->branchId}|{$head->role}")?->account;
        }

        if (! $entry->partyId || $entry->partyType !== $head->party_type) {
            return null;
        }

        return $this->partyLedgers()->get("{$companyId}|{$head->party_type}|{$entry->partyId}|{$head->role}")?->account;
    }

    /**
     * The head a rule's group stands for. A rule without a head type is only clear while the group has a single head.
     */
    private function head(?int $companyId, int $groupId, ?string $headType): ?AccPartyControlHead
    {
        if ($headType) {
            return $this->heads()->get("{$companyId}|{$groupId}|{$headType}");
        }

        $heads = $this->groupHeads($companyId, $groupId);

        return $heads->count() === 1 ? $heads->first() : null;
    }

    /**
     * @return Collection<string, AccPartyControlHead>
     */
    private function groupHeads(?int $companyId, int $groupId): Collection
    {
        return $this->heads()->filter(fn (AccPartyControlHead $head) => (int) $head->company_id === $companyId && (int) $head->group_account_id === $groupId);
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
    private function missingLedgerReason(AccAccount $account, ?string $headType, SourceEntry $entry, array $part): string
    {
        if ($account->is_group) {
            $companyId = $this->companyId($entry->companySlug);
            if (! $headType && $this->groupHeads($companyId, $account->id)->count() > 1) {
                return "More than one kind of head uses {$account->code}; edit the rule and pick its \"Per ... (auto)\" head";
            }
            $headType = $this->head($companyId, $account->id, $headType)?->party_type;
        }

        if ($headType === AccPartyControlHead::TYPE_FUND) {
            return $part['match_key'] === ''
                ? 'The document has no fund account'
                : 'Account '.MatchOptions::label('chevron_account', $part['match_key']).' has no ledger yet';
        }

        if ($headType === AccPartyControlHead::TYPE_BRANCH) {
            return $entry->branchId
                ? 'Branch '.($this->branchNames()->get($entry->branchId) ?? "#{$entry->branchId}").' has no parking ledger yet'
                : 'The document has no branch';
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
        // Only rule head types: a contra head can share any group and is never meant by a rule. Neither is the head of a
        // business, because a rule cannot say which business it means.
        return $this->heads ??= AccPartyControlHead::where('is_active', true)
            ->whereIn('party_type', AccPartyControlHead::RULE_HEAD_TYPES)
            ->get()
            ->reject(fn (AccPartyControlHead $head) => $head->isForBusiness())
            ->keyBy(fn ($h) => "{$h->company_id}|{$h->group_account_id}|{$h->party_type}");
    }

    /**
     * @return Collection<string, AccPartyLedger>
     */
    private function partyLedgers(): Collection
    {
        return $this->partyLedgers ??= AccPartyLedger::with('account')
            ->get()
            ->reject(fn (AccPartyLedger $ledger) => $ledger->isForBusiness())
            ->keyBy(fn ($l) => "{$l->company_id}|{$l->party_type}|{$l->party_id}|{$l->role}");
    }

    /**
     * @return Collection<int, string>
     */
    private function branchNames(): Collection
    {
        return $this->branchNames ??= ChevronBranch::pluck('name', 'id');
    }

    private function companyId(string $slug): ?int
    {
        return ($this->companyIds ??= Company::pluck('id', 'slug'))->get($slug);
    }
}
