<?php

namespace App\Services\Accounting;

use App\Enums\NasFreights\CustomerBusinessTypeEnum;
use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccFund;
use App\Models\Accounting\AccPartyControlHead;
use App\Models\Accounting\AccPartyLedger;
use App\Models\Accounting\AccTransactionMapping;
use App\Models\Accounting\AccVoucherLine;
use App\Models\Company;
use App\Models\NasFreights\NasFreightsCustomer;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

/**
 * Gives each party (customer), each fund (Cash or Bank account) and each branch its own ledger under the control
 * group set for a company and role. Ledger code = group code + serial, e.g. 020106 + 0001 = 0201060001.
 * A customer has one ledger per role; a fund has one ledger, under the role of its account type, and a second
 * one under Contra Assets (party type "fund_contra"); a branch has one parking ledger.
 * NAS Freights has all of this once per business: forBusiness() gives the service for one of them.
 * Every method is safe to repeat.
 */
class PartyLedgerService
{
    /** Companies whose parties get their own ledgers: company slug => party types. */
    public const ENABLED = [
        'chevron-lines' => ['customer', 'fund', 'fund_contra', 'branch', 'job_cost'],
        'nas-freights'  => ['customer', 'fund', 'fund_contra', 'branch', 'job_cost'],
        'nas-trading'   => ['fund', 'fund_contra'],
    ];

    /** Branches are not parties either, for the same reason. */
    private const BRANCH_SOURCES = [
        'chevron-lines' => ['chevron_branches', 'name'],
        'nas-freights'  => ['nas_freights_branches', 'name'],
    ];

    /** The business this service works for; '' for a company with one setup. */
    private string $businessType = '';

    public function __construct(private PartyDirectory $parties, private ChartLedgerMatcher $chartLedgers = new ChartLedgerMatcher) {}

    /**
     * The businesses that each have their own heads and ledgers: business type => label. Empty for a company with one
     * setup.
     *
     * @return array<string, string>
     */
    public static function businessTypes(string $companySlug): array
    {
        if ($companySlug !== 'nas-freights') {
            return [];
        }

        $labels = [];
        foreach (CustomerBusinessTypeEnum::cases() as $type) {
            $labels[$type->value] = $type->label();
        }

        return $labels;
    }

    /**
     * The company, with the business when the setup is for one: "NAS Freights – Import".
     */
    public static function setupName(Company $company, string $businessType): string
    {
        $business = self::businessTypes($company->slug)[$businessType] ?? null;

        return $business ? "{$company->name} – {$business}" : $company->name;
    }

    /**
     * The end of every ledger name of a business. The chart already names its Import and Export ledgers this way.
     */
    public static function nameEnding(?string $businessType): string
    {
        $type = CustomerBusinessTypeEnum::tryFrom((string) $businessType);

        return $type ? "_{$type->label()}" : '';
    }

    /**
     * The same service for one business of a company, with its own heads and ledgers. Funds stay common to all.
     */
    public function forBusiness(string $businessType): static
    {
        $service = clone $this;
        $service->businessType = $businessType;

        return $service;
    }

    public static function isEnabled(string $companySlug, string $partyType = 'customer'): bool
    {
        return in_array($partyType, self::ENABLED[$companySlug] ?? [], true);
    }

    /**
     * Slugs of the companies that keep this kind of ledger; Chevron is first.
     *
     * @return list<string>
     */
    public static function companySlugs(string $partyType): array
    {
        return array_keys(array_filter(self::ENABLED, fn (array $types) => in_array($partyType, $types, true)));
    }

    /**
     * Companies that keep fund ledgers, Chevron first.
     *
     * @return Collection<int, Company>
     */
    public function fundCompanies(): Collection
    {
        $order = array_flip(self::companySlugs(AccPartyControlHead::TYPE_FUND));

        return Company::whereIn('slug', array_keys($order))->get()->sortBy(fn (Company $company) => $order[$company->slug])->values();
    }

    /**
     * The fund ledger heads are one setup for all companies: the same groups are saved for each, in one
     * transaction, and every fund gets its missing ledger.
     *
     * @param  array<string, array{group_account_id?: int|string|null}>  $input  keyed by role
     * @return array{moved: int, created: int}
     *
     * @throws ValidationException
     */
    public function saveCommonFundHeads(string $partyType, array $input, ?int $userId): array
    {
        return DB::transaction(function () use ($partyType, $input, $userId) {
            $companies = $this->fundCompanies();
            $moved = 0;
            $created = 0;

            foreach ($companies as $company) {
                $count = 0;
                $this->saveHeads($company, $partyType, $input, $userId, $count);
                $moved += $count;
            }
            foreach ($companies as $company) {
                $created += $this->createMissingFundLedgers($company, $partyType);
            }

            return ['moved' => $moved, 'created' => $created];
        });
    }

    /**
     * overview() for the Common Setup card: counts are totals of all companies, and the group is the one of the
     * first company with a saved head.
     *
     * @return array{total: int, roles: array<string, array{head: ?AccPartyControlHead, linked: int, missing: int, locked: bool, next_code: ?string, ledger_group: ?AccAccount}>}
     */
    public function commonFundOverview(string $partyType): array
    {
        $overviews = $this->fundCompanies()->map(fn (Company $company) => $this->overview($company, $partyType));

        $roles = [];
        foreach (array_keys(AccPartyControlHead::rolesFor($partyType)) as $role) {
            $rows = $overviews->map(fn (array $overview) => $overview['roles'][$role]);
            $saved = $rows->first(fn (array $row) => $row['head'] !== null);

            $roles[$role] = [
                'head'         => $saved['head'] ?? null,
                'linked'       => $rows->sum('linked'),
                'missing'      => $rows->sum('missing'),
                'locked'       => $rows->contains('locked', true),
                'ledger_group' => $rows->pluck('ledger_group')->filter()->first(),
                'next_code'    => $saved['next_code'] ?? null,
            ];
        }

        return ['total' => $overviews->sum('total'), 'roles' => $roles];
    }

    /**
     * Active control heads of a company, keyed by role.
     *
     * @return Collection<string, AccPartyControlHead>
     */
    public function heads(Company $company, string $partyType): Collection
    {
        return AccPartyControlHead::with('group')
            ->where($this->scope($company, $partyType))
            ->where('is_active', true)
            ->orderBy('id')
            ->get()
            ->keyBy('role');
    }

