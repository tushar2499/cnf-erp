{{-- The ledger head cards of one setup: a company, or one business of it. --}}
<div class="map-group">
    <h5><i class="fa fa-sitemap me-1" aria-hidden="true"></i> {{ $hasRules ? 'Step 1: Ledger heads' : 'Ledger heads' }}</h5>
    <p>Where each kind of ledger lives in the chart of accounts.{{ $hasRules ? ' Set these first.' : '' }}</p>
</div>
@include('admin.accounting.mappings.partials.party-heads', ['parts' => [
    'customer' => ['overview' => $setup['customers'], 'suggestions' => $groupSuggestions['customer']],
]])
@include('admin.accounting.mappings.partials.party-heads', ['parts' => [
    'branch' => ['overview' => $setup['branches'], 'suggestions' => $groupSuggestions['branch']],
], 'branchRows' => $setup['branch_rows']])
@include('admin.accounting.mappings.partials.job-cost-heads', ['rows' => $setup['company_ledgers']])
