<?php

namespace App\Services\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccPartyControlHead;
use App\Models\Accounting\AccPartyLedger;
use App\Models\Accounting\AccTransactionMapping;
use App\Models\Accounting\AccVoucherLine;
use App\Models\Chevron\ChevronAccount;
use App\Models\Company;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

/**
 * Gives each party (customer) and each fund (Cash or Bank account) its own ledger under the control group
 * set for a company and role. Ledger code = group code + serial, e.g. 020106 + 0001 = 0201060001.
 * A customer has one ledger per role; a fund has one ledger, under the role of its account type, and a second
 * one under Contra Assets (party type "fund_contra").
 * Every method is safe to repeat.
 */
class PartyLedgerService
{
    /** Companies whose parties get their own ledgers: company slug => party types. */
    public const ENABLED = [
        'chevron-lines' => ['customer', 'fund', 'fund_contra'],
    ];

    /** Funds are not parties, so they are read here and not from PartyDirectory (its list feeds the voucher party picker). */
    private const FUND_SOURCES = [
        'chevron-lines' => ['chevron_accounts', 'account_name'],
    ];

    public function __construct(private PartyDirectory $parties) {}

    public static function isEnabled(string $companySlug, string $partyType = 'customer'): bool
    {
        return in_array($partyType, self::ENABLED[$companySlug] ?? [], true);
    }

    /**
     * Active control heads of a company, keyed by role.
     *
     * @return Collection<string, AccPartyControlHead>
     */
    public function heads(Company $company, string $partyType): Collection
    {
        return AccPartyControlHead::with('group')
            ->where('company_id', $company->id)
            ->where('party_type', $partyType)
            ->where('is_active', true)
            ->orderBy('id')
            ->get()
            ->keyBy('role');
    }

    /**
     * Save the control groups of a company's party ledgers. The serial is not an input: it always starts at 1
     * for a new head or a changed group, and counts up from there. A customer role whose ledgers already exist keeps its
     * group; a fund or contra role keeps its group as soon as it is saved.
     *
     * @param  array<string, array{group_account_id?: int|string|null}>  $input  keyed by role
     * @return Collection<string, AccPartyControlHead>
     */
    public function saveHeads(Company $company, string $partyType, array $input, ?int $userId): Collection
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

            $existing = AccPartyControlHead::where(['company_id' => $company->id, 'party_type' => $partyType, 'role' => $role])->first();
            $isFund = AccPartyControlHead::isFundType($partyType);
            $locked = $existing && ($isFund || AccPartyLedger::where($this->scope($company, $partyType))->where('role', $role)->exists());

            $sameGroup = $existing && (int) $existing->group_account_id === $group->id;

            if ($locked && ! $sameGroup) {
                $errors["{$field}.group_account_id"] = $isFund
                    ? 'The group is already saved and cannot be changed.'
                    : 'Ledgers already exist under the current group, so it cannot be changed.';

                continue;
            }

            $usedByOtherType = AccPartyControlHead::where('company_id', $company->id)
                ->where('group_account_id', $group->id)
                ->where('party_type', '!=', $partyType)
                ->exists();
            if ($usedByOtherType) {
                $errors["{$field}.group_account_id"] = 'This group already holds ledgers for another kind of account. Pick a different group.';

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

        DB::transaction(function () use ($company, $partyType, $plans, $userId) {
            foreach ($plans as $role => $values) {
                AccPartyControlHead::updateOrCreate(
                    ['company_id' => $company->id, 'party_type' => $partyType, 'role' => $role],
                    $values + ['is_active' => true, 'created_by' => $userId],
                );
            }
        });

        return $this->heads($company, $partyType);
    }

