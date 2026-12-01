<?php

namespace App\Services\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccPartyControlHead;
use App\Models\Accounting\AccTransactionMapping;
use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronJobExpense;
use App\Models\Chevron\ChevronMoneyReceipt;
use App\Models\Company;
use App\Services\Accounting\Sources\AccountingSource;
use App\Services\Accounting\Sources\Chevron\JobCostTransferSource;
use App\Services\Accounting\Sources\MatchOptions;
use App\Services\Accounting\Sources\SourceRegistry;
use Closure;
use Illuminate\Support\Collection;

/**
 * Collects everything the Transaction Mapping page shows.
 */
class MappingPageData
{
    /** What each kind of control head keeps under its group, for the "also holds" note on the setup cards. */
    private const USAGE_LABELS = [
        AccPartyControlHead::TYPE_CUSTOMER    => 'Customer ledgers',
        AccPartyControlHead::TYPE_FUND        => 'Cash / Bank fund ledgers',
        AccPartyControlHead::TYPE_FUND_CONTRA => 'Contra ledgers',
        AccPartyControlHead::TYPE_BRANCH      => 'Branch parking ledgers',
        AccPartyControlHead::TYPE_JOB_COST    => 'Company ledgers',
    ];

    /**
     * Documents whose posting rules are not used for now, so the page leaves out their section. A section still shows
     * while it has a saved rule, because that rule keeps working on the Posting screen and must stay editable.
     */
    private const PARKED_RULE_SOURCES = [
        ChevronBill::ACCOUNTING_SOURCE,
        ChevronJobExpense::POSTING_SOURCE,
        JobCostTransferSource::KEY,
        ChevronMoneyReceipt::ACCOUNTING_SOURCE,
    ];

    public function __construct(
        private SourceRegistry $registry,
        private PartyLedgerService $partyLedgers,
        private JobCostLedgerService $jobCostLedgers,
    ) {}

    /**
     * The view data of admin.accounting.mappings.index.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $companies = $this->companies();
        $sources = $this->sources();
        $mappings = $this->mappings();
        $parkingGroup = $this->partyLedgers->parkingGroup();
        $headsByGroup = AccPartyControlHead::where('is_active', true)->get()->groupBy('group_account_id');

        return [
            // Posting rules.
            'companies'    => $companies,
            'sources'      => $sources,
            'ruleSources'  => $this->ruleSources($sources, $mappings),
            'mappings'     => $mappings,
            'matchOptions' => $this->matchOptions($sources),

            // Ledger head cards, each keyed by company slug.
            'partyOverview' => $this->overviews($companies, AccPartyControlHead::TYPE_CUSTOMER),
            'fundOverview'  => $this->overviews($companies, AccPartyControlHead::TYPE_FUND),
            // Contra ledgers belong to the fund accounts, so they show wherever funds do.
            'contraOverview' => $this->overviews($companies, AccPartyControlHead::TYPE_FUND_CONTRA, AccPartyControlHead::TYPE_FUND),
            'branchOverview' => $this->overviews($companies, AccPartyControlHead::TYPE_BRANCH),
            'branchRows'     => $this->perCompany($companies, AccPartyControlHead::TYPE_BRANCH, fn (Company $company) => $this->partyLedgers->branchRows($company)),
            'jobCostRows'    => $this->perCompany($companies, AccPartyControlHead::TYPE_JOB_COST, fn (Company $company) => $this->jobCostLedgers->rows($company)),

            // Group pickers on those cards.
            'groupSuggestions' => $this->groupSuggestions($parkingGroup),
            // The parking group is found by name; when the chart has none, the card offers to create it.
            'newParkingGroup' => $parkingGroup ? null : $this->partyLedgers->newParkingGroup(),
            'groupUsage'      => $this->groupUsage($headsByGroup),
            'partyGroups'     => $this->partyGroups($headsByGroup),
        ];
    }

    /** Companies that have at least one document to map. */
    private function companies(): Collection
    {
        $slugs = collect($this->registry->all())->map->companySlug()->unique();

        return Company::whereIn('slug', $slugs)->orderBy('id')->get(['id', 'name', 'slug']);
    }

    private function sources(): Collection
    {
        return collect($this->registry->all())->map(fn (AccountingSource $source) => [
            'key'        => $source->key(),
            'label'      => $source->label(),
            'company'    => $source->companySlug(),
            'components' => $source->components(),
        ]);
    }