    /**
     * The code a new ledger of the group would get, and the counter after it. Nothing is created.
     *
     * @return array{0: string, 1: int}
     */
    public function previewCode(AccAccount $group, int $counter = 1): array
    {
        $head = (new AccPartyControlHead(['group_account_id' => $group->id]))->setRelation('group', $group);

        return $this->nextCode($head, $counter);
    }

    /**
     * Save the control groups of a company's party ledgers. The serial is not an input: it always starts at 1
     * for a new head or a changed group, and counts up from there. A role's group can change until one of its ledgers
     * has voucher entries; its existing ledgers then move to the new group.
     *
     * @param  array<string, array{group_account_id?: int|string|null}>  $input  keyed by role
     * @param  ?int  $moved  set to the number of ledgers that moved
     * @return Collection<string, AccPartyControlHead>
     */
    public function saveHeads(Company $company, string $partyType, array $input, ?int $userId, ?int &$moved = null): Collection
    {
        $errors = [];
        $plans = [];
        $roles = AccPartyControlHead::rolesFor($partyType);

        foreach ($roles as $role => $meta) {
            $field = "heads.{$role}";
            $group = AccAccount::find($input[$role]['group_account_id'] ?? null);

            if (! $group || ! $group->is_group || $group->level !== AccAccount::LEVEL_LEDGER - 1) {
                $errors["{$field}.group_account_id"] = 'Pick a Sub-2 group (6-digit code).';

                continue;
            }
            if ($group->type !== $meta['type']) {
                $errors["{$field}.group_account_id"] = "{$meta['label']} must sit under a {$meta['type']} group.";

                continue;
            }

            $existing = AccPartyControlHead::where($this->scope($company, $partyType))->where('role', $role)->first();
            $sameGroup = $existing && (int) $existing->group_account_id === $group->id;

            $blocker = $this->groupBlocker($company, $partyType, $role, $group, $existing);
            if ($blocker) {
                $errors["{$field}.group_account_id"] = $blocker;

                continue;
            }

            $plans[$role] = ['group_account_id' => $group->id] + ($sameGroup ? [] : ['next_serial' => 1]);
        }

        if (count($plans) === count($roles) && count(array_unique(array_column($plans, 'group_account_id'))) < count($plans)) {
            $errors['heads.'.array_key_last($roles).'.group_account_id'] = 'Each role needs its own group.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $moved = DB::transaction(function () use ($company, $partyType, $plans, $userId) {
            $before = $this->heads($company, $partyType);

            foreach ($plans as $role => $values) {
                $head = AccPartyControlHead::firstOrNew($this->scope($company, $partyType) + ['role' => $role]);
                $head->fill($values + ['is_active' => true]);
                if (! $head->exists) {
                    $head->created_by = $userId;
                }
                if (! $head->exists || $head->isDirty()) {
                    $head->updated_by = $userId;
                }
                $head->save();
            }

            return $this->moveLedgers($company, $partyType, $before);
        });

