<?php

namespace Tests\Feature\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccPartyControlHead;
use App\Services\Accounting\JobCostLedgerService;
use App\Services\Accounting\PartyLedgerService;

/**
 * Saving the ledger heads again must keep the user who first created each head.
 */
class PartyHeadCreatorTest extends AccountingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->chevronAccountsTable();
    }

    private function groupId(string $code): int
    {
        return AccAccount::where('code', $code)->firstOrFail()->id;
    }

    private function saveFundHeads(string $bankGroup, int $userId): void
    {
        app(PartyLedgerService::class)->saveHeads($this->chevron(), 'fund', [
            'cash' => ['group_account_id' => $this->groupId('010201')],
            'bank' => ['group_account_id' => $this->groupId($bankGroup)],
        ], $userId);
    }

    public function test_saving_fund_heads_again_keeps_the_creator(): void
    {
        $creator = $this->superUser();
        $editor = $this->superUser();

        $this->saveFundHeads('010202', $creator->id);
        $this->saveFundHeads('010204', $editor->id);

        $this->assertSame([$creator->id, $creator->id], AccPartyControlHead::orderBy('id')->pluck('created_by')->map(fn ($id) => (int) $id)->all());
    }

    public function test_changing_a_job_cost_group_keeps_the_creator(): void
    {
        $creator = $this->superUser();
        $editor = $this->superUser();
        $head = new \ReflectionMethod(JobCostLedgerService::class, 'head');
        $service = app(JobCostLedgerService::class);

        $head->invoke($service, $this->chevron(), 'wip', $this->groupId('010201'), $creator->id);
        $head->invoke($service, $this->chevron(), 'wip', $this->groupId('010202'), $editor->id);

        $saved = AccPartyControlHead::where('role', 'wip')->sole();
        $this->assertSame($creator->id, (int) $saved->created_by);
        $this->assertSame($this->groupId('010202'), (int) $saved->group_account_id);
    }
}
