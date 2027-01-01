<?php

namespace Tests\Feature\NasFreights;

use App\Models\Accounting\AccVoucher;
use App\Models\Accounting\AccVoucherLine;
use App\Models\Company;
use App\Models\NasFreights\NasFreightsBooking;
use App\Models\NasFreights\NasFreightsBranch;
use App\Models\NasFreights\NasFreightsCustomerBill;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Audit\AuditTestCase;

/** Plan 151: the NAS Freights branch code DK becomes DHK and the serial follows the branch. */
class BranchNumberFixTest extends AuditTestCase
{
    private int $year;

    private NasFreightsBranch $head;

    private NasFreightsBranch $port;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createModelTables('', 'NasFreights', 'Accounting');

        // A renumbering that writes in the wrong order must fail here as it would on MySQL
        Schema::table('nas_freights_bookings', fn (Blueprint $table) => $table->unique('job_no'));
        Schema::table('nas_freights_customer_bills', fn (Blueprint $table) => $table->unique('bill_no'));

        $this->year = now()->year;
        $this->head = NasFreightsBranch::create(['name' => 'Head Office', 'code' => 'DK', 'is_active' => true]);
        $this->port = NasFreightsBranch::create(['name' => 'Chittagong', 'code' => 'CTG', 'is_active' => true]);
    }

    public function test_serial_follows_the_branch_when_its_code_changes(): void
    {
        $this->booking("TMS-DK-{$this->year}-0001543");
        $this->booking("TMS-CTG-{$this->year}-0009000", $this->port);
        $this->bill("NAS-L-DK-IM-{$this->year}-0000503");

        $this->head->update(['code' => 'DHK']);

        $this->assertSame("TMS-DHK-{$this->year}-0001544", NasFreightsBooking::generateJobNo($this->head->id));
        $this->assertSame("NAS-L-DHK-EX-{$this->year}-0000504", NasFreightsCustomerBill::generateBillNo($this->head->id, 'EXPORT'));
        $this->assertSame("TMS-CTG-{$this->year}-0009001", NasFreightsBooking::generateJobNo($this->port->id));
    }

    public function test_migration_gives_old_numbers_the_new_code_and_keeps_the_serial(): void
    {
        $booking = $this->booking('TMS-DK-2026-0001543');
        $imported = $this->booking('CRS-DK-2026-000099');
        $paper = $this->booking('158/DK/2025');
        $bill = $this->bill('NAS-L-DK-IM-2026-0000503');
        $typo = $this->bill('NAS-L-DK-IM-2026-0000215', 'NAS-L-DK-IM-2026-00002015');
        $company = Company::create(['name' => 'NAS Freights', 'slug' => 'nas-freights', 'type' => 'freight']);
        $voucher = AccVoucher::create([
            'company_id' => $company->id, 'source_doc_no' => $bill->bill_no, 'narration' => "Customer bill {$bill->bill_no} — Renata",
        ]);
        $line = AccVoucherLine::create(['voucher_id' => $voucher->id, 'narration' => "against bill {$bill->bill_no}"]);
        $updatedAt = $bill->fresh()->updated_at;
        $this->travel(1)->hours();

        $this->migration()->up();

        $this->assertSame('DHK', $this->head->fresh()->code);
        $this->assertSame('CTG', $this->port->fresh()->code);
        $this->assertSame('TMS-DHK-2026-0001543', $booking->fresh()->job_no);
        $this->assertSame('CRS-DK-2026-000099', $imported->fresh()->job_no);
        $this->assertSame('158/DK/2025', $paper->fresh()->job_no);
        $this->assertSame('NAS-L-DHK-IM-2026-0000503', $bill->fresh()->bill_no);
        $this->assertSame('NAS-L-DHK-IM-2026-0000503', $bill->fresh()->delivery_no);
        $this->assertEquals($updatedAt, $bill->fresh()->updated_at);
        $this->assertSame('NAS-L-DHK-IM-2026-0000215', $typo->fresh()->bill_no);
        $this->assertSame('NAS-L-DK-IM-2026-00002015', $typo->fresh()->delivery_no);
        $this->assertSame('NAS-L-DHK-IM-2026-0000503', $voucher->fresh()->source_doc_no);
        $this->assertSame('Customer bill NAS-L-DHK-IM-2026-0000503 — Renata', $voucher->fresh()->narration);
        $this->assertSame('against bill NAS-L-DHK-IM-2026-0000503', $line->fresh()->narration);

        $this->migration()->down();

        $this->assertSame('DK', $this->head->fresh()->code);
        $this->assertSame('TMS-DK-2026-0001543', $booking->fresh()->job_no);
        $this->assertSame('NAS-L-DK-IM-2026-0000503', $bill->fresh()->bill_no);
        $this->assertSame('NAS-L-DK-IM-2026-0000503', $voucher->fresh()->source_doc_no);
    }

    public function test_migration_moves_restarted_serials_after_the_last_one(): void
    {
        $this->head->update(['code' => 'DHK']);
        $first = $this->booking('TMS-DK-2026-0000317');
        $last = $this->booking('TMS-DK-2026-0001543');
        $restarted = $this->booking('TMS-DHK-2026-0000001');
        $clash = $this->booking('TMS-DHK-2026-0000317');
        $later = $this->booking('TMS-DHK-2026-0001600');
        $nextYear = $this->booking('TMS-DHK-2027-0000001');
        $this->bill('NAS-L-DK-IM-2026-0000503');
        $restartedBill = $this->bill('NAS-L-DHK-EX-2026-0000001');

        // A second run must change nothing
        $this->migration()->up();
        $this->migration()->up();

        $this->assertSame('TMS-DHK-2026-0000317', $first->fresh()->job_no);
        $this->assertSame('TMS-DHK-2026-0001543', $last->fresh()->job_no);
        $this->assertSame('TMS-DHK-2026-0001601', $restarted->fresh()->job_no);
        $this->assertSame('TMS-DHK-2026-0001602', $clash->fresh()->job_no);
        $this->assertSame('TMS-DHK-2026-0001600', $later->fresh()->job_no);
        $this->assertSame('TMS-DHK-2027-0000001', $nextYear->fresh()->job_no);
        $this->assertSame('NAS-L-DHK-EX-2026-0000504', $restartedBill->fresh()->bill_no);
        $this->assertSame('NAS-L-DHK-EX-2026-0000504', $restartedBill->fresh()->delivery_no);
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2026_12_31_001707_change_nas_freights_branch_code_dk_to_dhk.php');
    }

    private function booking(string $jobNo, ?NasFreightsBranch $branch = null): NasFreightsBooking
    {
        return NasFreightsBooking::create(['job_no' => $jobNo, 'branch_id' => ($branch ?? $this->head)->id]);
    }

    private function bill(string $billNo, ?string $deliveryNo = null): NasFreightsCustomerBill
    {
        return NasFreightsCustomerBill::create(['bill_no' => $billNo, 'delivery_no' => $deliveryNo ?? $billNo, 'branch_id' => $this->head->id]);
    }
}