    /** The documents that get a posting rule section: all but the parked ones without a saved rule. */
    private function ruleSources(Collection $sources, Collection $mappings): Collection
    {
        return $sources->reject(
            fn (array $source) => in_array($source['key'], self::PARKED_RULE_SOURCES, true) && ! $mappings->has($source['key'])
        );
    }

    /** Saved rules, grouped by document type. */
    private function mappings(): Collection
    {
        return AccTransactionMapping::with(['debitAccount', 'creditAccount', 'createdBy:id,name', 'updatedBy:id,name'])
            ->orderBy('source_type')->orderBy('component')->orderBy('match_key')
            ->get()
            ->groupBy('source_type');
    }

    /** The values a rule can be narrowed to, for every kind of match the documents use. */
    private function matchOptions(Collection $sources): Collection
    {
        return $sources
            ->flatMap(fn (array $source) => collect($source['components'])->pluck('match')->filter())
            ->unique()
            ->mapWithKeys(fn (string $type) => [$type => [
                'label'   => MatchOptions::LABELS[$type] ?? $type,
                'options' => MatchOptions::options($type),
            ]]);
    }

    /**
     * Run the callback for every company that keeps this kind of ledger, keyed by company slug.
     */
    private function perCompany(Collection $companies, string $partyType, Closure $callback): Collection
    {
        return $companies
            ->filter(fn (Company $company) => PartyLedgerService::isEnabled($company->slug, $partyType))
            ->mapWithKeys(fn (Company $company) => [$company->slug => $callback($company)]);
    }

    private function overviews(Collection $companies, string $partyType, ?string $enabledBy = null): Collection
    {
        return $this->perCompany($companies, $enabledBy ?? $partyType, fn (Company $company) => $this->partyLedgers->overview($company, $partyType));
    }

    /**
     * Suggested chart group for every role, keyed by party type and then role.
     *
     * @return array<string, Collection<string, ?AccAccount>>
     */
    private function groupSuggestions(?AccAccount $parkingGroup): array
    {
        $rolesByType = collect([
            AccPartyControlHead::TYPE_CUSTOMER    => AccPartyControlHead::ROLES,
            AccPartyControlHead::TYPE_FUND        => AccPartyControlHead::FUND_ROLES,
            AccPartyControlHead::TYPE_FUND_CONTRA => AccPartyControlHead::CONTRA_ROLES,
        ]);

        $codes = $rolesByType->flatMap(fn (array $roles) => array_column($roles, 'suggested_code'));
        $groups = AccAccount::where('is_group', true)->whereIn('code', $codes)->get()->keyBy('code');

        $suggestions = $rolesByType
            ->map(fn (array $roles) => collect($roles)->map(fn (array $meta) => $groups->get($meta['suggested_code'])))
            ->all();
        // The parking group has no suggested code; it is looked up by name.
        $suggestions[AccPartyControlHead::TYPE_BRANCH] = collect([AccPartyControlHead::ROLE_PARKING => $parkingGroup]);

        return $suggestions;
    }

    /**
     * Group id => party type => text, because one group can hold several kinds of head.
     */
    private function groupUsage(Collection $headsByGroup): Collection
    {
        return $headsByGroup->map(fn (Collection $heads) => $heads->mapWithKeys(
            fn (AccPartyControlHead $head) => [$head->party_type => self::USAGE_LABELS[$head->party_type] ?? $head->party_type]
        ));
    }

    /**
     * Same shape as groupUsage(), limited to the kinds of head a posting rule can use.
     */
    private function partyGroups(Collection $headsByGroup): Collection
    {
        return $headsByGroup->map(fn (Collection $heads) => $heads
            ->whereIn('party_type', AccPartyControlHead::RULE_HEAD_TYPES)
            ->mapWithKeys(fn (AccPartyControlHead $head) => [$head->party_type => $this->ruleHeadLabel($head)]));
    }

    private function ruleHeadLabel(AccPartyControlHead $head): string
    {
        // Cash and Bank share one rule option, so neither role name fits.
        if ($head->party_type === AccPartyControlHead::TYPE_FUND) {
            return 'Cash / Bank funds';
        }

        return AccPartyControlHead::rolesFor($head->party_type)[$head->role]['label'] ?? $head->role;
    }
}
