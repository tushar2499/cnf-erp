<?php

namespace App\Services\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccPartyControlHead;
use App\Models\Accounting\AccPartyLedger;
use App\Models\Accounting\AccTransactionMapping;
use App\Models\Accounting\AccVoucherLine;
use App\Models\Company;
use App\Services\Accounting\Sources\SourceRegistry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The company-level ledgers (Work in Process, the two Cost of Service ledgers and Sales). Saving attaches the ledger
 * the chart already has and creates one only when the chart has none, so it never makes a duplicate. The link's
 * party id is the company id. No account is ever deleted here: they can be ledgers that existed before.
 * NAS Freights has these once per business, under names that end with the business: "Sales A/c_Import".
 */
class JobCostLedgerService
{
    /** The business this service works for; '' for a company with one setup. */
    private string $businessType = '';

    public function __construct(private PartyLedgerService $partyLedgers, private SourceRegistry $registry) {}

    /**
     * The same service for one business of a company.
     */
    public function forBusiness(string $businessType): static
    {
        $service = clone $this;
        $service->businessType = $businessType;
        $service->partyLedgers = $this->partyLedgers->forBusiness($businessType);

        return $service;
    }

    /**
     * What the setup card shows per role: the saved ledger, or what saving would do.
     *
     * State: "saved"; "match" (the chart has one ledger of that name); "ambiguous" (several);
     * "inactive" (only inactive ones); "missing" (none, so saving creates one under "group").
     * A missing ledger has the "new_code" and "new_name" it gets; "serial" is the first new serial of its group.
     *
     * @return array<string, array{state: string, ledger: ?AccAccount, locked: bool, lock_reason: ?string, matches: int, group: ?AccAccount, serial: int, new_code: ?string, new_name: string}>
     */
    public function rows(Company $company): array
    {
        $links = $this->links($company);
        $heads = $this->partyLedgers->heads($company, AccPartyControlHead::TYPE_JOB_COST);
        $suggested = AccAccount::where('is_group', true)
            ->whereIn('code', array_column(AccPartyControlHead::JOB_COST_ROLES, 'suggested_code'))
            ->get()
            ->keyBy('code');

        $rows = [];
        // Per group: the serial of its first new ledger, and the counter for the next one.
        $firstSerials = [];
        $counters = [];
        foreach (AccPartyControlHead::JOB_COST_ROLES as $role => $meta) {
            $saved = $links->get($role)?->account;
            $matches = $saved ? collect() : $this->matches($meta);
            $active = $matches->where('is_active', true);

            $state = match (true) {
                $saved !== null        => 'saved',
                $active->count() === 1 => 'match',
                $active->count() > 1   => 'ambiguous',
                $matches->isNotEmpty() => 'inactive',
                default                => 'missing',
            };

            $group = $this->creationGroup($suggested->get($meta['suggested_code']), $meta['type']);
            $lockReason = $saved ? $this->lockReason($company, $saved->id) : null;

            $newCode = null;
            if ($state === 'missing' && $group) {
                $head = $heads->get($role);
                // As head() does on saving: the counter starts again in another group.
                $counter = $head && (int) $head->group_account_id === $group->id ? $head->next_serial : 1;
                [$newCode, $counters[$group->id]] = $this->partyLedgers->previewCode($group, max($counter, $counters[$group->id] ?? 1));
                $firstSerials[$group->id] ??= (int) substr($newCode, strlen($group->code));
            }

            $rows[$role] = [
                'state'  => $state,
                'ledger' => match ($state) {
                    'saved'    => $saved,
                    'match'    => $active->first(),
                    'inactive' => $matches->first(),
                    default    => null,
                },
                'locked'      => $lockReason !== null,
                'lock_reason' => $lockReason,
                'matches'     => $active->count(),
                'group'       => $group,
                'serial'      => $group ? ($firstSerials[$group->id] ?? 1) : 1,
                'new_code'    => $newCode,
                'new_name'    => $this->ledgerName($meta),
            ];
        }

        return $rows;
    }

