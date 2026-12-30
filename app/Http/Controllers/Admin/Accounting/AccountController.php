<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Enums\Activity\AccountActivityEnum;
use App\Enums\Activity\ActivityLogNameEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Accounting\Account\DestroyAccountRequest;
use App\Http\Requests\Admin\Accounting\Account\ImportAccountRequest;
use App\Http\Requests\Admin\Accounting\Account\ImportPreviewAccountRequest;
use App\Http\Requests\Admin\Accounting\Account\IndexAccountRequest;
use App\Http\Requests\Admin\Accounting\Account\LedgerOptionsAccountRequest;
use App\Http\Requests\Admin\Accounting\Account\OptionsAccountRequest;
use App\Http\Requests\Admin\Accounting\Account\StoreAccountRequest;
use App\Http\Requests\Admin\Accounting\Account\UpdateAccountRequest;
use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccPartyControlHead;
use App\Models\Accounting\AccPartyLedger;
use App\Services\Accounting\ChartOfAccountImporter;
use App\Services\Accounting\JobCostLedgerService;
use App\Services\ActivityLogService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Yajra\DataTables\Facades\DataTables;

class AccountController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService) {}

    public function index(IndexAccountRequest $request)
    {
        $filters = $request->filters();
        $filterGroups = $this->filterGroups($filters);
        if ($filterGroups->isEmpty()) {
            unset($filters['parent_id']);
        }

        if ($request->ajax()) {
            $user = $request->user();
            $canEdit = $user->hasPermission('admin.accounting.coa.edit');
            $canDelete = $user->hasPermission('admin.accounting.coa.delete');

            $query = AccAccount::query()
                ->leftJoin('acc_accounts as parents', 'parents.id', '=', 'acc_accounts.parent_id')
                ->select('acc_accounts.*', 'parents.code as parent_code', 'parents.name as parent_name');

            $this->applyFilters($query, $filters, $filterGroups);

            return DataTables::of($query)
                ->addIndexColumn()
                ->editColumn('name', fn ($row) => '<span style="padding-left:'.(($row->level - 1) * 1.1).'rem" class="'.($row->is_group ? 'fw-semibold' : '').'">'.e($row->name).'</span>')
                ->addColumn('level_name', fn ($row) => AccAccount::LEVEL_NAMES[$row->level] ?? $row->level)
                ->editColumn('type', fn ($row) => ucfirst($row->type))
                ->editColumn('nature', fn ($row) => strtoupper($row->nature))
                ->addColumn('parent', fn ($row) => $row->parent_code ? e($row->parent_code.' – '.$row->parent_name) : '')
                ->addColumn('flags', function ($row) {
                    $flags = [];
                    if ($row->is_group) {
                        $flags[] = '<span class="badge bg-secondary">Group</span>';
                    }
                    if ($row->is_cash_bank) {
                        $flags[] = '<span class="badge bg-info text-dark">Cash/Bank</span>';
                    }
                    if ($row->party_type) {
                        $flags[] = '<span class="badge bg-warning text-dark">'.ucfirst($row->party_type).' control</span>';
                    }

                    return implode(' ', $flags);
                })
                ->addColumn('status_badge', fn ($row) => $row->is_active
                    ? '<span class="badge bg-success">Active</span>'
                    : '<span class="badge bg-danger">Inactive</span>')
                ->filterColumn('parent', fn ($q, $k) => $q->where(fn ($w) => $w->where('parents.code', 'like', "%{$k}%")->orWhere('parents.name', 'like', "%{$k}%")))
                ->filterColumn('code', fn ($q, $k) => $q->where('acc_accounts.code', 'like', "{$k}%"))
                ->filterColumn('name', fn ($q, $k) => $q->where('acc_accounts.name', 'like', "%{$k}%"))
                ->orderColumn('code', 'acc_accounts.code $1')
                ->orderColumn('level_name', 'acc_accounts.level $1')
                ->addColumn('action', function ($row) use ($canEdit, $canDelete) {
                    $html = '';
                    if ($canEdit) {
                        $html .= '<button class="btn btn-sm btn-outline-secondary btn-edit me-1"
                            data-id="'.$row->id.'"
                            data-code="'.e($row->code).'"
                            data-name="'.e($row->name).'"
                            data-parent="'.e($row->parent_code ? $row->parent_code.' – '.$row->parent_name : '—').'"
                            data-type="'.$row->type.'"
                            data-nature="'.$row->nature.'"
                            data-is_group="'.(int) $row->is_group.'"
                            data-is_cash_bank="'.(int) $row->is_cash_bank.'"
                            data-party_type="'.e($row->party_type).'"
                            data-is_active="'.(int) $row->is_active.'"
                            title="Edit" aria-label="Edit '.e($row->name).'"><i class="fa fa-edit"></i></button>';
                    }
                    if ($canDelete) {
                        $html .= '<button class="btn btn-sm btn-outline-danger btn-delete"
                            data-url="'.route('admin.accounting.accounts.destroy', $row->id).'"
                            data-name="'.e($row->code.' '.$row->name).'"
                            title="Delete" aria-label="Delete '.e($row->name).'"><i class="fa fa-trash"></i></button>';
                    }

                    return $html;
                })
                ->rawColumns(['name', 'flags', 'status_badge', 'action'])
                ->make(true);
        }

        return view('admin.accounting.accounts.index', [
            'types'        => AccAccount::TYPES,
            'filters'      => $filters,
            'filterGroups' => $filterGroups,
        ]);
    }

    /**
     * The groups selected in the "Under group" filter; ids that no longer exist or are not groups are dropped.
     *
     * @param  array<string, list<string|int>>  $filters
     * @return Collection<int, AccAccount>
     */
    private function filterGroups(array $filters): Collection
    {
        if (! isset($filters['parent_id'])) {
            return collect();
        }

        return AccAccount::where('is_group', true)->whereIn('id', $filters['parent_id'])->orderBy('code')->get();
    }

    /**
     * Narrow the joined account query. Values inside one filter are OR-ed, filters are AND-ed.
     * Every column is qualified because `parents` shares the table.
     *
     * @param  Builder<AccAccount>  $query
     * @param  array<string, list<string|int>>  $filters
     * @param  Collection<int, AccAccount>  $groups
     */
    private function applyFilters(Builder $query, array $filters, Collection $groups): void
    {
        $query
            ->when(isset($filters['type']), fn ($q) => $q->whereIn('acc_accounts.type', $filters['type']))
            ->when(isset($filters['nature']), fn ($q) => $q->whereIn('acc_accounts.nature', $filters['nature']))
            ->when(isset($filters['status']), fn ($q) => $q->whereIn('acc_accounts.is_active', array_map(fn ($status) => $status === 'active', $filters['status'])))
            ->when(isset($filters['level']), fn ($q) => $q->where(fn ($w) => $w
                ->whereIn('acc_accounts.level', $filters['level'])
                ->orWhere('acc_accounts.level', AccAccount::LEVEL_LEDGER)))
            ->when(isset($filters['flag']), fn ($q) => $q->where(function ($w) use ($filters) {
                foreach ($filters['flag'] as $flag) {
                    if ($flag === 'cash_bank') {
                        $w->orWhere('acc_accounts.is_cash_bank', true);
                    } else {
                        $w->orWhere('acc_accounts.party_type', $flag);
                    }
                }
            }))
            ->when($groups->isNotEmpty(), fn ($q) => $q->where(function ($w) use ($groups) {
                foreach ($groups as $group) {
                    $w->orWhere('acc_accounts.code', 'like', $group->code.'%');
                }
            }));
    }

    /**
     * Group accounts for the parent picker (Select2).
     */
    public function parents(OptionsAccountRequest $request): JsonResponse
    {
        $term = trim((string) $request->q);

        $results = AccAccount::where('is_group', true)
            ->when($request->filled('level'), fn ($q) => $q->where('level', $request->integer('level')))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->input('type')))
            ->when($request->filled('types'), fn ($q) => $q->whereIn('type', $request->input('types')))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('code', 'like', "{$term}%")->orWhere('name', 'like', "%{$term}%")))
            ->orderBy('code')
            ->limit(50)
            ->get(['id', 'code', 'name', 'level'])
            ->map(fn ($a) => ['id' => $a->id, 'code' => $a->code, 'text' => $a->code.' – '.$a->name.' ('.AccAccount::LEVEL_NAMES[$a->level].')']);

        return response()->json(['results' => $results]);
    }

    /**
     * Postable ledgers for account pickers (Select2). Mappings and vouchers get active ledgers only. The ledger report
     * sends "report", which also lists inactive ledgers (they keep their history) and names the parent group.
     */
    public function ledgers(LedgerOptionsAccountRequest $request, JobCostLedgerService $jobCostLedgers): JsonResponse
    {
        $term = trim((string) $request->q);

        $pinned = $this->partyHeadOptions($request, $term)->concat($this->jobCostOptions($request, $jobCostLedgers, $term));

        $forReport = $request->boolean('report');

        $results = AccAccount::where('is_group', false)
            ->when($forReport, fn ($q) => $q->with('parent:id,name'), fn ($q) => $q->where('is_active', true))
            ->when($request->boolean('cash_bank'), fn ($q) => $q->where('is_cash_bank', true))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->input('type')))
            // A pinned ledger is not listed a second time. Head options have text ids, so they never match here.
            ->whereNotIn('id', $pinned->pluck('id')->filter(fn ($id) => is_int($id))->values()->all())
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('code', 'like', "{$term}%")->orWhere('name', 'like', "%{$term}%")))
            ->orderBy('code')
            ->limit(50)
            ->get(['id', 'parent_id', 'code', 'name', 'party_type', 'is_cash_bank', 'is_active'])
            ->map(fn ($a) => ['id' => $a->id, 'text' => $forReport ? $a->labelWithGroup() : $a->code.' – '.$a->name, 'party_type' => $a->party_type]);

        return response()->json(['results' => $pinned->concat($results)->values()]);
    }

    /**
     * The company's saved company ledgers (job cost and Sales), pinned in the mapping rule pickers so that they are not
     * confused with the similarly named "_Import" and "_Export" ledgers.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function jobCostOptions(LedgerOptionsAccountRequest $request, JobCostLedgerService $jobCostLedgers, string $term): Collection
    {
        if (! $request->boolean('with_party_heads') || $request->boolean('cash_bank') || ! $request->filled('company')) {
            return collect();
        }

        return $jobCostLedgers->savedLedgers((string) $request->input('company'))
            ->map(fn (AccAccount $ledger) => [
                'id'         => $ledger->id,
                'text'       => 'Company – '.$ledger->code.' – '.$ledger->name,
                'party_type' => $ledger->party_type,
            ])
            ->filter(fn (array $option) => $term === '' || str_contains(strtolower($option['text']), strtolower($term)))
            ->values();
    }

    /**
     * "Per customer (auto)" heads of the company, one "Per fund (auto)" head and the "Per branch (auto)" head, pinned
     * above the ledgers in the mapping rule pickers. The fund head is only offered for amount parts received in a fund account.
     * The heads of a business are left out, because a rule cannot say which business it means.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function partyHeadOptions(LedgerOptionsAccountRequest $request, string $term): Collection
    {
        if (! $request->boolean('with_party_heads') || $request->boolean('cash_bank') || ! $request->filled('company')) {
            return collect();
        }

        $heads = AccPartyControlHead::with('group')
            ->where('is_active', true)
            ->whereHas('company', fn ($q) => $q->where('slug', $request->input('company')))
            ->orderBy('id')
            ->get()
            ->reject(fn (AccPartyControlHead $head) => $head->isForBusiness());

        // The id carries the kind of head, because several kinds can share one group.
        $optionId = fn (AccPartyControlHead $head) => "{$head->group_account_id}:{$head->party_type}";

        $options = $heads->where('party_type', AccPartyControlHead::TYPE_CUSTOMER)
            ->map(fn (AccPartyControlHead $head) => [
                'id'         => $optionId($head),
                'text'       => 'Per customer (auto) – '.AccPartyControlHead::ROLES[$head->role]['label'].' ('.$head->group->code.')',
                'party_type' => $head->party_type,
                'per_party'  => true,
            ]);

        $fundHead = $heads->firstWhere('party_type', AccPartyControlHead::TYPE_FUND);
        if ($fundHead && $request->input('match') === 'chevron_account') {
            $options->push([
                'id'         => $optionId($fundHead),
                'text'       => 'Per fund (auto) – Cash / Bank funds ('.$fundHead->group->code.')',
                'party_type' => null,
                'per_party'  => true,
            ]);
        }

        $branchHead = $heads->firstWhere('party_type', AccPartyControlHead::TYPE_BRANCH);
        if ($branchHead) {
            $options->push([
                'id'         => $optionId($branchHead),
                'text'       => 'Per branch (auto) – '.AccPartyControlHead::BRANCH_ROLES[$branchHead->role]['label'].' ('.$branchHead->group->code.')',
                'party_type' => null,
                'per_party'  => true,
            ]);
        }

        return $options
            ->filter(fn (array $option) => $term === '' || str_contains(strtolower($option['text']), strtolower($term)))
            ->values();
    }

    /**
     * Suggested code and inherited type for a new child of the given parent.
     */
    public function nextCode(OptionsAccountRequest $request): JsonResponse
    {
        $parent = AccAccount::where('is_group', true)->findOrFail($request->integer('parent_id'));

        return response()->json([
            'code'     => $parent->nextChildCode(),
            'level'    => $parent->level + 1,
            'is_group' => $parent->level + 1 < AccAccount::LEVEL_LEDGER,
            'type'     => $parent->type,
            'nature'   => $parent->nature,
        ]);
    }

    public function store(StoreAccountRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $parent = $request->parentAccount();
        $level = $parent ? $parent->level + 1 : AccAccount::LEVEL_MASTER;
        $isLedger = $level === AccAccount::LEVEL_LEDGER;

        $account = AccAccount::create([
            'parent_id'    => $parent?->id,
            'code'         => $validated['code'],
            'name'         => $validated['name'],
            'level'        => $level,
            'type'         => $parent ? $parent->type : $validated['type'],
            'nature'       => $validated['nature'],
            'is_group'     => ! $isLedger,
            'is_cash_bank' => $isLedger && $request->boolean('is_cash_bank'),
            'party_type'   => $isLedger ? ($validated['party_type'] ?? null) : null,
            'is_active'    => $request->boolean('is_active', true),
            'created_by'   => $request->user()->id,
            'updated_by'   => $request->user()->id,
        ]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::ACCOUNT,
            description: AccountActivityEnum::CREATE->value.': '.$account->code.' '.$account->name,
            subject: $account,
            additionalProperties: ['attributes' => $this->activityLogService->values($account)],
            event: AccountActivityEnum::CREATE->name,
        );

        return response()->json(['message' => 'Account created successfully.']);
    }

    public function update(UpdateAccountRequest $request, AccAccount $account): JsonResponse
    {
        $validated = $request->validated();

        $original = $account->getRawOriginal();

        $account->update([
            'name'         => $validated['name'],
            'nature'       => $validated['nature'],
            'is_cash_bank' => ! $account->is_group && $request->boolean('is_cash_bank'),
            'party_type'   => $account->is_group ? null : ($validated['party_type'] ?? null),
            'is_active'    => $request->boolean('is_active', true),
            'updated_by'   => $request->user()->id,
        ]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::ACCOUNT,
            description: AccountActivityEnum::UPDATE->value.': '.$account->code.' '.$account->name,
            subject: $account,
            additionalProperties: $this->activityLogService->changes($account, $original),
            event: AccountActivityEnum::UPDATE->name,
        );

        return response()->json(['message' => 'Account updated successfully.']);
    }

    public function destroy(DestroyAccountRequest $request, AccAccount $account): JsonResponse
    {
        if ($account->children()->exists()) {
            return response()->json(['message' => 'Remove or move its child accounts first.'], 422);
        }

        if (AccPartyLedger::where('account_id', $account->id)->exists()) {
            return response()->json(['message' => 'This ledger belongs to a ledger head setup, so it cannot be deleted.'], 422);
        }

        DB::transaction(function () use ($account) {
            $this->activityLogService->log(
                logName: ActivityLogNameEnum::ACCOUNT,
                description: AccountActivityEnum::DELETE->value.': '.$account->code.' '.$account->name,
                subject: $account,
                additionalProperties: ['old' => $this->activityLogService->values($account)],
                event: AccountActivityEnum::DELETE->name,
            );

            $account->delete();
        });

        return response()->json(['message' => 'Account deleted.']);
    }

    public function importPreview(ImportPreviewAccountRequest $request, ChartOfAccountImporter $importer): JsonResponse
    {
        try {
            return response()->json($importer->parse($request->file('file')->getPathname()));
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function import(ImportAccountRequest $request, ChartOfAccountImporter $importer): JsonResponse
    {
        try {
            $result = $importer->import($request->file('file')->getPathname(), $request->user()->id);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $response = [
            'message' => "Chart of accounts imported: {$result['created']} created, {$result['updated']} updated.",
        ] + $result;

        $this->activityLogService->logImport(ActivityLogNameEnum::ACCOUNT, 'chart of accounts', $response);

        return response()->json($response);
    }
}
