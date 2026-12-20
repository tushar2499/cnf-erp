<?php

namespace Tests\Feature\Chevron;

use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronCustomer;
use App\Services\Chevron\BillNumber;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Audit\AuditTestCase;

/**
 * The bill number 0001/ECL/CTG/2026 (context/plans/048): one serial series for all branches that a new year does not
 * restart, the customer's prefix, the branch of the job and the year the bill is made.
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

        // The real columns, with their unique keys, in place of the plain ones made from the models.
        Schema::table('chevron_bills', fn (Blueprint $table) => $table->dropColumn(['bill_serial', 'serial_branch_id', 'bill_year', 'bill_suffix', 'statement_bill_no']));
        Schema::table('chevron_customers', function (Blueprint $table) {
            $table->dropColumn('code');
            $table->decimal('advance_balance', 15, 2)->default(0);
        });
        foreach ([
            '2026_12_08_181019_add_code_to_chevron_customers_table',
            '2026_12_08_181021_add_bill_serial_to_chevron_bills_table',
            '2026_12_19_155729_make_chevron_customer_prefix_unique',
            '2026_12_19_155730_add_series_columns_to_chevron_bills_table',
            '2026_12_19_155732_add_series_unique_key_to_chevron_bills_table',
        ] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }

        DB::table('companies')->insert(['id' => 1, 'name' => 'Chevron Lines', 'slug' => 'chevron-lines', 'type' => 'cnf']);
        // Head Office is the main branch: it alone may bill the jobs of another branch.
        DB::table('chevron_branches')->insert([
            ['id' => self::CHITTAGONG, 'name' => 'Chittagong', 'code' => 'CTG', 'is_main' => false],
            ['id' => self::DHAKA, 'name' => 'Head Office', 'code' => 'DK', 'is_main' => true],
        ]);
        $this->travelTo('2026-12-08 10:00:00');
        $this->onBranch(self::CHITTAGONG);
    }

    public function test_the_first_bill_is_0001_with_the_customer_prefix_the_branch_code_and_the_year(): void
    {
        $this->saveBill($this->job('Example Co. Ltd'));

        $bill = ChevronBill::sole();
        $this->assertSame('0001/ECL/CTG/2026', $bill->bill_no);
        $this->assertSame([1, self::CHITTAGONG, 2026, ''], [(int) $bill->bill_serial, (int) $bill->serial_branch_id, (int) $bill->bill_year, $bill->bill_suffix]);
    }

    public function test_all_branches_share_one_series_that_a_new_year_does_not_restart(): void
    {
        $this->saveBill($this->job('Example Co. Ltd'));
        $this->saveBill($this->job('Example Co. Ltd'));

        $this->onBranch(self::DHAKA);
        $this->saveBill($this->job('Beta Trade International', self::DHAKA));

        $this->travelTo('2027-01-02 10:00:00');
        $this->onBranch(self::CHITTAGONG);
        $this->saveBill($this->job('Delta Food Mills'));

        $this->assertSame(
            ['0001/ECL/CTG/2026', '0002/ECL/CTG/2026', '0003/BTI/DK/2026', '0004/DFM/CTG/2027'],
            ChevronBill::orderBy('id')->pluck('bill_no')->all()
        );
    }

    /**
     * The fault this was made for: a bill after an upload started again at 0001. The higher serial of 2025 is of the
     * series that the paper restarted in 2026.
     */
    public function test_a_new_bill_carries_on_from_the_uploaded_bills(): void
    {
        $this->uploadedBill(3121, self::CHITTAGONG, 2026);
        $this->uploadedBill(3418, self::CHITTAGONG, 2025);
        $this->uploadedBill(513, self::DHAKA, 2026);

        $this->saveBill($this->job('Example Co. Ltd'));
        $this->onBranch(self::DHAKA);
        $this->saveBill($this->job('Beta Trade International', self::DHAKA));

        $this->assertSame(
            ['3122/ECL/CTG/2026', '3123/BTI/DK/2026'],
            ChevronBill::orderByDesc('id')->limit(2)->pluck('bill_no')->reverse()->values()->all()
        );

        $this->travelTo('2027-01-02 10:00:00');
        $this->onBranch(self::CHITTAGONG);
        $this->saveBill($this->job('Example Co. Ltd'));

        $this->assertSame('3124/ECL/CTG/2027', ChevronBill::orderByDesc('id')->value('bill_no'));
    }

    /**
     * Old bills share serials, and the database lets them. A new one takes a serial that no bill of any branch or year has.
     */
    public function test_a_new_bill_passes_over_a_serial_that_any_bill_has(): void
    {
        $this->uploadedBill(1, self::CHITTAGONG, 2026);
        $this->uploadedBill(2, self::DHAKA, 2025);
        $this->uploadedBill(3, self::CHITTAGONG, 2025);

        $this->saveBill($this->job('Example Co. Ltd'));

        $this->assertSame('0004/ECL/CTG/2026', ChevronBill::orderByDesc('id')->value('bill_no'));
    }

    public function test_an_upload_may_not_repeat_an_erp_serial_in_any_branch(): void
    {
        $this->saveBill($this->job('Example Co. Ltd'));
        $this->uploadedBill(501, self::CHITTAGONG, 2026);

        $taken = ChevronBill::seriesTaken([1, 501]);

        // Made in the ERP: taken in every branch. From a statement: taken in its own branch only.
        $this->assertArrayHasKey(BillNumber::seriesKey(self::DHAKA, 2026, 1, ''), $taken);
        $this->assertArrayHasKey(BillNumber::seriesKey(self::CHITTAGONG, 2027, 501, ''), $taken);
        $this->assertArrayNotHasKey(BillNumber::seriesKey(self::DHAKA, 2026, 501, ''), $taken);
    }

    public function test_the_branch_of_the_number_is_the_branch_of_the_job(): void
    {
        // Head Office bills a Chittagong job.
        $this->onBranch(self::DHAKA);
        $this->saveBill($this->job('Example Co. Ltd'));

        $bill = ChevronBill::sole();
        $this->assertSame('0001/ECL/CTG/2026', $bill->bill_no);
        // The bill itself stays with the branch it was made in.
        $this->assertSame([self::DHAKA, self::CHITTAGONG], [(int) $bill->branch_id, (int) $bill->serial_branch_id]);
    }

    public function test_the_serial_grows_past_four_digits(): void
    {
        $this->uploadedBill(9999, self::CHITTAGONG, 2026);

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

    public function test_an_edit_that_changes_the_customer_changes_only_the_prefix_part(): void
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

    public function test_an_edit_that_moves_the_bill_to_a_job_of_another_branch_takes_a_new_serial(): void
    {
        $this->uploadedBill(513, self::DHAKA, 2026);
        $this->onBranch(self::DHAKA);
        $this->saveBill($this->job('Example Co. Ltd'));
        $bill = ChevronBill::orderByDesc('id')->first();

        $this->travelTo('2027-03-01 10:00:00');
        $this->put(route('chevron.cnf.bills.update', $bill), $this->payload($this->job('Example Co. Ltd', self::DHAKA)))->assertSessionHasNoErrors();

        // The year stays the one the bill was made in.
        $bill->refresh();
        $this->assertSame('0515/ECL/DK/2026', $bill->bill_no);
        $this->assertSame([515, self::DHAKA, 2026], [(int) $bill->bill_serial, (int) $bill->serial_branch_id, (int) $bill->bill_year]);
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

    public function test_a_later_change_of_the_customer_prefix_does_not_rename_the_bill(): void
    {
        $job = $this->job('Example Co. Ltd');
        $this->saveBill($job);
        ChevronCustomer::sole()->update(['prefix' => 'NEW']);

        $this->put(route('chevron.cnf.bills.update', ChevronBill::sole()), $this->payload($job, ['remarks' => 'Checked']))->assertSessionHasNoErrors();

        $this->assertSame('0001/ECL/CTG/2026', ChevronBill::sole()->bill_no);
    }

    public function test_a_number_in_the_old_form_is_left_alone_by_an_edit(): void
    {
        $bill = ChevronBill::create(['bill_no' => 'BIL000001', 'branch_id' => self::CHITTAGONG]);

        $this->put(route('chevron.cnf.bills.update', $bill), $this->payload($this->job('Example Co. Ltd')))->assertSessionHasNoErrors();

        $this->assertSame('BIL000001', $bill->fresh()->bill_no);
    }

    public function test_the_bill_list_finds_a_bill_by_its_number_and_by_its_statement_number(): void
    {
        $this->uploadedBill(501, self::CHITTAGONG, 2026);
        $this->saveBill($this->job('Example Co. Ltd'));

        $found = fn (string $keyword): array => array_column($this->getJson(route('chevron.cnf.bills.index').'?'.http_build_query([
            'draw'    => 1,
            'start'   => 0,
            'length'  => 10,
            'columns' => [['data' => 'bill_no', 'name' => 'bill_no', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => $keyword]]],
        ]), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data'), 'bill_no');

        $this->assertSame(['0501/X/CTG/2026'], $found('2026/000501'));
        $this->assertSame(['0501/X/CTG/2026'], $found('0501/X'));
        $this->assertSame(['0502/ECL/CTG/2026'], $found('0502'));
    }

    public function test_the_old_renumber_migration_takes_only_bil_numbers_and_can_be_undone(): void
    {
        // The migration is older than the one that dropped this column (context/plans/043).
        Schema::table('chevron_bills', fn (Blueprint $table) => $table->string('party_name')->nullable());
        $customer = ChevronCustomer::create(['customer_id' => 'C1', 'name' => 'Example Co. Ltd']);
        DB::table('chevron_customers')->where('id', $customer->id)->update(['code' => 'ECL']);
        $old = fn (array $row) => DB::table('chevron_bills')->insertGetId($row + ['updated_at' => '2026-01-01 00:00:00']);
        $first = $old(['bill_no' => 'BIL000001', 'branch_id' => self::CHITTAGONG, 'customer_id' => $customer->id, 'bill_date' => '2025-03-01']);
        $old(['bill_no' => 'BIL000004', 'branch_id' => self::DHAKA, 'party_name' => 'Delta Food Mills', 'bill_date' => '2026-02-01']);
        $old(['bill_no' => '2026/000501', 'branch_id' => self::CHITTAGONG, 'customer_id' => $customer->id, 'bill_date' => '2026-02-01']);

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

        $this->assertSame(['0001/ECL/CTG/2025', '0002/DFM/DK/2026', '2026/000501'], $numbers());
        $this->assertSame(['BIL000001', 'BIL000004', null], DB::table('chevron_bills')->orderBy('id')->pluck('old_bill_no')->all());
        $this->assertSame(['2026-01-01 00:00:00'], DB::table('chevron_bills')->distinct()->pluck('updated_at')->all());
        $this->assertSame('0001/ECL/CTG/2025', DB::table('acc_vouchers')->where('id', $billVoucher)->value('source_doc_no'));
        $this->assertSame('C&F bill 0001/ECL/CTG/2025 — job JOB-1', DB::table('acc_vouchers')->where('id', $billVoucher)->value('narration'));
        $this->assertSame('Sales of 0001/ECL/CTG/2025', DB::table('acc_voucher_lines')->value('narration'));
        $this->assertSame('BIL000001', DB::table('acc_vouchers')->where('id', $otherCompany)->value('source_doc_no'));

        $migration->down();

        $this->assertSame(['BIL000001', 'BIL000004', '2026/000501'], $numbers());
        $this->assertSame('BIL000001', DB::table('acc_vouchers')->where('id', $billVoucher)->value('source_doc_no'));
        $this->assertSame('Sales of BIL000001', DB::table('acc_voucher_lines')->value('narration'));
    }

    private function onBranch(int $branchId): void
    {
        $this->signIn('karim', 1, 'chevron-lines', 'cnf', 'active_branch_id', $branchId);
    }

    /** A bill of the statement, renumbered, shown on the branch the test is signed in on. */
    private function uploadedBill(int $serial, int $seriesBranch, int $year): void
    {
        ChevronBill::create([
            'bill_no'           => sprintf('%04d/X/%s/%d', $serial, $seriesBranch === self::DHAKA ? 'DK' : 'CTG', $year),
            'bill_serial'       => $serial, 'serial_branch_id' => $seriesBranch, 'bill_year' => $year, 'bill_suffix' => '',
            'statement_bill_no' => sprintf('%d/%06d', $year, $serial),
            'branch_id'         => self::CHITTAGONG,
        ]);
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