    /**
     * Everything the setup card shows: per role the head, how many ledgers exist and are missing, and the next code.
     *
     * @return array{total: int, roles: array<string, array{head: ?AccPartyControlHead, linked: int, missing: int, locked: bool, next_code: ?string}>}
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
                'locked'    => AccPartyControlHead::isFundType($partyType) ? $head !== null : $linked > 0,
                'next_code' => $nextCode,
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
     * The party's ledger for this head; created under the head's group when it does not exist yet.
     */
    public function ensure(AccPartyControlHead $head, int $partyId, ?string $partyName): AccAccount
    {
        $existing = $this->link($head, $partyId);
        if ($existing) {
            return $existing->account;
        }

        return DB::transaction(function () use ($head, $partyId, $partyName) {
            $locked = AccPartyControlHead::with('group')->whereKey($head->id)->lockForUpdate()->firstOrFail();

            $existing = $this->link($locked, $partyId);
            if ($existing) {
                return $existing->account;
            }

            [$code, $nextSerial] = $this->nextCode($locked, $locked->next_serial);
            $group = $locked->group;
            // A fund's own ledger is a cash/bank ledger (listed in the cash and bank books). Its contra ledger is not, or the
            // books would show every account twice. Neither is a party, so they carry no party type.
            $account = AccAccount::create([
                'parent_id'    => $group->id,
                'code'         => $code,
                'name'         => $this->ledgerName($partyName, $partyId),
                'level'        => AccAccount::LEVEL_LEDGER,
                'type'         => $group->type,
                'nature'       => $group->nature,
                'is_group'     => false,
                'is_cash_bank' => $locked->party_type === AccPartyControlHead::TYPE_FUND,
                'party_type'   => AccPartyControlHead::isFundType($locked->party_type) ? null : $locked->party_type,
                'is_active'    => true,
            ]);

            AccPartyLedger::create([
                'company_id' => $locked->company_id,
                'party_type' => $locked->party_type,
                'party_id'   => $partyId,
                'role'       => $locked->role,
                'account_id' => $account->id,
            ]);

            $locked->update(['next_serial' => $nextSerial]);

            return $account;
        });
    }

    public function rename(Company $company, string $partyType, int $partyId, ?string $partyName): void
    {
        $name = $this->ledgerName($partyName, $partyId);

        foreach ($this->links($company, $partyType, $partyId) as $link) {
            $link->account->update(['name' => $name]);
        }
    }

    /**
     * A removed party loses its ledgers when they have no entries; ledgers with entries are only deactivated.
     */
    public function retire(Company $company, string $partyType, int $partyId): void
    {
        foreach ($this->links($company, $partyType, $partyId) as $link) {
            DB::transaction(function () use ($link) {
                $account = $link->account;

                if ($this->ledgerInUse($account->id)) {
                    $account->update(['is_active' => false]);

                    return;
                }

                $link->delete();
                $account->delete();
            });
        }
    }

