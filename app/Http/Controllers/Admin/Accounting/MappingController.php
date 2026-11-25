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
use App\Services\Accounting\PartyLedgerService;
use App\Services\Accounting\Sources\MatchOptions;
use App\Services\Accounting\Sources\SourceRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MappingController extends Controller
{
    public function __construct(private SourceRegistry $registry) {}

    public function index(IndexMappingRequest $request, PartyLedgerService $partyLedgers)
    {
        $mappings = AccTransactionMapping::with(['debitAccount', 'creditAccount'])
            ->orderBy('source_type')->orderBy('component')->orderBy('match_key')
            ->get()
            ->groupBy('source_type');

        $companies = Company::whereIn('slug', collect($this->registry->all())->map->companySlug()->unique())
            ->orderBy('id')->get(['id', 'name', 'slug']);

        $sources = collect($this->registry->all())->map(fn ($s) => [
            'key'        => $s->key(),
            'label'      => $s->label(),
            'company'    => $s->companySlug(),
            'components' => $s->components(),
        ]);

        $matchOptions = $sources->flatMap(fn ($s) => collect($s['components'])->pluck('match')->filter())
            ->unique()
            ->mapWithKeys(fn ($type) => [$type => ['label' => MatchOptions::LABELS[$type] ?? $type, 'options' => MatchOptions::options($type)]]);

        $partyOverview = $companies
            ->filter(fn (Company $company) => PartyLedgerService::isEnabled($company->slug))
            ->mapWithKeys(fn (Company $company) => [$company->slug => $partyLedgers->overview($company, AccPartyControlHead::TYPE_CUSTOMER)]);

        $fundCompanies = $companies->filter(fn (Company $company) => PartyLedgerService::isEnabled($company->slug, AccPartyControlHead::TYPE_FUND));
        $fundOverview = $fundCompanies->mapWithKeys(fn (Company $company) => [$company->slug => $partyLedgers->overview($company, AccPartyControlHead::TYPE_FUND)]);

        $contraOverview = $fundCompanies->mapWithKeys(fn (Company $company) => [$company->slug => $partyLedgers->overview($company, AccPartyControlHead::TYPE_FUND_CONTRA)]);

        $suggestedCodes = collect(AccPartyControlHead::ROLES)->merge(AccPartyControlHead::FUND_ROLES)->merge(AccPartyControlHead::CONTRA_ROLES)->pluck('suggested_code')->all();
        $suggestedGroups = AccAccount::where('is_group', true)->whereIn('code', $suggestedCodes)->get()->keyBy('code');
        $groupSuggestions = [
            AccPartyControlHead::TYPE_CUSTOMER => collect(AccPartyControlHead::ROLES)->map(fn (array $meta) => $suggestedGroups->get($meta['suggested_code'])),
            AccPartyControlHead::TYPE_FUND     => collect(AccPartyControlHead::FUND_ROLES)->map(fn (array $meta) => $suggestedGroups->get($meta['suggested_code'])),
        ];

        $groupSuggestions[AccPartyControlHead::TYPE_FUND_CONTRA] = collect(AccPartyControlHead::CONTRA_ROLES)->map(fn (array $meta) => $suggestedGroups->get($meta['suggested_code']));

        $partyGroups = AccPartyControlHead::where('is_active', true)->whereIn('party_type', [AccPartyControlHead::TYPE_CUSTOMER, AccPartyControlHead::TYPE_FUND])->get()
            ->mapWithKeys(fn (AccPartyControlHead $head) => [$head->group_account_id => $head->party_type === AccPartyControlHead::TYPE_FUND
                ? ['kind' => AccPartyControlHead::TYPE_FUND, 'label' => 'Cash / Bank funds']
                : ['kind' => AccPartyControlHead::TYPE_CUSTOMER, 'label' => AccPartyControlHead::ROLES[$head->role]['label'] ?? $head->role]]);

        return view('admin.accounting.mappings.index', compact('mappings', 'companies', 'sources', 'matchOptions', 'partyOverview', 'fundOverview', 'contraOverview', 'groupSuggestions', 'partyGroups'));
    }

    public function savePartyHeads(SavePartyHeadsRequest $request, PartyLedgerService $partyLedgers): JsonResponse
    {
        $partyType = $request->partyType();
        $company = $this->partyCompany((string) $request->validated('company'), $partyType);
        $partyLedgers->saveHeads($company, $partyType, $request->validated('heads'), $request->user()->id);

        if (AccPartyControlHead::isFundType($partyType)) {
            $created = $partyLedgers->createMissingFundLedgers($company, $partyType);
            $saved = $partyType === AccPartyControlHead::TYPE_FUND_CONTRA ? 'Contra Assets ledger head saved.' : 'Fund ledger heads saved.';

            return response()->json(['message' => $saved.($created > 0 ? " {$created} ".Str::plural('ledger', $created).' created for existing accounts.' : '')]);
        }

        return response()->json(['message' => 'Customer ledger heads saved.']);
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
     * A group is a valid rule head only when it is an active party control head of the rule's company.
     */
    private function partyHead(string $companySlug, AccAccount $group): ?AccPartyControlHead
    {
        return AccPartyControlHead::where('group_account_id', $group->id)
            ->whereIn('party_type', [AccPartyControlHead::TYPE_CUSTOMER, AccPartyControlHead::TYPE_FUND])
            ->where('is_active', true)
            ->whereHas('company', fn ($q) => $q->where('slug', $companySlug))
            ->first();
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
        foreach (['debit_account_id', 'credit_account_id'] as $field) {
            $account = AccAccount::findOrFail($data[$field]);
            if (! $account->is_group) {
                continue;
            }

            $head = $this->partyHead($companySlug, $account);
            if (! $head) {
                throw ValidationException::withMessages([$field => 'Pick a ledger account, or a "Per customer (auto)" or "Per fund (auto)" head.']);
            }
            if ($head->party_type === AccPartyControlHead::TYPE_FUND && ($component['match'] ?? null) !== 'chevron_account') {
                throw ValidationException::withMessages([$field => '"Per fund (auto)" works only for amount parts received in a fund account.']);
            }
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
            'credit_account_id' => $data['credit_account_id'],
        ];
    }
}
