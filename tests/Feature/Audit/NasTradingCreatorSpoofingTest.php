<?php

namespace Tests\Feature\Audit;

use App\Models\NasTrading\NasTradingLc;
use App\Models\NasTrading\NasTradingShipment;

/**
 * A request must not be able to choose who created a record.
 */
class NasTradingCreatorSpoofingTest extends AuditTestCase
{
    private int $userId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createModelTables('NasTrading');

        $this->userId = $this->signIn('boss', 3, 'nas-trading', 'trading', 'nas_trading_branch_id')->id;
    }

    public function test_an_lc_request_cannot_choose_the_creator(): void
    {
        $this->postJson(route('nas-trading.lcs.store'), ['customer_id' => 1, 'pfi_no' => 'PFI-1', 'created_by' => 999])->assertOk();
        $lc = NasTradingLc::firstOrFail();
        $this->assertSame($this->userId, (int) $lc->created_by);

        $this->putJson(route('nas-trading.lcs.update', $lc), ['customer_id' => 1, 'pfi_no' => 'PFI-2', 'created_by' => 999])->assertOk();
        $this->assertSame('PFI-2', $lc->fresh()->pfi_no);
        $this->assertSame($this->userId, (int) $lc->fresh()->created_by);
    }

    public function test_a_shipment_request_cannot_choose_the_creator(): void
    {
        $this->postJson(route('nas-trading.lcs.store'), ['customer_id' => 1, 'pfi_no' => 'PFI-1'])->assertOk();
        $lcId = NasTradingLc::firstOrFail()->id;

        $this->postJson(route('nas-trading.shipments.store'), ['lc_id' => $lcId, 'vessel' => 'A', 'created_by' => 999])->assertOk();
        $shipment = NasTradingShipment::firstOrFail();
        $this->assertSame($this->userId, (int) $shipment->created_by);

        $this->putJson(route('nas-trading.shipments.update', $shipment), ['lc_id' => $lcId, 'vessel' => 'B', 'created_by' => 999])->assertOk();
        $this->assertSame('B', $shipment->fresh()->vessel);
        $this->assertSame($this->userId, (int) $shipment->fresh()->created_by);
    }
}