    /**
     * The fund's ledger under the group of its account type; created when missing. Does nothing for a type
     * without a role (Mobile Banking, Others) or when the group of that role is not set. With $setUpHead a missing
     * group is first set to the suggested one (Cash at Office, Cash At Bank), so a new account always gets its ledger.
     */
    public function ensureFund(Company $company, ChevronAccount $fund, bool $setUpHead = false): ?AccAccount
    {
        $role = AccPartyControlHead::fundRoleFor($fund->account_type);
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
    public function ensureContra(Company $company, ChevronAccount $fund, bool $setUpHead = false): ?AccAccount
    {
        if (! AccPartyControlHead::fundRoleFor($fund->account_type)) {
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

        foreach (ChevronAccount::orderBy('id')->get() as $fund) {
            try {
                $this->ensureFundLedger($company, $partyType, $fund);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $this->linkCount($company, $partyType) - $before;
    }

    private function ensureFundLedger(Company $company, string $partyType, ChevronAccount $fund): ?AccAccount
    {
        return $partyType === AccPartyControlHead::TYPE_FUND_CONTRA ? $this->ensureContra($company, $fund) : $this->ensureFund($company, $fund);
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
     * (even a deactivated one) is never changed. A suggested group that is missing, is not a level 3 group of
     * the right type, or is already used by another head is not used.
     */
    private function setUpHead(Company $company, string $partyType, string $role): ?AccPartyControlHead
    {
        $scope = ['company_id' => $company->id, 'party_type' => $partyType];
        if (AccPartyControlHead::where($scope)->where('role', $role)->exists()) {
            return null;
        }

        $meta = AccPartyControlHead::rolesFor($partyType)[$role];
        $group = AccAccount::where('code', $meta['suggested_code'])->where('is_group', true)->first();
        if (! $group || $group->level !== AccAccount::LEVEL_LEDGER - 1 || $group->type !== $meta['type']) {
            return null;
        }
        if (AccPartyControlHead::where('company_id', $company->id)->where('group_account_id', $group->id)->exists()) {
            return null;
        }

        return AccPartyControlHead::create($scope + ['role' => $role, 'group_account_id' => $group->id, 'next_serial' => 1, 'is_active' => true]);
    }

    /**
     * Bring a fund's ledger in step after the fund was saved: drop a ledger of the old type, follow a rename,
     * and create the ledger when it is missing. With $setUpHead (the type changed) a missing group is set up first.
     */
    public function refreshFund(Company $company, ChevronAccount $fund, bool $rename = true, bool $setUpHead = false): void
    {
        $role = AccPartyControlHead::fundRoleFor($fund->account_type);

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
    public function fundLedgerName(ChevronAccount $fund): string
    {
        $bankType = AccPartyControlHead::FUND_ROLES[AccPartyControlHead::ROLE_BANK]['fund_type'];
        $parts = $fund->account_type === $bankType
            ? [$fund->account_no, $fund->account_name, $fund->bank_name, $fund->branch_name]
            : [$fund->account_name];

        return implode('_', array_filter(array_map(fn ($part) => trim((string) $part), $parts), fn (string $part) => $part !== ''));
    }

    /**
     * Why the fund's type cannot change to $newType: its ledger already has entries, and a ledger cannot move to another group.
     */
    public function fundTypeChangeBlocker(Company $company, ChevronAccount $fund, ?string $newType): ?string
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
     * @return Collection<int, array{fund: ChevronAccount, role: ?string, ledger: ?AccAccount}>
     */
    public function fundRows(Company $company): Collection
    {
        $links = AccPartyLedger::with('account')
            ->where($this->scope($company, AccPartyControlHead::TYPE_FUND))
            ->get()
            ->keyBy('party_id');

        return ChevronAccount::orderBy('account_type')->orderBy('account_no')->get()
            ->map(fn (ChevronAccount $fund) => [
                'fund'   => $fund,
                'role'   => AccPartyControlHead::fundRoleFor($fund->account_type),
                'ledger' => $links->get($fund->id)?->account,
            ]);
    }

    /**
     * The head a fund's ledger belongs under.
     *
     * @throws ValidationException when the type has no ledger or the group is not set
     */
    public function headForFund(Company $company, ChevronAccount $fund): AccPartyControlHead
    {
        $role = AccPartyControlHead::fundRoleFor($fund->account_type);
        if (! $role) {
            throw ValidationException::withMessages(['account_id' => "A {$fund->account_type} account has no ledger. Only Cash and Bank accounts do."]);
        }

        return $this->heads($company, AccPartyControlHead::TYPE_FUND)->get($role)
            ?? throw ValidationException::withMessages(['account_id' => 'Set the group for '.AccPartyControlHead::FUND_ROLES[$role]['for'].' first.']);
    }

    /**
     * Active ledgers directly under the fund's group that no fund or customer owns yet.
     *
     * @return Collection<int, AccAccount>
     */
    public function unlinkedLedgers(Company $company, ChevronAccount $fund, string $term = ''): Collection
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
    public function linkExisting(Company $company, ChevronAccount $fund, AccAccount $ledger): AccAccount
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
            ]);
            $ledger->update(['is_cash_bank' => true]);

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
                $account->update(['is_active' => false]);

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
     * @return array{processed: int, created: int, errors: list<string>, last_id: int, done: bool}
     */
    private function syncFunds(Company $company, string $partyType, int $afterId, int $limit): array
    {
        $funds = ChevronAccount::where('id', '>', $afterId)->orderBy('id')->limit($limit)->get();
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
            'errors'    => $errors,
            'last_id'   => $funds->isEmpty() ? $afterId : (int) $funds->last()->id,
            'done'      => $funds->count() < $limit,
        ];
    }

    /**
     * Create the missing ledgers for one batch of parties (oldest first), then report where to continue.
     *
     * @return array{processed: int, created: int, errors: list<string>, last_id: int, done: bool}
     */
    public function sync(Company $company, string $partyType, int $afterId = 0, int $limit = 100): array
    {
        if (AccPartyControlHead::isFundType($partyType)) {
            return $this->syncFunds($company, $partyType, $afterId, $limit);
        }

        [$table, $column] = $this->source($company, $partyType);

        $rows = DB::table($table)
            ->where('id', '>', $afterId)
            ->orderBy('id')
            ->limit($limit)
            ->get(['id', "{$column} as name"]);

        $before = $this->linkCount($company, $partyType);
        $errors = [];

        foreach ($rows as $row) {
            try {
                $this->ensureAll($company, $partyType, (int) $row->id, $row->name);
            } catch (Throwable $e) {
                if (count($errors) < 20) {
                    $errors[] = "#{$row->id} {$row->name}: {$e->getMessage()}";
                }
            }
        }

        return [
            'processed' => $rows->count(),
            'created'   => $this->linkCount($company, $partyType) - $before,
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
     * What a sync would create: counts plus the codes the first parties would get.
     *
     * @return array{total: int, roles: array<string, array{linked: int, missing: int}>, to_create: int, sample: list<array{party_id: int, name: string, codes: array<string, string>}>}
     */
    public function preview(Company $company, string $partyType, int $sampleSize = 10): array
    {
        [$table, $column] = $this->source($company, $partyType);
        $heads = $this->heads($company, $partyType);
        $status = $this->status($company, $partyType);

        $sample = [];
        if ($heads->isNotEmpty() && ! AccPartyControlHead::isFundType($partyType)) {
            $parties = DB::table("{$table} as p")
                ->where(function ($q) use ($company, $partyType, $heads) {
                    foreach ($heads->keys() as $role) {
                        $q->orWhereNotExists($this->hasLedger($company, $partyType, $role));
                    }
                })
                ->orderBy('p.id')
                ->limit($sampleSize)
                ->get(['p.id', "p.{$column} as name"]);

            $serials = $heads->map(fn ($head) => $head->next_serial)->all();
            foreach ($parties as $party) {
                $codes = [];
                foreach ($heads as $role => $head) {
                    $exists = AccPartyLedger::where($this->scope($company, $partyType))
                        ->where('role', $role)->where('party_id', $party->id)->exists();
                    if (! $exists) {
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

    private function ledgerName(?string $partyName, int $partyId): string
    {
        $name = trim((string) $partyName);

        return $name === '' ? "Party #{$partyId}" : Str::limit($name, 250, '');
    }

    private function link(AccPartyControlHead $head, int $partyId): ?AccPartyLedger
    {
        return AccPartyLedger::with('account')->where([
            'company_id' => $head->company_id,
            'party_type' => $head->party_type,
            'party_id'   => $partyId,
            'role'       => $head->role,
        ])->first();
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
     * @return array{company_id: int, party_type: string}
     */
    private function scope(Company $company, string $partyType): array
    {
        return ['company_id' => $company->id, 'party_type' => $partyType];
    }

    private function missingQuery(Company $company, string $partyType, string $role): Builder
    {
        return $this->roleQuery($company, $partyType, $role)->whereNotExists($this->hasLedger($company, $partyType, $role));
    }

    /**
     * The parties (alias p) that belong to a role: every customer, but only the funds of the role's account type.
     */
    private function roleQuery(Company $company, string $partyType, string $role): Builder
    {
        [$table] = $this->source($company, $partyType);
        $query = DB::table("{$table} as p");
        if ($partyType === AccPartyControlHead::TYPE_FUND_CONTRA) {
            return $query->whereIn('p.account_type', array_column(AccPartyControlHead::FUND_ROLES, 'fund_type'));
        }

        $fundType = AccPartyControlHead::rolesFor($partyType)[$role]['fund_type'] ?? null;

        return $fundType ? $query->where('p.account_type', $fundType) : $query;
    }

    /**
     * Parties that can have a ledger: all customers, or the funds whose account type has a role.
     */
    private function totalParties(Company $company, string $partyType): int
    {
        [$table] = $this->source($company, $partyType);
        $query = DB::table($table);

        if (AccPartyControlHead::isFundType($partyType)) {
            $query->whereIn('account_type', array_column(AccPartyControlHead::FUND_ROLES, 'fund_type'));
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
                ->where('l.company_id', $company->id)
                ->where('l.party_type', $partyType)
                ->where('l.role', $role);
        };
    }

    /**
     * @return array{0: string, 1: string} table and name column
     */
    private function source(Company $company, string $partyType): array
    {
        $source = AccPartyControlHead::isFundType($partyType)
            ? (self::FUND_SOURCES[$company->slug] ?? null)
            : $this->parties->source($company->slug, $partyType);

        return $source ?? throw new InvalidArgumentException("{$company->name} has no {$partyType} list.");
    }
}