        return $this->heads($company, $partyType);
    }

    /**
     * Everything the setup card shows: per role the head, how many ledgers exist and are missing, and the next code.
     *
     * "ledger_group" is the group the role's existing ledgers are under now.
     *
     * @return array{total: int, roles: array<string, array{head: ?AccPartyControlHead, linked: int, missing: int, locked: bool, next_code: ?string, ledger_group: ?AccAccount}>}
     */
    public function overview(Company $company, string $partyType): array
    {
        $total = $this->totalParties($company, $partyType);
        $heads = $this->heads($company, $partyType);

        $roles = [];
        foreach (array_keys(AccPartyControlHead::rolesFor($partyType)) as $role) {
            $head = $heads->get($role);
            $linked = AccPartyLedger::where($this->scope($company, $partyType))->where('role', $role)->count();

            $nextCode = $head ? $this->nextCode($head, $head->next_serial)[0] : null;

            $roles[$role] = [
                'head'      => $head,
                'linked'    => $linked,
                'missing'   => $head ? $this->missingQuery($company, $partyType, $role)->count() : max(0, $this->roleQuery($company, $partyType, $role)->count() - $linked),
                // Never locked without a saved head, or ledgers left without one could not be set up again.
                'locked'       => $head !== null && $this->ledgersUsed($company, $partyType, $role),
                'ledger_group' => $this->ledgerGroup($company, $partyType, $role),
                'next_code'    => $nextCode,
            ];
        }

        return ['total' => $total, 'roles' => $roles];
    }

    /**
     * Ledgers of one party for every configured role. Does nothing when no head is set.
     * A customer gets one per role; use ensureFund() for a fund, which has a single ledger. With $setUpHeads a role
     * without a saved group is first set to the suggested one, so a new party always gets its ledgers.
     *
     * @return array<string, AccAccount> role => ledger
     */
    public function ensureAll(Company $company, string $partyType, int $partyId, ?string $partyName, bool $setUpHeads = false): array
    {
        $heads = $this->heads($company, $partyType);
        if ($setUpHeads && $this->setUpMissingHeads($company, $partyType, $heads)) {
            $heads = $this->heads($company, $partyType);
        }
        if ($heads->isEmpty()) {
            return [];
        }

        return DB::transaction(function () use ($heads, $partyId, $partyName) {
            $ledgers = [];
            foreach ($heads as $role => $head) {
                $ledgers[$role] = $this->ensure($head, $partyId, $partyName);
            }

            return $ledgers;
        });
    }

    /**
     * The party's ledger for this head. When it has none yet, a customer of a business gets the free ledger the chart
     * already has for it; everyone else gets a new one under the head's group.
     */
    public function ensure(AccPartyControlHead $head, int $partyId, ?string $partyName): AccAccount
    {
        $existing = $this->link($head, $partyId);
        if ($existing) {
            return $existing->account;
        }

        return DB::transaction(function () use ($head, $partyId, $partyName) {
            // Heads that share a group share its numbering, so all of them are locked before a code is taken.
            AccPartyControlHead::where('group_account_id', $head->group_account_id)->orderBy('id')->lockForUpdate()->get(['id']);
            $locked = AccPartyControlHead::with('group')->whereKey($head->id)->lockForUpdate()->firstOrFail();

            $existing = $this->link($locked, $partyId);
            if ($existing) {
                return $existing->account;
            }

            $account = $this->chartLedger($locked, $partyName)?->saveWithAudit(['party_type' => $locked->party_type])
                ?? $this->createLedger($locked, $partyId, $partyName);

            AccPartyLedger::create($this->ownerOf($locked) + [
                'party_id'   => $partyId,
                'role'       => $locked->role,
                'account_id' => $account->id,
                'created_by' => auth()->id(),
                'updated_by' => auth()->id(),
            ]);

            return $account;
        });
    }

    /**
     * The free ledger the chart already has for a customer of a business. Chevron's customers are never matched by name.
     */
    private function chartLedger(AccPartyControlHead $head, ?string $partyName): ?AccAccount
    {
        if (! $head->isForBusiness() || $head->party_type !== AccPartyControlHead::TYPE_CUSTOMER) {
            return null;
        }

        return $this->chartLedgers->find((int) $head->group_account_id, (string) $partyName, self::nameEnding($head->business_type));
    }

    /**
     * A new ledger under the head's group. The caller holds the lock on the group's heads.
     */
    private function createLedger(AccPartyControlHead $head, int $partyId, ?string $partyName): AccAccount
    {
        [$code, $nextSerial] = $this->nextCode($head, $head->next_serial);
        $group = $head->group;
        $isBranch = $head->party_type === AccPartyControlHead::TYPE_BRANCH;
        // A fund's own ledger is a cash/bank ledger (listed in the cash and bank books). Its contra ledger is not, or the
        // books would show every account twice. Funds, branches and job cost are not parties, so they carry no party type.
        $isJobCost = $head->party_type === AccPartyControlHead::TYPE_JOB_COST;
        $account = AccAccount::create([
            'parent_id'    => $group->id,
            'code'         => $code,
            'name'         => $this->ledgerName($partyName, $partyId, $isBranch ? AccPartyControlHead::BRANCH_ROLES[$head->role]['label'] : null, $head->business_type),
            'level'        => AccAccount::LEVEL_LEDGER,
            'type'         => $group->type,
            'nature'       => $group->nature,
            'is_group'     => false,
            'is_cash_bank' => $head->party_type === AccPartyControlHead::TYPE_FUND,
            'party_type'   => AccPartyControlHead::isFundType($head->party_type) || $isBranch || $isJobCost ? null : $head->party_type,
            'is_active'    => true,
            'created_by'   => auth()->id(),
            'updated_by'   => auth()->id(),
        ]);

        $head->update(['next_serial' => $nextSerial]);

        return $account;
    }

    public function rename(Company $company, string $partyType, int $partyId, ?string $partyName): void
    {
        foreach ($this->links($company, $partyType, $partyId) as $link) {
            $prefix = $partyType === AccPartyControlHead::TYPE_BRANCH ? AccPartyControlHead::BRANCH_ROLES[$link->role]['label'] : null;
            $link->account->saveWithAudit(['name' => $this->ledgerName($partyName, $partyId, $prefix, $link->business_type)]);
        }
    }

    /**
     * A removed party loses its ledgers when they have no entries; ledgers with entries are only deactivated.
     */
    public function retire(Company $company, string $partyType, int $partyId): void
    {
        foreach ($this->links($company, $partyType, $partyId) as $link) {
            if ($this->ledgerInUse($link->account_id)) {
                $link->account->saveWithAudit(['is_active' => false]);

                continue;
            }

            $this->removeUnused($link);
        }
    }

    /**
     * A customer that moved to another business loses the ledgers nobody used in this one. A ledger with entries stays
     * as it is, because its balance still has to be settled.
     */
    public function leaveBusiness(Company $company, string $partyType, int $partyId): void
    {
        foreach ($this->links($company, $partyType, $partyId) as $link) {
            if (! $this->ledgerInUse($link->account_id)) {
                $this->removeUnused($link);
            }
        }
    }

    /**
     * Drop the link and its unused ledger. A ledger a business took over from the chart is only unlinked.
     */
    private function removeUnused(AccPartyLedger $link): void
    {
        DB::transaction(function () use ($link) {
            $account = $link->account;
            $link->delete();

            if (! $this->cameFromChart($link, $account)) {
                $account->delete();
            }
        });
    }

    /**
     * Whether the ledger was in the chart before a business took it over. Such a ledger is older than its link; one
     * that this service made was made together with its link.
     */
    private function cameFromChart(AccPartyLedger $link, AccAccount $account): bool
    {
        if (! $link->isForBusiness()) {
            return false;
        }

        return ! $account->created_at || ! $link->created_at || $account->created_at->lt($link->created_at->subMinute());
    }

    /**
     * The fund's ledger under the group of its account type; created when missing. Does nothing for a type
     * without a role (Mobile Banking, Others) or when the group of that role is not set. With $setUpHead a missing
     * group is first set to the suggested one (Cash at Office, Cash At Bank), so a new account always gets its ledger.
     */
    public function ensureFund(Company $company, AccFund $fund, bool $setUpHead = false): ?AccAccount
    {
        $role = $fund->company_id === $company->id ? AccPartyControlHead::fundRoleFor($fund->fund_type) : null;
        if (! $role) {
            return null;
        }

        $head = $this->heads($company, AccPartyControlHead::TYPE_FUND)->get($role)
            ?? ($setUpHead ? $this->setUpHead($company, AccPartyControlHead::TYPE_FUND, $role) : null);

        return $head ? $this->ensure($head, $fund->id, $this->fundLedgerName($fund)) : null;
    }

    /**
     * The fund's second ledger, under Contra Assets; created when missing. Only Cash and Bank accounts have one.
     * With $setUpHead a missing group is first set to the suggested one.
     */
    public function ensureContra(Company $company, AccFund $fund, bool $setUpHead = false): ?AccAccount
    {
        if ($fund->company_id !== $company->id || ! AccPartyControlHead::fundRoleFor($fund->fund_type)) {
            return null;
        }

        $head = $this->heads($company, AccPartyControlHead::TYPE_FUND_CONTRA)->get(AccPartyControlHead::ROLE_CONTRA)
            ?? ($setUpHead ? $this->setUpHead($company, AccPartyControlHead::TYPE_FUND_CONTRA, AccPartyControlHead::ROLE_CONTRA) : null);

        return $head ? $this->ensure($head, $fund->id, $this->fundLedgerName($fund)) : null;
    }

    /**
     * Create the missing ledgers of every Cash and Bank account, e.g. right after the groups were saved.
     *
     * @param  string  $partyType  "fund" for the accounts' own ledgers, "fund_contra" for their contra ledgers
     * @return int how many ledgers were created
     */
    public function createMissingFundLedgers(Company $company, string $partyType = AccPartyControlHead::TYPE_FUND): int
    {
        $before = $this->linkCount($company, $partyType);

        foreach (AccFund::forCompany($company->id)->orderBy('id')->get() as $fund) {
            try {
                $this->ensureFundLedger($company, $partyType, $fund);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $this->linkCount($company, $partyType) - $before;
    }

    private function ensureFundLedger(Company $company, string $partyType, AccFund $fund): ?AccAccount
    {
        return $partyType === AccPartyControlHead::TYPE_FUND_CONTRA ? $this->ensureContra($company, $fund) : $this->ensureFund($company, $fund);
    }

    /**
     * The branch's parking ledger; created when missing. Does nothing when the group is not saved or the branch
     * does not exist.
     */
    public function ensureBranch(Company $company, int $branchId): ?AccAccount
    {
        $head = $this->heads($company, AccPartyControlHead::TYPE_BRANCH)->get(AccPartyControlHead::ROLE_PARKING);
        $branch = $head ? $this->partyQuery($company, AccPartyControlHead::TYPE_BRANCH)->where('p.id', $branchId)->first() : null;

        return $branch ? $this->ensure($head, (int) $branch->id, $branch->name) : null;
    }

    /**
     * Create the missing parking ledgers of every branch, e.g. right after the group was saved. An inactive branch
     * gets one too, because its older documents still need posting.
     *
     * @return int how many ledgers were created
     */
    public function createMissingBranchLedgers(Company $company): int
    {
        $before = $this->linkCount($company, AccPartyControlHead::TYPE_BRANCH);

        foreach ($this->partyQuery($company, AccPartyControlHead::TYPE_BRANCH)->orderBy('p.id')->get() as $branch) {
            try {
                $this->ensureBranch($company, (int) $branch->id);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $this->linkCount($company, AccPartyControlHead::TYPE_BRANCH) - $before;
    }

    /**
     * Save the parking group and bring the branch ledgers in step: existing ones move under it, missing ones are
     * created. "create_group" first creates the group named for parking ledgers, unless the chart already has it.
     *
     * @param  array{group_account_id?: int|string|null, create_group?: bool|int|string|null}  $input
     * @return array{moved: int, created: int}
     *
     * @throws ValidationException
     */
    public function saveBranchHead(Company $company, array $input, ?int $userId): array
    {
        return DB::transaction(function () use ($company, $input, $userId) {
            if (! empty($input['create_group'])) {
                $input['group_account_id'] = ($this->parkingGroup() ?? $this->createParkingGroup($userId))->id;
            }

            $moved = 0;
            $this->saveHeads($company, AccPartyControlHead::TYPE_BRANCH, [AccPartyControlHead::ROLE_PARKING => $input], $userId, $moved);

            return ['moved' => $moved, 'created' => $this->createMissingBranchLedgers($company)];
        });
    }

    /**
     * The group named for parking ledgers, when the chart has one.
     */
    public function parkingGroup(): ?AccAccount
    {
        $meta = AccPartyControlHead::BRANCH_ROLES[AccPartyControlHead::ROLE_PARKING];

        return AccAccount::where('is_group', true)
            ->where('level', AccAccount::LEVEL_LEDGER - 1)
            ->where('type', $meta['type'])
            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($meta['label'])])
            ->orderBy('code')
            ->first();
    }

    /**
     * Where the parking group would be created and the code it would get; null when Current Assets is missing.
     *
     * @return ?array{parent: AccAccount, code: string}
     */
    public function newParkingGroup(): ?array
    {
        $meta = AccPartyControlHead::BRANCH_ROLES[AccPartyControlHead::ROLE_PARKING];
        $parent = AccAccount::where('code', $meta['parent_code'])
            ->where('is_group', true)
            ->where('level', AccAccount::LEVEL_LEDGER - 2)
            ->where('type', $meta['type'])
            ->first();

        return $parent ? ['parent' => $parent, 'code' => $parent->nextChildCode()] : null;
    }

    private function createParkingGroup(?int $userId): AccAccount
    {
        $new = $this->newParkingGroup()
            ?? throw ValidationException::withMessages(['heads.parking.group_account_id' => 'Current Assets is missing from the chart. Pick a group instead.']);

        return AccAccount::create([
            'parent_id'  => $new['parent']->id,
            'code'       => $new['code'],
            'name'       => AccPartyControlHead::BRANCH_ROLES[AccPartyControlHead::ROLE_PARKING]['label'],
            'level'      => AccAccount::LEVEL_LEDGER - 1,
            'type'       => $new['parent']->type,
            'nature'     => $new['parent']->nature,
            'is_group'   => true,
            'is_active'  => true,
            'created_by' => $userId,
            'updated_by' => $userId,
        ]);
    }

    /**
     * Move the ledgers that are not under their role's group there, with new codes. Each keeps its id, so a rule that
     * names the ledger still works. A role with voucher entries is left as it is. "Per ..." rules on a group that no
     * longer holds that kind of head are pointed at the new group.
     *
     * @param  Collection<string, AccPartyControlHead>  $before  the heads as they were before this save
     * @return int how many ledgers moved
     */
    private function moveLedgers(Company $company, string $partyType, Collection $before): int
    {
        $heads = $this->heads($company, $partyType);
        $replaced = [];
        $moved = 0;

        foreach ($heads as $role => $head) {
            $groupId = (int) $head->group_account_id;
            // Saving the same fund groups again must not move or renumber any ledger.
            $unchanged = AccPartyControlHead::isFundType($partyType) && (int) $before->get($role)?->group_account_id === $groupId;
            $moving = $unchanged || $this->ledgersUsed($company, $partyType, $role)
                ? collect()
                : AccAccount::whereIn('id', $this->roleLinks($company, $partyType, $role)->select('account_id'))
                    ->where('parent_id', '!=', $groupId)
                    ->orderBy('code')
                    ->get();

            foreach ($moving->pluck('parent_id')->push($before->get($role)?->group_account_id)->filter() as $oldGroupId) {
                if ((int) $oldGroupId !== $groupId) {
                    $replaced[(int) $oldGroupId] = $groupId;
                }
            }

            AccPartyControlHead::where('group_account_id', $groupId)->orderBy('id')->lockForUpdate()->get(['id']);

            foreach ($moving as $account) {
                [$code, $nextSerial] = $this->nextCode($head, $head->next_serial);
                $account->saveWithAudit(['parent_id' => $groupId, 'code' => $code, 'type' => $head->group->type, 'nature' => $head->group->nature]);
                $head->update(['next_serial' => $nextSerial]);
            }

            $moved += $moving->count();
        }

        $this->repointRules($partyType, $replaced, $heads->pluck('group_account_id'));

        return $moved;
    }

    /**
     * A rule never uses the heads of a business, so saving those moves no rule.
     *
     * @param  array<int, int>  $replaced  old group id => new group id
     * @param  Collection<int, int>  $held  the groups that still have a head of this kind
     */
    private function repointRules(string $partyType, array $replaced, Collection $held): void
    {
        if ($this->businessType !== '' || ! in_array($partyType, AccPartyControlHead::RULE_HEAD_TYPES, true)) {
            return;
        }

        $held = $held->map(fn ($id) => (int) $id);

        foreach ($replaced as $oldGroupId => $newGroupId) {
            if ($held->contains($oldGroupId)) {
                continue;
            }

            foreach (['debit', 'credit'] as $side) {
                AccTransactionMapping::where("{$side}_account_id", $oldGroupId)
                    ->where("{$side}_head_type", $partyType)
                    ->update(["{$side}_account_id" => $newGroupId, 'updated_by' => auth()->id()]);
            }
        }
    }

    /**
     * Voucher entries on any ledger of a role keep its group where it is. The fund groups are one setup for all
     * companies, so an entry in any company keeps them.
     */
    private function ledgersUsed(Company $company, string $partyType, string $role): bool
    {
        $links = AccPartyControlHead::isFundType($partyType)
            ? AccPartyLedger::where('party_type', $partyType)->where('role', $role)
            : $this->roleLinks($company, $partyType, $role);

        return AccVoucherLine::whereIn('account_id', $links->select('account_id'))->exists();
    }

    private function groupBlocker(Company $company, string $partyType, string $role, AccAccount $group, ?AccPartyControlHead $existing): ?string
    {
        if (! $this->ledgersUsed($company, $partyType, $role)) {
            return null;
        }

        $currentId = (int) ($existing?->group_account_id ?? $this->ledgerGroup($company, $partyType, $role)?->id);
        if ($currentId === 0 || $currentId === $group->id) {
            return null;
        }

        $current = AccAccount::findOrFail($currentId);

        return "These ledgers have voucher entries, so they stay under {$current->code} – {$current->name}.";
    }

    /**
     * The group the role's ledgers are under now, read from the oldest one. A link whose account no longer
     * exists is skipped.
     */
    private function ledgerGroup(Company $company, string $partyType, string $role): ?AccAccount
    {
        return $this->roleLinks($company, $partyType, $role)->has('account')->with('account.parent')->orderBy('id')->first()?->account->parent;
    }

    private function roleLinks(Company $company, string $partyType, string $role): EloquentBuilder
    {
        return AccPartyLedger::where($this->scope($company, $partyType))->where('role', $role);
    }

    /**
     * Every branch with its parking ledger (if it has one), for the setup card.
     *
     * @return Collection<int, array{branch: object{id: int, name: string}, ledger: ?AccAccount}>
     */
    public function branchRows(Company $company): Collection
    {
        $links = AccPartyLedger::with('account')
            ->where($this->scope($company, AccPartyControlHead::TYPE_BRANCH))
            ->get()
            ->keyBy('party_id');

        return $this->partyQuery($company, AccPartyControlHead::TYPE_BRANCH)->orderBy('p.id')->get()
            ->map(fn (object $branch) => ['branch' => $branch, 'ledger' => $links->get($branch->id)?->account]);
    }

    /**
     * Set up every role that has no group yet.
     *
     * @param  Collection<string, AccPartyControlHead>  $heads  the active heads the company already has
     * @return bool whether a group was set up
     */
    private function setUpMissingHeads(Company $company, string $partyType, Collection $heads): bool
    {
        $created = false;

        foreach (array_keys(AccPartyControlHead::rolesFor($partyType)) as $role) {
            if (! $heads->has($role) && $this->setUpHead($company, $partyType, $role)) {
                $created = true;
            }
        }

        return $created;
    }

    /**
     * Set the group of a role to the suggested one when the role has no head at all. A head that exists
     * (even a deactivated one) is never changed. A suggested group that is missing or is not a level 3 group of
     * the right type is not used; a group that other heads already use is shared.
     */
    private function setUpHead(Company $company, string $partyType, string $role): ?AccPartyControlHead
    {
        $scope = $this->scope($company, $partyType);
        if (AccPartyControlHead::where($scope)->where('role', $role)->exists()) {
            return null;
        }

        $meta = AccPartyControlHead::rolesFor($partyType)[$role];
        // The fund groups are one setup for all companies, so a company without one takes another company's.
        $shared = AccPartyControlHead::isFundType($partyType)
            ? AccPartyControlHead::with('group')->where(['party_type' => $partyType, 'role' => $role, 'is_active' => true])->orderBy('company_id')->first()?->group
            : null;
        $group = $shared ?? AccAccount::where('code', $meta['suggested_code'])->where('is_group', true)->first();
        if (! $group || $group->level !== AccAccount::LEVEL_LEDGER - 1 || $group->type !== $meta['type']) {
            return null;
        }

        return AccPartyControlHead::create($scope + [
            'role'       => $role, 'group_account_id' => $group->id, 'next_serial' => 1, 'is_active' => true,
            'created_by' => auth()->id(), 'updated_by' => auth()->id(),
        ]);
    }

    /**
     * Bring a fund's ledger in step after the fund was saved: drop a ledger of the old type, follow a rename,
     * and create the ledger when it is missing. With $setUpHead (the type changed) a missing group is set up first.
     */
    public function refreshFund(Company $company, AccFund $fund, bool $rename = true, bool $setUpHead = false): void
    {
        $role = AccPartyControlHead::fundRoleFor($fund->fund_type);

        foreach ($this->links($company, AccPartyControlHead::TYPE_FUND, $fund->id) as $link) {
            if ($link->role !== $role) {
                $this->unlinkLedger($link);
            }
        }
        // Cash and Bank share the contra group, so only a type without a ledger removes the contra ledger.
        if (! $role) {
            foreach ($this->links($company, AccPartyControlHead::TYPE_FUND_CONTRA, $fund->id) as $link) {
                $this->unlinkLedger($link);
            }
        }

        if ($rename) {
            $this->rename($company, AccPartyControlHead::TYPE_FUND, $fund->id, $this->fundLedgerName($fund));
            $this->rename($company, AccPartyControlHead::TYPE_FUND_CONTRA, $fund->id, $this->fundLedgerName($fund));
        }

        $this->ensureFund($company, $fund, $setUpHead);
        $this->ensureContra($company, $fund, $setUpHead);
    }

    /**
     * A Bank ledger is named like the chart's bank ledgers (number_name_bank_branch); a Cash ledger by its name.
     */
    public function fundLedgerName(AccFund $fund): string
    {
        $bankType = AccPartyControlHead::FUND_ROLES[AccPartyControlHead::ROLE_BANK]['fund_type'];
        $parts = $fund->fund_type === $bankType
            ? [$fund->account_no, $fund->account_name, $fund->bank_name, $fund->branch_name]
            : [$fund->account_name];

        return implode('_', array_filter(array_map(fn ($part) => trim((string) $part), $parts), fn (string $part) => $part !== ''));
    }

    /**
     * Why the fund's type cannot change to $newType: its ledger already has entries, and a ledger cannot move to another group.
     */
    public function fundTypeChangeBlocker(Company $company, AccFund $fund, ?string $newType): ?string
    {
        $newRole = AccPartyControlHead::fundRoleFor($newType);

        $leaving = $this->links($company, AccPartyControlHead::TYPE_FUND, $fund->id)->where('role', '!=', $newRole);
        if (! $newRole) {
            $leaving = $leaving->concat($this->links($company, AccPartyControlHead::TYPE_FUND_CONTRA, $fund->id));
        }

        foreach ($leaving as $link) {
            if (AccVoucherLine::where('account_id', $link->account_id)->exists()) {
                return 'This account already has vouchers posted to its ledger, so its type cannot be changed.';
            }
        }

        return null;
    }

    /**
     * Every fund with its ledger (if it has one), for the setup card.
     *
     * @return Collection<int, array{fund: AccFund, role: ?string, ledger: ?AccAccount}>
     */
    public function fundRows(Company $company): Collection
    {
        $links = AccPartyLedger::with('account')
            ->where($this->scope($company, AccPartyControlHead::TYPE_FUND))
            ->get()
            ->keyBy('party_id');

        return AccFund::forCompany($company->id)->orderBy('fund_type')->orderBy('account_no')->get()
            ->map(fn (AccFund $fund) => [
                'fund'   => $fund,
                'role'   => AccPartyControlHead::fundRoleFor($fund->fund_type),
                'ledger' => $links->get($fund->id)?->account,
            ]);
    }

    /**
     * The head a fund's ledger belongs under.
     *
     * @throws ValidationException when the type has no ledger or the group is not set
     */
    public function headForFund(Company $company, AccFund $fund): AccPartyControlHead
    {
        $role = AccPartyControlHead::fundRoleFor($fund->fund_type);
        if (! $role) {
            throw ValidationException::withMessages(['account_id' => "A {$fund->fund_type} account has no ledger. Only Cash and Bank accounts do."]);
        }

        return $this->heads($company, AccPartyControlHead::TYPE_FUND)->get($role)
            ?? throw ValidationException::withMessages(['account_id' => 'Set the group for '.AccPartyControlHead::FUND_ROLES[$role]['for'].' first.']);
    }

    /**
     * Active ledgers directly under the fund's group that no fund or customer owns yet.
     *
     * @return Collection<int, AccAccount>
     */
    public function unlinkedLedgers(Company $company, AccFund $fund, string $term = ''): Collection
    {
        $head = $this->headForFund($company, $fund);

        return AccAccount::where('parent_id', $head->group_account_id)
            ->where('is_group', false)
            ->where('is_active', true)
            ->whereNotIn('id', AccPartyLedger::select('account_id'))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('code', 'like', "{$term}%")->orWhere('name', 'like', "%{$term}%")))
            ->orderByRaw('LENGTH(code), code')
            ->limit(50)
            ->get(['id', 'code', 'name']);
    }

    /**
     * Use a ledger that already exists under the fund's group as the fund's ledger. A ledger the service made
     * earlier and nobody used is replaced; one with entries or a mapping rule is kept and the link is refused.
     *
     * @throws ValidationException
     */
    public function linkExisting(Company $company, AccFund $fund, AccAccount $ledger): AccAccount
    {
        $head = $this->headForFund($company, $fund);

        if ($ledger->is_group || (int) $ledger->parent_id !== (int) $head->group_account_id) {
            throw ValidationException::withMessages(['account_id' => "Pick a ledger under {$head->group->code} – {$head->group->name}."]);
        }

        $current = $this->link($head, $fund->id);
        if ($current && $current->account_id === $ledger->id) {
            return $ledger;
        }
        if (AccPartyLedger::where('account_id', $ledger->id)->exists()) {
            throw ValidationException::withMessages(['account_id' => 'That ledger already belongs to another account.']);
        }

        return DB::transaction(function () use ($company, $head, $fund, $ledger, $current) {
            if ($current) {
                if ($this->ledgerInUse($current->account_id)) {
                    throw ValidationException::withMessages(['account_id' => 'This account already has a ledger with entries or a mapping rule, so it cannot be replaced.']);
                }

                $replaced = $current->account;
                $current->delete();
                $replaced->delete();
            }

            AccPartyLedger::create([
                'company_id' => $company->id,
                'party_type' => $head->party_type,
                'party_id'   => $fund->id,
                'role'       => $head->role,
                'account_id' => $ledger->id,
                'created_by' => auth()->id(),
                'updated_by' => auth()->id(),
            ]);
            $ledger->saveWithAudit(['is_cash_bank' => true]);

            return $ledger;
        });
    }

    /**
     * Drop a party's ledger link: the ledger is deleted when nothing uses it, otherwise it stays, deactivated and unlinked.
     */
    private function unlinkLedger(AccPartyLedger $link): void
    {
        DB::transaction(function () use ($link) {
            $account = $link->account;
            $link->delete();

            if ($this->ledgerInUse($account->id)) {
                $account->saveWithAudit(['is_active' => false]);

                return;
            }

            $account->delete();
        });
    }

    private function ledgerInUse(int $accountId): bool
    {
        return AccVoucherLine::where('account_id', $accountId)->exists()
            || AccTransactionMapping::where('debit_account_id', $accountId)->orWhere('credit_account_id', $accountId)->exists();
    }

    /**
     * @return array{processed: int, created: int, attached: int, errors: list<string>, last_id: int, done: bool}
     */
    private function syncFunds(Company $company, string $partyType, int $afterId, int $limit): array
    {
        $funds = AccFund::forCompany($company->id)->where('id', '>', $afterId)->orderBy('id')->limit($limit)->get();
        $before = $this->linkCount($company, $partyType);
        $errors = [];

        foreach ($funds as $fund) {
            try {
                $this->ensureFundLedger($company, $partyType, $fund);
            } catch (Throwable $e) {
                if (count($errors) < 20) {
                    $errors[] = "#{$fund->id} {$fund->account_name}: {$e->getMessage()}";
                }
            }
        }

        return [
            'processed' => $funds->count(),
            'created'   => $this->linkCount($company, $partyType) - $before,
            'attached'  => 0,
            'errors'    => $errors,
            'last_id'   => $funds->isEmpty() ? $afterId : (int) $funds->last()->id,
            'done'      => $funds->count() < $limit,
        ];
    }

    /**
     * Give one batch of parties (oldest first) their missing ledgers, then report where to continue. "attached" counts
     * the ledgers that were in the chart already.
     *
     * @return array{processed: int, created: int, attached: int, errors: list<string>, last_id: int, done: bool}
     */
    public function sync(Company $company, string $partyType, int $afterId = 0, int $limit = 100): array
    {
        if (AccPartyControlHead::isFundType($partyType)) {
            return $this->syncFunds($company, $partyType, $afterId, $limit);
        }

        $rows = $this->partyQuery($company, $partyType)
            ->where('p.id', '>', $afterId)
            ->orderBy('p.id')
            ->limit($limit)
            ->get();

        $linkCount = fn (): int => AccPartyLedger::where($this->scope($company, $partyType))->whereIn('party_id', $rows->pluck('id'))->count();
        $before = $linkCount();
        $created = 0;
        $errors = [];

        foreach ($rows as $row) {
            try {
                $ledgers = $this->ensureAll($company, $partyType, (int) $row->id, $row->name);
                $created += count(array_filter($ledgers, fn (AccAccount $ledger) => $ledger->wasRecentlyCreated));
            } catch (Throwable $e) {
                if (count($errors) < 20) {
                    $errors[] = "#{$row->id} {$row->name}: {$e->getMessage()}";
                }
            }
        }

        return [
            'processed' => $rows->count(),
            'created'   => $created,
            'attached'  => $linkCount() - $before - $created,
            'errors'    => $errors,
            'last_id'   => $rows->isEmpty() ? $afterId : (int) $rows->last()->id,
            'done'      => $rows->count() < $limit,
        ];
    }

    /**
     * How many parties exist and how many still lack a ledger, per configured role.
     *
     * @return array{total: int, roles: array<string, array{linked: int, missing: int}>}
     */
    public function status(Company $company, string $partyType): array
    {
        $roles = [];
        foreach ($this->heads($company, $partyType)->keys() as $role) {
            $missing = $this->missingQuery($company, $partyType, $role)->count();
            $roles[$role] = ['linked' => AccPartyLedger::where($this->scope($company, $partyType))->where('role', $role)->count(), 'missing' => $missing];
        }

        return ['total' => $this->totalParties($company, $partyType), 'roles' => $roles];
    }

    /**
     * What a sync would do: counts plus the codes the first parties would get, of a new ledger or of one that is
     * already in the chart.
     *
     * @return array{total: int, roles: array<string, array{linked: int, missing: int}>, to_create: int, sample: list<array{party_id: int, name: string, codes: array<string, string>}>}
     */
    public function preview(Company $company, string $partyType, int $sampleSize = 10): array
    {
        $heads = $this->heads($company, $partyType);
        $status = $this->status($company, $partyType);

        $sample = [];
        if ($heads->isNotEmpty() && ! AccPartyControlHead::isFundType($partyType)) {
            $parties = $this->partyQuery($company, $partyType)
                ->where(function ($q) use ($company, $partyType, $heads) {
                    foreach ($heads->keys() as $role) {
                        $q->orWhereNotExists($this->hasLedger($company, $partyType, $role));
                    }
                })
                ->orderBy('p.id')
                ->limit($sampleSize)
                ->get();

            $serials = $heads->map(fn ($head) => $head->next_serial)->all();
            foreach ($parties as $party) {
                $codes = [];
                foreach ($heads as $role => $head) {
                    $exists = AccPartyLedger::where($this->scope($company, $partyType))
                        ->where('role', $role)->where('party_id', $party->id)->exists();
                    if ($exists) {
                        continue;
                    }

                    $chartLedger = $this->chartLedger($head, $party->name);
                    if ($chartLedger) {
                        $codes[$role] = $chartLedger->code;
                    } else {
                        [$codes[$role], $serials[$role]] = $this->nextCode($head, $serials[$role]);
                    }
                }
                $sample[] = ['party_id' => (int) $party->id, 'name' => (string) $party->name, 'codes' => $codes];
            }
        }

        return $status + [
            'to_create' => array_sum(array_column($status['roles'], 'missing')),
            'sample'    => $sample,
        ];
    }

    /**
     * Numbering rules for a new party ledger code (group code + serial):
     *  1. Read the last serial that exists under the group, whoever created it (this service, a hand entry, an import).
     *  2. The next serial is that last serial + 1, but never lower than the head's counter, so a deleted number is not reused.
     *  3. Before the code is used, check that no account has it; if one does, take the following serial.
     *  4. The serial is padded to 4 digits and never stops at 9999 (10000, 10001 ...); the code just gets longer.
     * The caller holds the head row lock, so two creates cannot take the same serial.
     *
     * @return array{0: string, 1: int} the free code and the counter value to store after it
     */
    private function nextCode(AccPartyControlHead $head, int $counter): array
    {
        $prefix = $head->group->code;
        $width = $head->serialWidth();
        $serial = max(1, $counter, $this->lastSerial($head) + 1);

        do {
            $code = $prefix.str_pad((string) $serial, $width, '0', STR_PAD_LEFT);
            $serial++;
        } while (AccAccount::where('code', $code)->exists());

        return [$code, $serial];
    }

    /**
     * Highest serial among the accounts directly under the head's group (0 when the group has none).
     * Deactivated ledgers count too, because their code is still taken.
     */
    private function lastSerial(AccPartyControlHead $head): int
    {
        $prefix = $head->group->code;

        return (int) DB::table('acc_accounts')
            ->where('parent_id', $head->group_account_id)
            ->where('code', 'like', $prefix.'%')
            ->max(DB::raw('CAST(SUBSTR(code, '.(strlen($prefix) + 1).') AS UNSIGNED)'));
    }

    /**
     * A branch ledger is prefixed with what it is for, and a ledger of a business ends with that business, e.g.
     * "Job In Work in Process Parking_Head Office_Import".
     */
    private function ledgerName(?string $partyName, int $partyId, ?string $prefix = null, ?string $businessType = null): string
    {
        $name = trim((string) $partyName);
        $name = $name === '' ? "Party #{$partyId}" : $name;
        $ending = self::nameEnding($businessType);

        return Str::limit($prefix ? "{$prefix}_{$name}" : $name, 250 - strlen($ending), '').$ending;
    }

    private function link(AccPartyControlHead $head, int $partyId): ?AccPartyLedger
    {
        return AccPartyLedger::with('account')
            ->where($this->ownerOf($head))
            ->where('party_id', $partyId)
            ->where('role', $head->role)
            ->first();
    }

    /**
     * The scope() a head was saved in, for the links under it.
     *
     * @return array{company_id: int, party_type: string, business_type?: string}
     */
    private function ownerOf(AccPartyControlHead $head): array
    {
        return ['company_id' => $head->company_id, 'party_type' => $head->party_type]
            + ($head->isForBusiness() ? ['business_type' => $head->business_type] : []);
    }

    /**
     * @return Collection<int, AccPartyLedger>
     */
    private function links(Company $company, string $partyType, int $partyId): Collection
    {
        return AccPartyLedger::with('account')
            ->where($this->scope($company, $partyType))
            ->where('party_id', $partyId)
            ->get();
    }

    private function linkCount(Company $company, string $partyType): int
    {
        return AccPartyLedger::where($this->scope($company, $partyType))->count();
    }

    /**
     * What every head and link of this service has in common. A company that is split into businesses also names the
     * business, so without one it has no heads at all and nothing can end up in the wrong business. Funds are one
     * setup for all companies and never belong to a business.
     *
     * @return array{company_id: int, party_type: string, business_type?: string}
     */
    public function scope(Company $company, string $partyType): array
    {
        $isSplit = self::businessTypes($company->slug) !== [] && ! AccPartyControlHead::isFundType($partyType);

        return ['company_id' => $company->id, 'party_type' => $partyType] + ($isSplit ? ['business_type' => $this->businessType] : []);
    }

    /**
     * The parties of the company as table "p", with their id and name. A business has only the customers that work in
     * it; every branch belongs to every business.
     */
    private function partyQuery(Company $company, string $partyType): Builder
    {
        [$table, $column] = $this->source($company, $partyType);
        $query = DB::table("{$table} as p")->select('p.id', "p.{$column} as name");

        $businessType = $this->scope($company, $partyType)['business_type'] ?? '';
        if ($partyType === AccPartyControlHead::TYPE_CUSTOMER && $businessType !== '') {
            $query->whereIn('p.id', NasFreightsCustomer::workingIn(CustomerBusinessTypeEnum::from($businessType))->select('id'));
        }

        return $query;
    }

    private function missingQuery(Company $company, string $partyType, string $role): Builder
    {
        return $this->roleQuery($company, $partyType, $role)->whereNotExists($this->hasLedger($company, $partyType, $role));
    }

    /**
     * The parties (alias p) that belong to a role: every customer of partyQuery(), but only the funds of the role's
     * account type.
     */
    private function roleQuery(Company $company, string $partyType, string $role): Builder
    {
        $query = $this->partyQuery($company, $partyType);
        if (AccPartyControlHead::isFundType($partyType)) {
            $query->where('p.company_id', $company->id);
        }
        if ($partyType === AccPartyControlHead::TYPE_FUND_CONTRA) {
            return $query->whereIn('p.fund_type', array_column(AccPartyControlHead::FUND_ROLES, 'fund_type'));
        }

        $fundType = AccPartyControlHead::rolesFor($partyType)[$role]['fund_type'] ?? null;

        return $fundType ? $query->where('p.fund_type', $fundType) : $query;
    }

    /**
     * Parties that can have a ledger: all customers, or the funds whose account type has a role.
     */
    private function totalParties(Company $company, string $partyType): int
    {
        $query = $this->partyQuery($company, $partyType);

        if (AccPartyControlHead::isFundType($partyType)) {
            $query->where('p.company_id', $company->id)->whereIn('p.fund_type', array_column(AccPartyControlHead::FUND_ROLES, 'fund_type'));
        }

        return $query->count();
    }

    /**
     * Subquery body: the party (alias p) already has a ledger for the role.
     */
    private function hasLedger(Company $company, string $partyType, string $role): \Closure
    {
        return function ($q) use ($company, $partyType, $role) {
            $q->select(DB::raw(1))
                ->from('acc_party_ledgers as l')
                ->whereColumn('l.party_id', 'p.id')
                ->where('l.role', $role);

            foreach ($this->scope($company, $partyType) as $column => $value) {
                $q->where("l.{$column}", $value);
            }
        };
    }

    /**
     * @return array{0: string, 1: string} table and name column
     */
    private function source(Company $company, string $partyType): array
    {
        $source = match (true) {
            AccPartyControlHead::isFundType($partyType)     => self::isEnabled($company->slug, $partyType) ? ['acc_funds', 'account_name'] : null,
            $partyType === AccPartyControlHead::TYPE_BRANCH => self::BRANCH_SOURCES[$company->slug] ?? null,
            default                                         => $this->parties->source($company->slug, $partyType),
        };

        return $source ?? throw new InvalidArgumentException("{$company->name} has no {$partyType} list.");
    }
}
