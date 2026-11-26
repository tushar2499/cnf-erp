<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Accounting\Mapping\DestroyMappingRequest;
use App\Http\Requests\Admin\Accounting\Mapping\FundLedgerOptionsRequest;
use App\Http\Requests\Admin\Accounting\Mapping\IndexMappingRequest;
use App\Http\Requests\Admin\Accounting\Mapping\LinkFundLedgerRequest;
use App\Http\Requests\Admin\Accounting\Mapping\SavePartyHeadsRequest;
use App\Http\Requests\Admin\Accounting\Mapping\StoreMappingRequest;
use App\Http\Requests\Admin\Accounting\Mapping\UpdateMappingRequest;
use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccPartyControlHead;
use App\Models\Accounting\AccTransactionMapping;
use App\Models\Chevron\ChevronAccount;
use App\Models\Company;
use App\Observers\ChevronCustomerObserver;
use App\Services\Accounting\MappingPageData;
use App\Services\Accounting\PartyHeadSaver;
use App\Services\Accounting\PartyLedgerService;
use App\Services\Accounting\Sources\MatchOptions;
use App\Services\Accounting\Sources\SourceRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MappingController extends Controller
{
    public function __construct(private SourceRegistry $registry) {}

    public function index(IndexMappingRequest $request, MappingPageData $pageData): View
    {
        return view('admin.accounting.mappings.index', $pageData->toArray());
    }

    public function savePartyHeads(SavePartyHeadsRequest $request, PartyHeadSaver $saver): JsonResponse
    {
        $partyType = $request->partyType();
        $company = $this->partyCompany((string) $request->validated('company'), $partyType);

        $message = $saver->save($company, $partyType, $request->validated('heads'), $request->user()->id);

        return response()->json(['message' => $message]);
    }

    /**
     * Existing ledgers a fund account can use (Select2 data): free ledgers under the group of the account's type.
     */
    public function fundLedgerOptions(FundLedgerOptionsRequest $request, PartyLedgerService $partyLedgers): JsonResponse
    {
        $fund = ChevronAccount::findOrFail($request->integer('fund_id'));
        $company = $this->partyCompany(ChevronCustomerObserver::COMPANY_SLUG, AccPartyControlHead::TYPE_FUND);

        $results = $partyLedgers->unlinkedLedgers($company, $fund, trim((string) $request->input('q')))
            ->map(fn (AccAccount $ledger) => ['id' => $ledger->id, 'text' => $ledger->code.' – '.$ledger->name]);

        return response()->json(['results' => $results]);
    }

    /**
     * Give a fund account its ledger: use the chosen existing ledger, or create a new one when none is chosen.
     */
    public function saveFundLedger(LinkFundLedgerRequest $request, ChevronAccount $fund, PartyLedgerService $partyLedgers): JsonResponse
    {
        $company = $this->partyCompany(ChevronCustomerObserver::COMPANY_SLUG, AccPartyControlHead::TYPE_FUND);
        $accountId = $request->validated('account_id');

        if ($accountId) {
            $ledger = $partyLedgers->linkExisting($company, $fund, AccAccount::findOrFail($accountId));
        } else {
            $partyLedgers->headForFund($company, $fund);
            $ledger = $partyLedgers->ensureFund($company, $fund);
        }

        return response()->json(['message' => "Ledger {$ledger->code} is now the ledger of {$fund->account_name}."]);
    }

    /**
     * The active control heads of the rule's company that a group can stand for, narrowed to the picked kind.
     * A group is a valid rule head only when exactly one is left.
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
            ->get();
    }

    private function partyCompany(string $slug, string $partyType = AccPartyControlHead::TYPE_CUSTOMER): Company
    {
        abort_unless(PartyLedgerService::isEnabled($slug, $partyType), 422, 'Own ledgers are not enabled for this company.');

        return Company::where('slug', $slug)->firstOrFail();
    }

    public function store(StoreMappingRequest $request): JsonResponse
    {
        $data = $this->validatedRule($request->validated());

        AccTransactionMapping::create($data + [
            'is_active'  => $request->boolean('is_active', true),
            'created_by' => $request->user()->id,
        ]);

        return response()->json(['message' => 'Mapping saved.']);
    }

    public function update(UpdateMappingRequest $request, AccTransactionMapping $mapping): JsonResponse
    {
        $data = $this->validatedRule($request->validated(), $mapping->id);

        $mapping->update($data + ['is_active' => $request->boolean('is_active', true)]);

        return response()->json(['message' => 'Mapping updated.']);
    }

    public function destroy(DestroyMappingRequest $request, AccTransactionMapping $mapping): JsonResponse
    {
        $mapping->delete();

        return response()->json(['message' => 'Mapping deleted.']);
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
