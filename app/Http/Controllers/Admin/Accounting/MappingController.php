<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Enums\Activity\AccountMappingActivityEnum;
use App\Enums\Activity\ActivityLogNameEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Accounting\Mapping\DestroyMappingRequest;
use App\Http\Requests\Admin\Accounting\Mapping\FundLedgerOptionsRequest;
use App\Http\Requests\Admin\Accounting\Mapping\IndexMappingRequest;
use App\Http\Requests\Admin\Accounting\Mapping\LinkFundLedgerRequest;
use App\Http\Requests\Admin\Accounting\Mapping\SavePartyHeadsRequest;
use App\Http\Requests\Admin\Accounting\Mapping\StoreMappingRequest;
use App\Http\Requests\Admin\Accounting\Mapping\SyncPartyLedgersRequest;
use App\Http\Requests\Admin\Accounting\Mapping\UpdateMappingRequest;
use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccFund;
use App\Models\Accounting\AccPartyControlHead;
use App\Models\Accounting\AccPartyLedger;
use App\Models\Accounting\AccTransactionMapping;
use App\Models\Company;
use App\Services\Accounting\JobCostLedgerService;
use App\Services\Accounting\MappingPageData;
use App\Services\Accounting\PartyHeadSaver;
use App\Services\Accounting\PartyLedgerService;
use App\Services\Accounting\Sources\MatchOptions;
use App\Services\Accounting\Sources\SourceRegistry;
use App\Services\ActivityLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MappingController extends Controller
{
    public function __construct(private SourceRegistry $registry, private ActivityLogService $activityLogService) {}

    public function index(IndexMappingRequest $request, MappingPageData $pageData): View
    {
        return view('admin.accounting.mappings.index', $pageData->toArray());
    }

    public function savePartyHeads(SavePartyHeadsRequest $request, PartyHeadSaver $saver, JobCostLedgerService $jobCostLedgers, PartyLedgerService $partyLedgers): JsonResponse
    {
        $partyType = $request->partyType();
        // Fund heads are one setup for all companies; every other card belongs to one company.
        $isCommon = AccPartyControlHead::isFundType($partyType);
        $company = $isCommon ? $partyLedgers->fundCompanies()->firstOrFail() : $this->partyCompany((string) $request->validated('company'), $partyType);
        $businessType = $request->businessType();
        $partyLedgers = $partyLedgers->forBusiness($businessType);
        $jobCostLedgers = $jobCostLedgers->forBusiness($businessType);
        $before = $this->headSnapshot($company, $partyType, $partyLedgers, $jobCostLedgers);

        $message = $isCommon
            ? $saver->saveCommonFunds($partyType, $request->validated('heads'), $request->user()->id)
            : $saver->forBusiness($businessType)->save($company, $partyType, $request->validated('heads'), $request->user()->id);

        $properties = $this->activityLogService->difference($before, $this->headSnapshot($company, $partyType, $partyLedgers, $jobCostLedgers));
        $properties['attributes']['result'] = $message;

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::ACCOUNT_MAPPING,
            description: AccountMappingActivityEnum::LEDGER_HEADS->value.': '.($isCommon ? 'Common Setup' : PartyLedgerService::setupName($company, $businessType)).' ('.$partyType.')',
            additionalProperties: $properties,
            event: AccountMappingActivityEnum::LEDGER_HEADS->name,
            companyId: $isCommon ? null : $company->id,
        );

        return response()->json(['message' => $message]);
    }

    /**
     * Give one batch of customers their missing ledgers. The page calls this until "done".
     */
    public function syncPartyLedgers(SyncPartyLedgersRequest $request, PartyLedgerService $partyLedgers): JsonResponse
    {
        $company = $this->partyCompany((string) $request->validated('company'));
        $businessType = (string) $request->validated('business');
        $partyLedgers = $partyLedgers->forBusiness($businessType);
        abort_if($partyLedgers->heads($company, AccPartyControlHead::TYPE_CUSTOMER)->isEmpty(), 422, 'Save the customer ledger heads first.');

        $batch = $partyLedgers->sync($company, AccPartyControlHead::TYPE_CUSTOMER, (int) $request->validated('after_id'));

        if ($batch['created'] + $batch['attached'] > 0) {
            $this->activityLogService->log(
                logName: ActivityLogNameEnum::ACCOUNT_MAPPING,
                description: AccountMappingActivityEnum::CUSTOMER_LEDGERS->value.': '.PartyLedgerService::setupName($company, $businessType),
                additionalProperties: ['attributes' => array_filter(['ledgers_created' => $batch['created'], 'ledgers_attached' => $batch['attached']])],
                event: AccountMappingActivityEnum::CUSTOMER_LEDGERS->name,
                companyId: $company->id,
            );
        }

        return response()->json($batch);
    }

    /**
     * Existing ledgers a fund account can use (Select2 data): free ledgers under the group of the account's type.
     */
    public function fundLedgerOptions(FundLedgerOptionsRequest $request, PartyLedgerService $partyLedgers): JsonResponse
    {
        $fund = AccFund::findOrFail($request->integer('fund_id'));
        $company = $this->partyCompany((string) $fund->company?->slug, AccPartyControlHead::TYPE_FUND);

        $results = $partyLedgers->unlinkedLedgers($company, $fund, trim((string) $request->input('q')))
            ->map(fn (AccAccount $ledger) => ['id' => $ledger->id, 'text' => $ledger->code.' – '.$ledger->name]);

        return response()->json(['results' => $results]);
    }

    /**
     * Give a fund account its ledger: use the chosen existing ledger, or create a new one when none is chosen.
     */
    public function saveFundLedger(LinkFundLedgerRequest $request, AccFund $fund, PartyLedgerService $partyLedgers): JsonResponse
    {
        $company = $this->partyCompany((string) $fund->company?->slug, AccPartyControlHead::TYPE_FUND);
        $accountId = $request->validated('account_id');
        $before = $this->fundLedgerLabel($company, $fund);

        if ($accountId) {
            $ledger = $partyLedgers->linkExisting($company, $fund, AccAccount::findOrFail($accountId));
        } else {
            $partyLedgers->headForFund($company, $fund);
            $ledger = $partyLedgers->ensureFund($company, $fund);
        }

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::ACCOUNT_MAPPING,
            description: AccountMappingActivityEnum::FUND_LEDGER->value.': '.$fund->account_name,
            subject: $fund,
            additionalProperties: $this->activityLogService->difference(
                array_filter(['ledger' => $before]),
                ['ledger' => $ledger->code.' '.$ledger->name],
            ),
            event: AccountMappingActivityEnum::FUND_LEDGER->name,
            companyId: $company->id,
        );

        return response()->json(['message' => "Ledger {$ledger->code} is now the ledger of {$fund->account_name}."]);
    }

    /**
     * The active control heads of the rule's company that a group can stand for, narrowed to the picked kind.
     * A group is a valid rule head only when exactly one is left. The heads of a business never count.
     *
     * @return Collection<int, AccPartyControlHead>
     */
    private function ruleHeads(string $companySlug, AccAccount $group, ?string $headType): Collection
    {
        return AccPartyControlHead::where('group_account_id', $group->id)
            ->whereIn('party_type', AccPartyControlHead::RULE_HEAD_TYPES)
            ->when($headType, fn ($q) => $q->where('party_type', $headType))
            ->where('is_active', true)
            ->whereHas('company', fn ($q) => $q->where('slug', $companySlug))
            ->get()
            ->reject(fn (AccPartyControlHead $head) => $head->isForBusiness());
    }

    private function partyCompany(string $slug, string $partyType = AccPartyControlHead::TYPE_CUSTOMER): Company
    {
        abort_unless(PartyLedgerService::isEnabled($slug, $partyType), 422, 'Own ledgers are not enabled for this company.');

        return Company::where('slug', $slug)->firstOrFail();
    }

    public function store(StoreMappingRequest $request): JsonResponse
    {
        $data = $this->validatedRule($request->validated());

        $mapping = AccTransactionMapping::create($data + [
            'is_active'  => $request->boolean('is_active', true),
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]);

        $this->logRule($mapping, AccountMappingActivityEnum::CREATE, ['attributes' => $this->ruleSnapshot($mapping)]);

        return response()->json(['message' => 'Mapping saved.']);
    }

    public function update(UpdateMappingRequest $request, AccTransactionMapping $mapping): JsonResponse
    {
        $data = $this->validatedRule($request->validated(), $mapping->id);

        $before = $this->ruleSnapshot($mapping);

        $mapping->update($data + ['is_active' => $request->boolean('is_active', true), 'updated_by' => $request->user()->id]);

        $this->logRule($mapping, AccountMappingActivityEnum::UPDATE, $this->activityLogService->difference($before, $this->ruleSnapshot($mapping->fresh())));

        return response()->json(['message' => 'Mapping updated.']);
    }

    public function destroy(DestroyMappingRequest $request, AccTransactionMapping $mapping): JsonResponse
    {
        DB::transaction(function () use ($mapping) {
            $this->logRule($mapping, AccountMappingActivityEnum::DELETE, ['old' => $this->ruleSnapshot($mapping)]);

            $mapping->delete();
        });

        return response()->json(['message' => 'Mapping deleted.']);
    }

    /**
     * A posting rule in words, for the activity log.
     *
     * @return array<string, ?string>
     */
    private function ruleSnapshot(AccTransactionMapping $mapping): array
    {
        $source = $this->registry->has($mapping->source_type) ? $this->registry->get($mapping->source_type) : null;
        $head = fn (?AccAccount $account, ?string $headType) => trim(($account?->code).' '.($account?->name)).($headType ? " (per {$headType})" : '');

        return [
            'document'    => $source?->label() ?? $mapping->source_type,
            'amount_part' => $source?->components()[$mapping->component]['label'] ?? $mapping->component,
            'match_value' => $mapping->match_key ?: null,
            'debit_head'  => $head($mapping->debitAccount, $mapping->debit_head_type),
            'credit_head' => $head($mapping->creditAccount, $mapping->credit_head_type),
            'active'      => $mapping->is_active ? 'Yes' : 'No',
        ];
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function logRule(AccTransactionMapping $mapping, AccountMappingActivityEnum $event, array $properties): void
    {
        $rule = $this->ruleSnapshot($mapping);
        $slug = $this->registry->has($mapping->source_type) ? $this->registry->get($mapping->source_type)->companySlug() : null;

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::ACCOUNT_MAPPING,
            description: $event->value.': '.$rule['document'].' / '.$rule['amount_part'],
            subject: $mapping,
            additionalProperties: $properties,
            event: $event->name,
            companyId: $slug ? Company::where('slug', $slug)->value('id') : null,
        );
    }

    /**
     * @return array<string, string> role => "code name"
     */
    private function headSnapshot(Company $company, string $partyType, PartyLedgerService $partyLedgers, JobCostLedgerService $jobCostLedgers): array
    {
        // The job cost card stores ledgers; the other cards store a group per role.
        if ($partyType === AccPartyControlHead::TYPE_JOB_COST) {
            return $jobCostLedgers->savedLedgers($company->slug)->map(fn (AccAccount $a) => "{$a->code} {$a->name}")->all();
        }

        return $partyLedgers->heads($company, $partyType)
            ->map(fn (AccPartyControlHead $head) => "{$head->group?->code} {$head->group?->name}")
            ->all();
    }

    private function fundLedgerLabel(Company $company, AccFund $fund): ?string
    {
        $account = AccPartyLedger::with('account')
            ->where(['company_id' => $company->id, 'party_type' => AccPartyControlHead::TYPE_FUND, 'party_id' => $fund->id])
            ->first()?->account;

        return $account ? "{$account->code} {$account->name}" : null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validatedRule(array $data, ?int $ignoreId = null): array
    {
        if (! $this->registry->has($data['source_type'])) {
            throw ValidationException::withMessages(['source_type' => 'Unknown document type.']);
        }

        $components = $this->registry->get($data['source_type'])->components();
        $component = $components[$data['component']] ?? null;
        if (! $component) {
            throw ValidationException::withMessages(['component' => 'Unknown amount part for this document.']);
        }

        $matchKey = (string) ($data['match_key'] ?? '');
        if ($matchKey !== '' && ! array_key_exists($matchKey, MatchOptions::options($component['match'] ?? ''))) {
            throw ValidationException::withMessages(['match_key' => 'Invalid value for this amount part.']);
        }

        $companySlug = $this->registry->get($data['source_type'])->companySlug();
        $headTypes = ['debit' => null, 'credit' => null];
        foreach (array_keys($headTypes) as $side) {
            $field = "{$side}_account_id";
            $account = AccAccount::findOrFail($data[$field]);
            if (! $account->is_group) {
                continue;
            }

            $heads = $this->ruleHeads($companySlug, $account, $data["{$side}_head_type"] ?? null);
            if ($heads->isEmpty()) {
                throw ValidationException::withMessages([$field => 'Pick a ledger account, or a "Per customer (auto)", "Per fund (auto)" or "Per branch (auto)" head.']);
            }
            if ($heads->count() > 1) {
                throw ValidationException::withMessages([$field => 'More than one kind of head uses this group. Pick its "Per ... (auto)" option.']);
            }

            $headTypes[$side] = $heads->first()->party_type;
            if ($headTypes[$side] === AccPartyControlHead::TYPE_FUND && ($component['match'] ?? null) !== 'chevron_account') {
                throw ValidationException::withMessages([$field => '"Per fund (auto)" works only for amount parts received in a fund account.']);
            }
        }

        // The same group is fine on both sides when it stands for two different kinds of head.
        if ((int) $data['debit_account_id'] === (int) $data['credit_account_id'] && $headTypes['debit'] === $headTypes['credit']) {
            throw ValidationException::withMessages(['credit_account_id' => 'The debit and credit heads must be different.']);
        }

        $duplicate = AccTransactionMapping::where([
            'source_type' => $data['source_type'],
            'component'   => $data['component'],
            'match_key'   => $matchKey,
        ])->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists();
        if ($duplicate) {
            throw ValidationException::withMessages(['match_key' => 'A rule for this amount part and value already exists — edit it instead.']);
        }

        return [
            'source_type'       => $data['source_type'],
            'component'         => $data['component'],
            'match_key'         => $matchKey,
            'debit_account_id'  => $data['debit_account_id'],
            'debit_head_type'   => $headTypes['debit'],
            'credit_account_id' => $data['credit_account_id'],
            'credit_head_type'  => $headTypes['credit'],
        ];
    }
}