    /**
     * Save the ledger of every role. A picked ledger is attached; without one the saved ledger stays, else the ledger
     * of that name is attached, else a new one is created under the picked group. Nothing is saved when any role fails.
     *
     * @param  array<string, array{account_id?: int|string|null, group_account_id?: int|string|null}>  $input  keyed by role
     * @return int how many ledgers were created
     *
     * @throws ValidationException
     */
    public function save(Company $company, array $input, ?int $userId): int
    {
        return DB::transaction(function () use ($company, $input, $userId) {
            // One save at a time, so two admins cannot both create the missing ledger.
            Company::whereKey($company->id)->lockForUpdate()->first();

            $links = $this->links($company);
            $attach = [];
            $create = [];
            $errors = [];
            $taken = [];

            foreach (AccPartyControlHead::JOB_COST_ROLES as $role => $meta) {
                $current = $links->get($role);

                try {
                    $ledger = $this->chosenLedger($company, $role, $meta, $input[$role] ?? [], $current);

                    if (! $ledger) {
                        $create[$role] = $this->groupForNewLedger($role, $meta['type'], $input[$role]['group_account_id'] ?? null);

                        continue;
                    }

                    if (isset($taken[$ledger->id])) {
                        throw $this->error($role, 'account_id', 'Each head needs its own ledger.');
                    }
                    $taken[$ledger->id] = true;

                    if ($current?->account_id !== $ledger->id) {
                        $attach[$role] = $ledger;
                    }
                } catch (ValidationException $e) {
                    $errors += $e->errors();
                }
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            // Old links go first, so two roles can swap ledgers without breaking "one owner per ledger".
            $links->only(array_keys($attach + $create))->each->delete();

            foreach ($attach as $role => $ledger) {
                $this->head($company, $role, $ledger->parent_id, $userId);
                AccPartyLedger::create($this->scope($company) + [
                    'party_id'   => $company->id, 'role' => $role, 'account_id' => $ledger->id,
                    'created_by' => $userId, 'updated_by' => $userId,
                ]);
            }

            foreach ($create as $role => $group) {
                $head = $this->head($company, $role, $group->id, $userId);
                $this->partyLedgers->ensure($head, $company->id, AccPartyControlHead::JOB_COST_ROLES[$role]['ledger_name']);
            }

            return count($create);
        });
    }

    /**
     * The saved ledgers of a company that can be posted to, keyed by role.
     *
     * @return Collection<string, AccAccount>
     */
    public function savedLedgers(string $companySlug): Collection
    {
        $company = Company::where('slug', $companySlug)->first();
        if (! $company) {
            return collect();
        }

        $links = $this->links($company);

        return collect(array_keys(AccPartyControlHead::JOB_COST_ROLES))
            ->mapWithKeys(fn (string $role) => [$role => $links->get($role)?->account])
            ->filter(fn (?AccAccount $account) => $account?->is_active);
    }

    /**
     * The existing ledger a role gets, or null when a new one has to be created.
     *
     * @param  array{label: string, ledger_name: string, type: string}  $meta
     * @param  array{account_id?: int|string|null}  $input
     *
     * @throws ValidationException
     */
    private function chosenLedger(Company $company, string $role, array $meta, array $input, ?AccPartyLedger $current): ?AccAccount
    {
        $pickedId = (int) ($input['account_id'] ?? 0);

        if ($current && ($pickedId === 0 || $pickedId === $current->account_id)) {
            return $current->account;
        }

        if ($current && ($lockReason = $this->lockReason($company, $current->account_id))) {
            throw $this->error($role, 'account_id', $lockReason);
        }

        if ($pickedId !== 0) {
            $ledger = AccAccount::find($pickedId);
            if (! $ledger || $ledger->is_group || ! $ledger->is_active) {
                throw $this->error($role, 'account_id', 'Pick an active ledger.');
            }
            if ($ledger->type !== $meta['type']) {
                throw $this->error($role, 'account_id', "{$meta['label']} must be an {$meta['type']} ledger.");
            }
        } else {
            $matches = $this->matches($meta);
            $active = $matches->where('is_active', true);

            if ($active->count() > 1) {
                throw $this->error($role, 'account_id', "More than one ledger is named {$this->ledgerName($meta)}. Pick one.");
            }
            if ($active->isEmpty() && $matches->isNotEmpty()) {
                throw $this->error($role, 'account_id', "Ledger {$matches->first()->code} has this name but is inactive. Activate it in Chart of Accounts first.");
            }

            $ledger = $active->first();
        }

        if ($ledger && $this->ownedElsewhere($company, $ledger->id)) {
            throw $this->error($role, 'account_id', "Ledger {$ledger->code} already belongs to another setup.");
        }

        return $ledger;
    }

    /**
     * @throws ValidationException
     */
    private function groupForNewLedger(string $role, string $type, int|string|null $groupId): AccAccount
    {
        $group = $groupId ? AccAccount::where('is_group', true)->find($groupId) : null;

        return $this->creationGroup($group, $type)
            ?? throw $this->error($role, 'group_account_id', "Pick a Sub-2 group (6-digit code) of type {$type} for the new ledger.");
    }

    /**
     * The group, when a ledger can be created under it.
     */
    private function creationGroup(?AccAccount $group, string $type): ?AccAccount
    {
        $usable = $group && $group->level === AccAccount::LEVEL_LEDGER - 1 && $group->type === $type;

        return $usable ? $group : null;
    }

    /**
     * Ledgers with exactly the role's name, ignoring case and outer spaces. A name with the ending of a business
     * matches for that business only.
     *
     * @param  array{ledger_name: string, type: string}  $meta
     * @return Collection<int, AccAccount>
     */
    private function matches(array $meta): Collection
    {
        return AccAccount::where('is_group', false)
            ->where('type', $meta['type'])
            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($this->ledgerName($meta))])
            ->orderBy('code')
            ->get();
    }

    /**
     * The name a role's ledger has in the chart, e.g. "Sales A/c", or "Sales A/c_Import" for a business.
     *
     * @param  array{ledger_name: string}  $meta
     */
    private function ledgerName(array $meta): string
    {
        return $meta['ledger_name'].PartyLedgerService::nameEnding($this->businessType);
    }

    private function head(Company $company, string $role, int $groupId, ?int $userId): AccPartyControlHead
    {
        $head = AccPartyControlHead::firstOrNew($this->scope($company) + ['role' => $role]);

        if (! $head->exists || (int) $head->group_account_id !== $groupId) {
            $head->fill(['group_account_id' => $groupId, 'next_serial' => 1]);
        }
        if (! $head->exists) {
            $head->created_by = $userId;
        }
        $head->is_active = true;
        if (! $head->exists || $head->isDirty()) {
            $head->updated_by = $userId;
        }
        $head->save();

        return $head;
    }

    /**
     * @return Collection<string, AccPartyLedger> role => link
     */
    private function links(Company $company): Collection
    {
        return AccPartyLedger::with('account')
            ->where($this->scope($company))
            ->where('party_id', $company->id)
            ->get()
            ->keyBy('role')
            // A plain collection: Eloquent's only() would filter by model id instead of by role.
            ->toBase();
    }

    /**
     * Why a saved ledger cannot be swapped for another, or null when it can. A manual voucher (such as an opening
     * balance) does not lock it; a posted document does, because the next document would post somewhere else.
     * The chart is shared by all companies, so only this company's rules and documents count.
     */
    private function lockReason(Company $company, int $accountId): ?string
    {
        $usedByRule = AccTransactionMapping::whereIn('source_type', array_keys($this->registry->forCompany($company->slug)))
            ->where(fn ($q) => $q->where('debit_account_id', $accountId)->orWhere('credit_account_id', $accountId))
            ->exists();
        if ($usedByRule) {
            return 'A mapping rule uses the saved ledger. Change that rule first.';
        }

        $posted = AccVoucherLine::where('account_id', $accountId)
            ->whereHas('voucher', fn ($voucher) => $voucher->posted()->where('is_auto', true)->where('company_id', $company->id))
            ->exists();

        return $posted ? 'Documents are posted to the saved ledger. Cancel those vouchers first.' : null;
    }

    /**
     * Whether another company, another business or another kind of head has the ledger. One ledger has one owner.
     */
    private function ownedElsewhere(Company $company, int $accountId): bool
    {
        $links = AccPartyLedger::where('account_id', $accountId);

        return $links->exists() && ! $links->where($this->scope($company))->exists();
    }

    private function error(string $role, string $field, string $message): ValidationException
    {
        return ValidationException::withMessages(["heads.{$role}.{$field}" => $message]);
    }

    /**
     * @return array{company_id: int, party_type: string, business_type?: string}
     */
    private function scope(Company $company): array
    {
        return $this->partyLedgers->scope($company, AccPartyControlHead::TYPE_JOB_COST);
    }
}
