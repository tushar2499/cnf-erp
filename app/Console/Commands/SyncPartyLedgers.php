<?php

namespace App\Console\Commands;

use App\Models\Accounting\AccPartyControlHead;
use App\Models\Company;
use App\Services\Accounting\PartyLedgerService;
use Illuminate\Console\Command;

class SyncPartyLedgers extends Command
{
    protected $signature = 'accounting:sync-party-ledgers
        {company=chevron-lines : Company slug}
        {--party-type=customer : Party type}
        {--business= : Business of a company that is split into businesses, e.g. import}
        {--chunk=100 : Parties handled per batch}
        {--dry-run : Show what would be created without creating it}';

    protected $description = 'Create the missing per-party ledgers (e.g. one Accounts Receivable and one Advance ledger per customer)';

    public function handle(PartyLedgerService $ledgers): int
    {
        $company = Company::where('slug', $this->argument('company'))->first();
        $partyType = (string) $this->option('party-type');

        // Job cost ledgers have no party list to sync; they are set on the Transaction Mapping page.
        if (! $company || $partyType === AccPartyControlHead::TYPE_JOB_COST || ! PartyLedgerService::isEnabled($company->slug, $partyType)) {
            $this->error('Party ledgers are not enabled for this company and party type.');

            return self::FAILURE;
        }

        $businesses = AccPartyControlHead::isFundType($partyType) ? [] : PartyLedgerService::businessTypes($company->slug);
        $business = (string) $this->option('business');
        if (($businesses !== [] || $business !== '') && ! isset($businesses[$business])) {
            $this->error($businesses === []
                ? 'These ledgers are not split into businesses.'
                : 'Set --business to one of these: '.implode(', ', array_keys($businesses)).'.');

            return self::FAILURE;
        }
        $ledgers = $ledgers->forBusiness($business);

        if ($ledgers->heads($company, $partyType)->isEmpty()) {
            $this->error('Set the ledger heads on the Transaction Mapping page first.');

            return self::FAILURE;
        }

        $preview = $ledgers->preview($company, $partyType);
        $this->info("{$preview['total']} {$partyType}s, {$preview['to_create']} ledgers missing.");
        foreach ($preview['roles'] as $role => $counts) {
            $this->line("  {$role}: {$counts['linked']} linked, {$counts['missing']} missing");
        }

        if ($this->option('dry-run')) {
            $this->table(['Party', 'Name', 'Ledger codes'], array_map(
                fn ($row) => [$row['party_id'], $row['name'], implode(', ', $row['codes'])],
                $preview['sample'],
            ));

            return self::SUCCESS;
        }

        $afterId = 0;
        $created = 0;
        $attached = 0;
        $errors = [];
        do {
            $batch = $ledgers->sync($company, $partyType, $afterId, max(1, (int) $this->option('chunk')));
            $afterId = $batch['last_id'];
            $created += $batch['created'];
            $attached += $batch['attached'];
            $errors = array_merge($errors, $batch['errors']);
        } while (! $batch['done']);

        $this->info("Created {$created} ledgers.".($attached > 0 ? " {$attached} taken from the chart." : ''));
        foreach (array_slice($errors, 0, 20) as $error) {
            $this->warn($error);
        }

        return $errors === [] ? self::SUCCESS : self::FAILURE;
    }
}
