<?php

namespace Tests\Feature\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccTransactionMapping;
use App\Models\Accounting\AccVoucher;
use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronBranch;
use App\Models\Chevron\ChevronJobExpense;
use App\Services\Accounting\PostingService;
use App\Services\Accounting\Sources\Chevron;
use App\Services\Accounting\Sources\SourceRegistry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class JobCostTransferSourceTest extends AccountingTestCase
{
    private const SOURCE = 'chevron.job_cost_transfer';

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('chevron_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('job_no');
            $table->string('party_name');
        });
        DB::table('chevron_jobs')->insert(['id' => 10, 'job_no' => 'JOB-10', 'party_name' => 'ABC Traders']);
        Schema::create('chevron_bills', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('bill_no');
            $table->date('bill_date');
            $table->unsignedBigInteger('job_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('status');
            $table->timestamps();
        });
        Schema::create('chevron_job_expenses', function (Blueprint $table) {
            $table->id();
            $table->string('expense_no')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('job_id')->nullable();
            $table->string('status');
            $table->timestamps();
        });
        Schema::create('chevron_job_expense_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('job_expense_id');
            $table->string('receiptable', 5)->nullable();
            $table->decimal('approved_amount', 15, 2)->default(0);
        });

        $this->acc['wip'] = $this->ledger('0102020090', 'Job In Work in Process', 'asset');
        $this->acc['coss'] = $this->ledger('0502030091', 'Cost of Service Receiptable (COSS)', 'expense');
        $this->acc['coss_non'] = $this->ledger('0502030092', 'Cost of Service Non_Receiptable (COSS)', 'expense');

        $this->app->instance(SourceRegistry::class, new SourceRegistry([Chevron\JobCostTransferSource::class]));
        $this->rules();
    }

    private function ledger(string $code, string $name, string $type): AccAccount
    {
        return AccAccount::create([
            'parent_id' => AccAccount::where('code', substr($code, 0, 6))->value('id'), 'code' => $code, 'name' => $name,
            'level'     => 4, 'type' => $type, 'nature' => 'dr', 'is_group' => false,
        ]);
    }

    private function rules(): void
    {
        $rule = fn (string $component, int $debit, int $credit) => AccTransactionMapping::create([
            'source_type'       => self::SOURCE, 'component' => $component, 'match_key' => '', 'debit_account_id' => $debit,
            'credit_account_id' => $credit,
        ]);

        $rule('receiptable', $this->acc['coss']->id, $this->acc['wip']->id);
        $rule('non_receiptable', $this->acc['coss_non']->id, $this->acc['wip']->id);
    }

    private function branch(string $name = 'Head Office'): ChevronBranch
    {
        return ChevronBranch::create(['name' => $name]);
    }

    private function bill(array $overrides = [], bool $posted = true): int
    {
        $id = DB::table('chevron_bills')->insertGetId($overrides + [
            'branch_id'  => 1, 'bill_no' => 'BILL-1', 'bill_date' => '2026-11-20', 'job_id' => 10,
            'status'     => 'Active', 'created_at' => '2026-11-20 10:00:00', 'updated_at' => '2026-11-20 10:00:00',
        ]);
        if ($posted) {
            $this->billVoucher($id, $overrides['updated_at'] ?? '2026-11-20 10:00:00');
        }

        return $id;
    }

    /** The voucher the bill list posts, which makes the job billed. */
    private function billVoucher(int $billId, string $at): void
    {
        DB::table('acc_vouchers')->insert([
            'company_id'   => $this->chevron()->id, 'voucher_no' => "BV-{$billId}", 'voucher_type' => 'journal',
            'voucher_date' => '2026-11-20', 'source_type' => ChevronBill::ACCOUNTING_SOURCE, 'source_id' => $billId,
            'status'       => 'posted', 'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    private function cancelBillVoucher(int $billId, string $at): void
    {
        DB::table('acc_vouchers')->where('voucher_no', "BV-{$billId}")->update(['status' => 'cancelled', 'updated_at' => $at]);
    }

    private function expense(int $branchId, float $receiptable, float $nonReceiptable = 0, array $overrides = [], bool $inWip = true): int
    {
        $id = DB::table('chevron_job_expenses')->insertGetId($overrides + [
            'branch_id'  => $branchId, 'job_id' => 10, 'status' => 'Approved',
            'created_at' => '2026-11-18 10:00:00', 'updated_at' => '2026-11-18 10:00:00',
        ]);
        foreach (['Yes' => $receiptable, 'No' => $nonReceiptable] as $flag => $amount) {
            DB::table('chevron_job_expense_items')->insert(['job_expense_id' => $id, 'receiptable' => $flag, 'approved_amount' => $amount]);
        }
        if ($inWip) {
            $this->wipVoucher($id, $overrides['updated_at'] ?? '2026-11-18 10:00:00');
        }

        return $id;
    }

    /** The voucher the expense list posts, which puts the expense into Work in Process. */
    private function wipVoucher(int $expenseId, string $at): void
    {
        DB::table('acc_vouchers')->insert([
            'company_id'   => $this->chevron()->id, 'voucher_no' => "WIP-{$expenseId}", 'voucher_type' => 'journal',
            'voucher_date' => '2026-11-18', 'source_type' => ChevronJobExpense::WIP_SOURCE, 'source_id' => $expenseId,
            'status'       => 'posted', 'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    private function transfers(): Builder
    {
        return AccVoucher::posted()->where('source_type', self::SOURCE);
    }

    /**
     * @return array<string, array<string, mixed>> keyed by ref
     */
    private function entries(string $from = '2026-11-01', string $to = '2026-11-30'): array
    {
        return collect(app(PostingService::class)->entries($this->chevron(), Carbon::parse($from), Carbon::parse($to)))
            ->keyBy('ref')->all();
    }

    private function postTransfer(string $ref): AccVoucher
    {
        return app(PostingService::class)->post($this->chevron(), Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30'),
            self::SOURCE, $ref, null, null, null);
    }

    /**
     * @return list<array{string, float, float}> code, debit, credit
     */
    private function lines(array $entry): array
    {
        return collect($entry['lines'])->map(fn ($line) => [$line['account_code'], (float) $line['debit'], (float) $line['credit']])->all();
    }

    public function test_a_posted_bill_moves_the_job_cost_from_work_in_process_into_cost_of_service(): void
    {
        $office = $this->branch();
        $this->expense($office->id, 3000, 2000);
        $this->bill();
        $ref = self::SOURCE.":10-{$office->id}";

        $entry = $this->entries()[$ref];

        $this->assertSame('ready', $entry['status']);
        $this->assertSame([
            [$this->acc['coss']->code, 3000.0, 0.0],
            [$this->acc['wip']->code, 0.0, 3000.0 + 2000.0],
            [$this->acc['coss_non']->code, 2000.0, 0.0],
        ], $this->lines($entry));

        $voucher = $this->postTransfer($ref);

        $this->assertSame($office->id, (int) $voucher->branch_id);
        $this->assertSame(10, (int) $voucher->source_id);
        $this->assertSame('posted', $this->entries()[$ref]['status']);
    }

    public function test_only_posted_bills_and_approved_expenses_count(): void
    {
        $office = $this->branch();
        $this->expense($office->id, 100);
        $this->expense($office->id, 999, overrides: ['status' => 'Submitted']);
        $this->bill(['status' => 'Approved', 'bill_no' => 'BILL-UNPOSTED'], posted: false);

        $this->assertSame([], $this->entries(), 'The bill status alone does not bill a job.');

        $this->bill();

        $this->assertSame([[$this->acc['coss']->code, 100.0, 0.0]], array_slice($this->lines($this->entries()[self::SOURCE.":10-{$office->id}"]), 0, 1));
    }

    public function test_a_job_without_approved_expense_produces_no_entry(): void
    {
        $this->bill();
        $this->expense($this->branch()->id, 50, overrides: ['status' => 'Draft']);

        $this->assertSame([], $this->entries());
    }

    public function test_the_cost_of_every_expense_branch_goes_into_one_transfer_in_the_bill_branch(): void
    {
        $office = $this->branch('Head Office');
        $port = $this->branch('Chittagong');
        $this->expense($office->id, 100);
        $this->expense($port->id, 700);
        $this->bill(['branch_id' => $office->id]);

        $entries = $this->entries();

        $this->assertSame([self::SOURCE.":10-{$office->id}"], array_keys($entries));
        $this->assertSame(
            [[$this->acc['coss']->code, 800.0, 0.0], [$this->acc['wip']->code, 0.0, 800.0]],
            $this->lines($entries[self::SOURCE.":10-{$office->id}"]),
        );
    }

    public function test_the_cost_is_dated_by_the_first_posted_bill_of_the_job_only(): void
    {
        $office = $this->branch();
        $this->expense($office->id, 100);
        $this->bill(['bill_no' => 'BILL-2', 'bill_date' => '2026-11-25']);
        $this->bill(['bill_no' => 'BILL-1', 'bill_date' => '2026-11-20']);
        $this->bill(['bill_no' => 'BILL-3', 'bill_date' => '2026-11-20']);

        $entries = $this->entries();

        $this->assertSame([self::SOURCE.":10-{$office->id}"], array_keys($entries));
        $this->assertSame('BILL-1', $entries[self::SOURCE.":10-{$office->id}"]['doc_no']);
        $this->assertSame([], $this->entries('2026-11-21', '2026-11-30'), 'A later bill of a billed job takes no cost.');
    }

    public function test_an_earlier_bill_posted_after_the_transfer_does_not_post_the_cost_twice(): void
    {
        $office = $this->branch();
        $this->expense($office->id, 100);
        $earlier = $this->bill(['bill_no' => 'BILL-1', 'bill_date' => '2026-11-19'], posted: false);
        $this->bill(['bill_no' => 'BILL-2', 'bill_date' => '2026-11-20']);
        $ref = self::SOURCE.":10-{$office->id}";
        $this->postTransfer($ref);

        $this->billVoucher($earlier, '2026-11-24 09:00:00');

        $this->assertSame('changed', $this->entries()[$ref]['status']);

        $this->postTransfer($ref);

        $this->assertCount(1, $this->entries());
        $this->assertSame(1, $this->transfers()->count());
        $this->assertSame('BILL-1', $this->transfers()->value('source_doc_no'));
    }

    public function test_cancelling_the_first_bill_voucher_marks_the_transfer_as_changed(): void
    {
        $office = $this->branch();
        $this->expense($office->id, 100);
        $first = $this->bill(['bill_no' => 'BILL-1', 'bill_date' => '2026-11-19']);
        $second = $this->bill(['bill_no' => 'BILL-2', 'bill_date' => '2026-11-20']);
        $ref = self::SOURCE.":10-{$office->id}";
        $this->postTransfer($ref);

        $this->cancelBillVoucher($first, '2026-11-24 09:00:00');

        $this->assertSame('changed', $this->entries()[$ref]['status']);
        $this->assertSame('BILL-2', $this->entries()[$ref]['doc_no']);

        $this->cancelBillVoucher($second, '2026-11-24 10:00:00');

        $this->assertSame([], $this->entries(), 'A job with no posted bill takes no cost.');
    }

    public function test_money_collected_on_a_bill_does_not_mark_the_transfer_as_changed(): void
    {
        $office = $this->branch();
        $this->expense($office->id, 100);
        $bill = $this->bill();
        $ref = self::SOURCE.":10-{$office->id}";
        $this->postTransfer($ref);

        DB::table('chevron_bills')->where('id', $bill)->update(['updated_at' => '2026-11-29 09:00:00']);

        $this->assertSame('posted', $this->entries()[$ref]['status']);
    }

    public function test_a_late_expense_marks_the_posted_transfer_as_changed(): void
    {
        $office = $this->branch();
        $this->expense($office->id, 100);
        $this->bill();
        $ref = self::SOURCE.":10-{$office->id}";
        $this->postTransfer($ref);

        $this->expense($office->id, 40, overrides: ['updated_at' => '2026-11-22 09:00:00']);

        $this->assertSame('changed', $this->entries()[$ref]['status']);

        $this->postTransfer($ref);

        $this->assertSame('posted', $this->entries()[$ref]['status']);
        $this->assertSame(1, $this->transfers()->count());
    }

    public function test_an_expense_that_stops_being_approved_marks_the_transfer_as_changed(): void
    {
        $office = $this->branch();
        $this->expense($office->id, 100);
        $second = $this->expense($office->id, 40);
        $this->bill();
        $ref = self::SOURCE.":10-{$office->id}";
        $this->postTransfer($ref);

        DB::table('chevron_job_expenses')->where('id', $second)->update(['status' => 'Draft', 'updated_at' => '2026-11-23 09:00:00']);

        $this->assertSame('changed', $this->entries()[$ref]['status']);
    }

    public function test_an_expense_that_is_not_in_work_in_process_is_not_counted_until_it_is_posted(): void
    {
        $office = $this->branch();
        $this->expense($office->id, 100);
        $waiting = $this->expense($office->id, 40, inWip: false);
        $this->bill();
        $ref = self::SOURCE.":10-{$office->id}";

        $this->assertSame(100.0, $this->entries()[$ref]['amount']);
        $this->postTransfer($ref);

        $this->wipVoucher($waiting, '2026-11-23 09:00:00');

        $this->assertSame('changed', $this->entries()[$ref]['status']);
        $this->assertSame(140.0, $this->entries()[$ref]['amount']);
    }

    public function test_cancelling_an_expense_voucher_takes_its_cost_out_and_marks_the_transfer_as_changed(): void
    {
        $office = $this->branch();
        $this->expense($office->id, 100);
        $second = $this->expense($office->id, 40);
        $this->bill();
        $ref = self::SOURCE.":10-{$office->id}";
        $this->postTransfer($ref);

        DB::table('acc_vouchers')->where('voucher_no', "WIP-{$second}")->update(['status' => 'cancelled', 'updated_at' => '2026-11-23 09:00:00']);

        $this->assertSame('changed', $this->entries()[$ref]['status']);
        $this->assertSame(100.0, $this->entries()[$ref]['amount']);
    }

    public function test_a_billed_job_with_nothing_in_work_in_process_produces_no_entry(): void
    {
        $this->expense($this->branch()->id, 50, inWip: false);
        $this->bill();

        $this->assertSame([], $this->entries());
    }

    public function test_cost_a_bill_voucher_already_moved_is_not_offered_again(): void
    {
        $office = $this->branch();
        $this->expense($office->id, 100);
        $this->movedByBillVoucher($this->bill(), $office->id, 100);
        $ref = self::SOURCE.":10-{$office->id}";

        $this->assertSame([], $this->entries(), 'The bill voucher carried all of the cost.');

        $this->expense($office->id, 40, overrides: ['updated_at' => '2026-11-22 09:00:00']);

        $this->assertSame(40.0, $this->entries()[$ref]['amount']);

        $this->postTransfer($ref);

        $this->assertSame('posted', $this->entries()[$ref]['status']);
        $this->assertSame(40.0, $this->entries()[$ref]['amount']);
        $this->assertEquals(40, $this->transfers()->value('total_amount'));
    }

    public function test_a_bill_voucher_moves_the_cost_of_every_branch(): void
    {
        $office = $this->branch('Head Office');
        $port = $this->branch('Chittagong');
        $this->expense($office->id, 100);
        $this->expense($port->id, 700);
        $this->movedByBillVoucher($this->bill(['branch_id' => $office->id]), $office->id, 800);

        $this->assertSame([], $this->entries(), 'The bill voucher carried the cost of both branches.');

        $this->expense($port->id, 40, overrides: ['updated_at' => '2026-11-22 09:00:00']);

        $entries = $this->entries();

        $this->assertSame([self::SOURCE.":10-{$office->id}"], array_keys($entries));
        $this->assertSame(40.0, $entries[self::SOURCE.":10-{$office->id}"]['amount']);
    }

    public function test_cost_moved_beyond_work_in_process_is_not_offered_as_a_negative_amount(): void
    {
        $office = $this->branch();
        $this->expense($office->id, 100, 25);
        $this->movedByBillVoucher($this->bill(), $office->id, 130);

        $entry = $this->entries()[self::SOURCE.":10-{$office->id}"];

        $this->assertSame(25.0, $entry['amount']);
        $this->assertSame([[$this->acc['coss_non']->code, 25.0, 0.0], [$this->acc['wip']->code, 0.0, 25.0]], $this->lines($entry));
    }

    /** The receiptable cost lines the bill list's voucher carries. */
    private function movedByBillVoucher(int $billId, int $branchId, float $amount): void
    {
        DB::table('acc_vouchers')->where('voucher_no', "BV-{$billId}")->update(['branch_id' => $branchId]);
        $voucherId = DB::table('acc_vouchers')->where('voucher_no', "BV-{$billId}")->value('id');
        DB::table('acc_voucher_lines')->insert([
            ['voucher_id' => $voucherId, 'account_id' => $this->acc['coss']->id, 'debit' => $amount, 'credit' => 0],
            ['voucher_id' => $voucherId, 'account_id' => $this->acc['wip']->id, 'debit' => 0, 'credit' => $amount],
        ]);
    }

    public function test_the_source_is_registered_for_chevron(): void
    {
        $this->assertArrayHasKey(self::SOURCE, (new SourceRegistry)->forCompany('chevron-lines'));
    }
}
