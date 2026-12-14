<?php

namespace Tests\Feature\Chevron;

use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronCustomer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Audit\AuditTestCase;

/**
 * The bill number 0001/ECL/CTG/2026 (context/plans/034): one serial series, the customer's code, the branch's
 * code and the year the bill is made.
 */
class BillNumberTest extends AuditTestCase
{
    private const CHITTAGONG = 6;

    private const DHAKA = 5;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createModelTables('', 'Accounting', 'Chevron');
        $this->addAuditColumns();

        // The real columns, with their unique indexes, in place of the plain ones made from the models.
        Schema::table('chevron_bills', fn (Blueprint $table) => $table->dropColumn('bill_serial'));
        Schema::table('chevron_customers', function (Blueprint $table) {
            $table->dropColumn('code');
            $table->decimal('advance_balance', 15, 2)->default(0);
        });
        (require database_path('migrations/2026_12_08_181019_add_code_to_chevron_customers_table.php'))->up();
        (require database_path('migrations/2026_12_08_181021_add_bill_serial_to_chevron_bills_table.php'))->up();

        DB::table('companies')->insert(['id' => 1, 'name' => 'Chevron Lines', 'slug' => 'chevron-lines', 'type' => 'cnf']);
        DB::table('chevron_branches')->insert([
            ['id' => self::CHITTAGONG, 'name' => 'Chittagong', 'code' => 'CTG'],
            ['id' => self::DHAKA, 'name' => 'Head Office', 'code' => 'DK'],
        ]);
        $this->travelTo('2026-12-08 10:00:00');
        $this->onBranch(self::CHITTAGONG);
    }

    public function test_the_first_bill_is_0001_with_the_customer_code_the_branch_code_and_the_year(): void
    {
        $this->saveBill($this->job('Example Co. Ltd'));

        $bill = ChevronBill::sole();
        $this->assertSame('0001/ECL/CTG/2026', $bill->bill_no);
        $this->assertSame(1, (int) $bill->bill_serial);
    }

    public function test_one_serial_series_runs_across_branches_customers_and_years(): void
    {
        $this->saveBill($this->job('Example Co. Ltd'));

        $this->onBranch(self::DHAKA);
        $this->saveBill($this->job('Beta Trade International', self::DHAKA));

        $this->travelTo('2027-01-02 10:00:00');
        $this->onBranch(self::CHITTAGONG);
        $this->saveBill($this->job('Delta Food Mills'));

        $this->assertSame(
            ['0001/ECL/CTG/2026', '0002/BTI/DK/2026', '0003/DFM/CTG/2027'],
            ChevronBill::orderBy('id')->pluck('bill_no')->all()
        );
    }

    public function test_the_serial_grows_past_four_digits(): void
    {
        ChevronBill::create(['bill_no' => '9999/ECL/CTG/2026', 'bill_serial' => 9999, 'branch_id' => self::CHITTAGONG]);

        $this->saveBill($this->job('Example Co. Ltd'));

        $this->assertSame('10000/ECL/CTG/2026', ChevronBill::orderByDesc('id')->value('bill_no'));
    }

    public function test_the_year_is_the_year_the_bill_is_made_not_of_the_bill_date(): void
    {
        $this->saveBill($this->job('Example Co. Ltd'), ['bill_date' => '2025-12-31']);

        $this->assertSame('0001/ECL/CTG/2026', ChevronBill::sole()->bill_no);
    }

    public function test_a_bill_without_a_linked_customer_uses_the_initials_of_the_party_name(): void
    {
        $this->saveBill($this->jobWithoutCustomer('Delta Food Mills'));
        $this->saveBill($this->jobWithoutCustomer(''));

        $this->assertSame(['0001/DFM/CTG/2026', '0002/CUS/CTG/2026'], ChevronBill::orderBy('id')->pluck('bill_no')->all());
    }

    public function test_an_edit_that_changes_the_customer_changes_only_the_code_part(): void
    {
        $this->saveBill($this->job('Example Co. Ltd'));
        $bill = ChevronBill::sole();

        $this->travelTo('2027-03-01 10:00:00');
        $this->put(route('chevron.cnf.bills.update', $bill), $this->payload($this->job('Beta Trade International')))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Bill 0001/BTI/CTG/2026 updated successfully.');

        $this->assertSame('0001/BTI/CTG/2026', $bill->fresh()->bill_no);
        $this->assertSame(1, (int) $bill->fresh()->bill_serial);
    }

    public function test_an_edit_of_a_bill_without_a_customer_follows_the_party_of_a_new_job(): void
    {
        $job = $this->jobWithoutCustomer('Delta Food Mills');
        $this->saveBill($job);
        $bill = ChevronBill::sole();

        // Renaming the party on the job is no change of job: the number stays.
        DB::table('chevron_jobs')->where('id', $job['id'])->update(['party_name' => 'Renamed Mills']);
        $this->put(route('chevron.cnf.bills.update', $bill), $this->payload($job))->assertSessionHasNoErrors();
        $this->assertSame('0001/DFM/CTG/2026', $bill->fresh()->bill_no);

        $this->put(route('chevron.cnf.bills.update', $bill), $this->payload($this->jobWithoutCustomer('Echo Textile')))->assertSessionHasNoErrors();

        $this->assertSame('0001/ET/CTG/2026', $bill->fresh()->bill_no);
    }

    public function test_a_later_change_of_the_customer_code_does_not_rename_the_bill(): void
    {
        $job = $this->job('Example Co. Ltd');
        $this->saveBill($job);
        ChevronCustomer::sole()->update(['code' => 'NEW']);

        $this->put(route('chevron.cnf.bills.update', ChevronBill::sole()), $this->payload($job, ['remarks' => 'Checked']))->assertSessionHasNoErrors();

        $this->assertSame('0001/ECL/CTG/2026', ChevronBill::sole()->bill_no);
    }

    public function test_a_number_in_the_old_form_is_left_alone_by_an_edit(): void
    {
        $bill = ChevronBill::create(['bill_no' => 'BIL000001', 'branch_id' => self::CHITTAGONG]);

        $this->put(route('chevron.cnf.bills.update', $bill), $this->payload($this->job('Example Co. Ltd')))->assertSessionHasNoErrors();

        $this->assertSame('BIL000001', $bill->fresh()->bill_no);
    }

    public function test_the_migration_renumbers_old_bills_and_their_vouchers_and_can_be_undone(): void
    {
        // The migration is older than the one that dropped this column (context/plans/043).
        Schema::table('chevron_bills', fn (Blueprint $table) => $table->string('party_name')->nullable());
        $customer = ChevronCustomer::create(['customer_id' => 'C1', 'name' => 'Example Co. Ltd']);
        $old = fn (array $row) => DB::table('chevron_bills')->insertGetId($row + ['updated_at' => '2026-01-01 00:00:00']);
        $first = $old(['bill_no' => 'BIL000001', 'branch_id' => self::CHITTAGONG, 'customer_id' => $customer->id, 'bill_date' => '2025-03-01']);
        $old(['bill_no' => 'BIL000004', 'branch_id' => self::DHAKA, 'party_name' => 'Delta Food Mills', 'bill_date' => '2026-02-01']);

        $voucher = fn (string $source) => DB::table('acc_vouchers')->insertGetId([
            'source_type' => $source, 'source_id' => $first, 'source_doc_no' => 'BIL000001', 'narration' => 'C&F bill BIL000001 — job JOB-1',
        ]);
        $billVoucher = $voucher(ChevronBill::ACCOUNTING_SOURCE);
        $otherCompany = $voucher('nas_trading.bill');
        DB::table('acc_voucher_lines')->insert(['voucher_id' => $billVoucher, 'narration' => 'Sales of BIL000001']);

        $numbers = fn () => DB::table('chevron_bills')->orderBy('id')->pluck('bill_no')->all();
        $migration = require database_path('migrations/2026_12_08_181022_renumber_chevron_bills.php');
        $migration->up();
        $migration->up();

        $this->assertSame(['0001/ECL/CTG/2025', '0002/DFM/DK/2026'], $numbers());
        $this->assertSame(['BIL000001', 'BIL000004'], DB::table('chevron_bills')->orderBy('id')->pluck('old_bill_no')->all());
        $this->assertSame(['2026-01-01 00:00:00'], DB::table('chevron_bills')->distinct()->pluck('updated_at')->all());
        $this->assertSame('0001/ECL/CTG/2025', DB::table('acc_vouchers')->where('id', $billVoucher)->value('source_doc_no'));
        $this->assertSame('C&F bill 0001/ECL/CTG/2025 — job JOB-1', DB::table('acc_vouchers')->where('id', $billVoucher)->value('narration'));
        $this->assertSame('Sales of 0001/ECL/CTG/2025', DB::table('acc_voucher_lines')->value('narration'));
        $this->assertSame('BIL000001', DB::table('acc_vouchers')->where('id', $otherCompany)->value('source_doc_no'));

        // The next bill made by the app carries on from the renumbered ones.
        $this->saveBill($this->job('Beta Trade International'));
        $this->assertSame('0003/BTI/CTG/2026', ChevronBill::orderByDesc('id')->value('bill_no'));

        $migration->down();

        $this->assertSame(['BIL000001', 'BIL000004', '0003/BTI/CTG/2026'], $numbers());
        $this->assertSame('BIL000001', DB::table('acc_vouchers')->where('id', $billVoucher)->value('source_doc_no'));
        $this->assertSame('Sales of BIL000001', DB::table('acc_voucher_lines')->value('narration'));
    }

    private function onBranch(int $branchId): void
    {
        $this->signIn('karim', 1, 'chevron-lines', 'cnf', 'active_branch_id', $branchId);
    }

    /**
     * A job of a customer of that name, in a branch.
     *
     * @return array{id: int}
     */
    private function job(string $customerName, int $branchId = self::CHITTAGONG): array
    {
        $customer = ChevronCustomer::firstWhere('name', $customerName)
            ?? ChevronCustomer::create(['customer_id' => 'C'.(ChevronCustomer::count() + 1), 'name' => $customerName]);
        $jobNo = 'JOB-'.(DB::table('chevron_jobs')->count() + 1);
        $id = DB::table('chevron_jobs')->insertGetId(['job_no' => $jobNo, 'party_name' => $customerName, 'customer_id' => $customer->id, 'branch_id' => $branchId]);

        return ['id' => $id];
    }

    /**
     * A job with a party name that is no customer's, in the Chittagong branch.
     *
     * @return array{id: int}
     */
    private function jobWithoutCustomer(string $partyName): array
    {
        $jobNo = 'JOB-'.(DB::table('chevron_jobs')->count() + 1);

        return ['id' => DB::table('chevron_jobs')->insertGetId(['job_no' => $jobNo, 'party_name' => $partyName, 'branch_id' => self::CHITTAGONG])];
    }

    /**
     * @param  array{id: int}  $job
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $job, array $overrides = []): array
    {
        return $overrides + [
            'bill_type'     => 'C&F', 'bill_date' => '2026-12-08',
            'job_id'        => $job['id'],
            'commission_on' => 'ASSESSABLE', 'advance_amount' => 0,
            'rows'          => [['expense_category_id' => null, 'expense_head_id' => null, 'amount' => 500, 'note' => 'Fee']],
        ];
    }

    /**
     * @param  array{id: int}  $job
     * @param  array<string, mixed>  $overrides
     */
    private function saveBill(array $job, array $overrides = []): void
    {
        $this->post(route('chevron.cnf.bills.store'), $this->payload($job, $overrides))->assertSessionHasNoErrors()->assertRedirect();
    }
}
