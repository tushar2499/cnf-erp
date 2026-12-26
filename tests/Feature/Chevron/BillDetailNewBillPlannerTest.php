<?php

namespace Tests\Feature\Chevron;

use App\Services\Chevron\BillDetails\BillDetailBillCandidate;
use App\Services\Chevron\BillDetails\BillDetailBlock;
use App\Services\Chevron\BillDetails\BillDetailHeader;
use App\Services\Chevron\BillDetails\BillDetailHeaderReader;
use App\Services\Chevron\BillDetails\BillDetailJobFinder;
use App\Services\Chevron\BillDetails\BillDetailLine;
use App\Services\Chevron\BillDetails\BillDetailMatch;
use App\Services\Chevron\BillDetails\BillDetailMatcher;
use App\Services\Chevron\BillDetails\BillDetailNewBill;
use App\Services\Chevron\BillDetails\BillDetailNewBillPlanner;
use App\Services\Chevron\BillDetails\BillDetailSecondLook;
use App\Services\Chevron\BillDetails\BillDetailStatus;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Which blocks of the bill files are new bills, under which number and for which job (plan 046, phase 5).
 */
class BillDetailNewBillPlannerTest extends TestCase
{
    private const BAT = 'BRITISH AMERICAN TOBACCO BD. CO. LTD.';

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('chevron_customers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });
        Schema::create('chevron_bills', function (Blueprint $table) {
            $table->id();
            $table->string('bill_no');
            $table->string('statement_bill_no')->nullable();
            $table->string('bill_type')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('job_id')->nullable();
            $table->date('bill_date')->nullable();
            $table->decimal('net_payable', 15, 2)->default(0);
            $table->decimal('advance_amount', 15, 2)->default(0);
        });
        Schema::create('chevron_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('job_no');
            $table->unsignedBigInteger('customer_id')->nullable();
            foreach (['party_name', 'be_no', 'bl_no', 'hbi_hawb_no', 'mbl_mawb_no'] as $column) {
                $table->string($column)->nullable();
            }
        });

        DB::table('chevron_customers')->insert([['id' => 1, 'name' => self::BAT], ['id' => 2, 'name' => 'RENATA PLC.']]);
        Schema::create('chevron_bill_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('bill_id');
        });
        foreach ([
            [1, 'CF_IMCTG-2026-000765'], [2, 'CF_IMCTG-2026-000765_PJ'], [3, 'CF_IMDHK-2026-100159'], [4, 'CF_EXDHK-2026-110159'],
            [5, 'CF_EXCTG-2026-800172'], [6, 'TR_IMCTG-2026-200002'], [7, 'CF_IMDHK-2026-100033'],
        ] as [$id, $number]) {
            DB::table('chevron_jobs')->insert(['id' => $id, 'job_no' => $number, 'customer_id' => 1]);
        }
        DB::table('chevron_jobs')->insert(['id' => 8, 'job_no' => 'CF_IMCTG-2026-000800', 'customer_id' => 2, 'be_no' => 'C-123456', 'mbl_mawb_no' => 'MSKU 998877']);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: ?int, 3: string}>
     */
    public static function jobTexts(): array
    {
        return [
            'the number of a file, main job before its partial job' => ['765/2026', '2026/000700', 1, ''],
            'a year of two digits'                                  => ['765/26', '2026/000700', 1, ''],
            'the full number'                                       => ['CF_IMCTG-2026-000765_PJ', '2026/000700', 2, ''],
            'a Chittagong export'                                   => ['172/2026(EXPORT)', '2026/000700', 5, ''],
            'a Chittagong export as the statement counts'           => ['8172/2026', '2026/000700', 5, ''],
            'a Dhaka import only'                                   => ['2026/33', '2026/100020', 7, ''],
            'a Dhaka number that is an import and an export'        => ['159/2026', '2026/100020', null, 'job_ambiguous'],
            'a Dhaka export'                                        => ['159/2026(EXPORT)', '2026/100020', 4, ''],
            'a transport job'                                       => ['02/2026', '2026/200002', 6, ''],
            'the Dhaka number with the short station name'          => ['CF_IMDK-2026-33', '2026/100020', 7, ''],
            'a job that does not exist'                             => ['999/2026', '2026/000700', null, 'job_not_found'],
            'a job of another customer'                             => ['800/2026', '2026/000700', null, 'job_other_customer'],
            'a text that is no number'                              => ['ABC', '2026/000700', null, 'job_not_found'],
        ];
    }

    #[DataProvider('jobTexts')]
    public function test_the_job_text_of_a_file_finds_the_erp_job(string $text, string $billNo, ?int $jobId, string $reason): void
    {
        $found = (new BillDetailJobFinder)->find($text, $billNo, self::BAT);

        $this->assertSame([$jobId, $reason], [$found['job']['id'] ?? null, $found['reason']]);
    }

    public function test_a_form_without_a_job_number_finds_the_job_by_its_papers(): void
    {
        $finder = new BillDetailJobFinder;

        $this->assertSame(8, $finder->find('', '2026/000700', 'Renata PLC', '123456')['job']['id']);
        $this->assertSame(8, $finder->find('', '2026/000700', 'Renata PLC', '', 'MSKU998877')['job']['id']);
        $this->assertNull($finder->find('', '2026/000700', self::BAT, '123456')['job'], 'The papers of another customer are no proof.');
        $this->assertNull($finder->find('', '2026/000700', 'Renata PLC')['job']);
    }

    public function test_a_free_number_is_a_new_bill_with_its_job(): void
    {
        [$bill] = $this->plan($this->lacking($this->block(serial: 700, type: 'C&F', job: '765/2026')));

        $this->assertSame([BillDetailStatus::NewBill, '2026/000700', 'C&F', 'CTG', 'CF_IMCTG-2026-000765', ''], [$bill->status, $bill->billNo, $bill->billType, $bill->branch, $bill->jobNo, $bill->note]);
    }

    public function test_a_dhaka_number_belongs_to_the_dhaka_branch_and_an_old_number_has_three_digits(): void
    {
        [$dhaka, $old] = $this->plan(
            $this->lacking($this->block(serial: 100020, type: null)),
            $this->lacking($this->block(serial: 14, type: 'C&F', year: '2025', file: 'bat/14.xls')),
        );

        $this->assertSame(['DK', 'C&F'], [$dhaka->branch, $dhaka->billType]);
        $this->assertSame('2025/014', $old->billNo);
    }

    public function test_a_transport_bill_takes_the_pb_number_of_its_cnf_bill(): void
    {
        $this->saved('2026/700', 'C&F', 1);

        $bills = $this->plan(
            $this->lacking($this->block(serial: 700, type: 'Transport')),
            // Both bills of 701 are new.
            $this->lacking($this->block(serial: 701, type: 'C&F', file: 'bat/701.xls')),
            $this->lacking($this->block(serial: 701, type: 'Transport', file: 'bat/701.xls')),
            $this->lacking($this->block(serial: 702, type: 'Transport', file: 'bat/702.xls')),
        );

        $this->assertSame(['2026/700_PB', '2026/000701', '2026/000701_PB', '2026/000702'], array_map(fn (BillDetailNewBill $bill) => $bill->billNo, $bills));
        $this->assertSame([BillDetailStatus::NewBill], array_values(array_unique(array_map(fn (BillDetailNewBill $bill) => $bill->status, $bills), SORT_REGULAR)));
    }

    public function test_a_number_the_database_has_is_never_used_again(): void
    {
        $this->saved('2026/000700', 'C&F', 2);
        $this->saved('2026/000701', 'C&F', 1);
        $this->saved('2026/000701_PB', 'C&F', 1);
        $this->saved('2026/000702_PB', 'Transport', 1);

        $bills = $this->plan(
            $this->lacking($this->block(serial: 700, type: 'C&F')),
            $this->lacking($this->block(serial: 700, type: 'Transport')),
            $this->lacking($this->block(serial: 701, type: 'Transport', file: 'bat/701.xls')),
            $this->lacking($this->block(serial: 702, type: 'C&F', file: 'bat/702.xls')),
        );

        $this->assertSame(
            [BillDetailStatus::NewBill, BillDetailStatus::NewBill, BillDetailStatus::NumberTaken, BillDetailStatus::NewBill],
            array_map(fn (BillDetailNewBill $bill) => $bill->status, $bills),
        );
        // Another customer has the number 700: both bills of the file get an end of their own.
        $this->assertSame(['2026/000700_PB', '2026/000700_PB1'], [$bills[0]->billNo, $bills[1]->billNo]);
        $this->assertStringContainsString('RENATA PLC.', $bills[0]->note);
    }

    public function test_a_transport_amount_the_statement_put_in_the_cnf_bill_is_not_billed_twice(): void
    {
        $this->saved('2026/000700', 'C&F', 1);
        $cnf = $this->block(serial: 700, type: 'C&F');
        $above = new BillDetailMatch($cnf, BillDetailStatus::NetAboveFile, new BillDetailBillCandidate(1, '2026/000700', 'C&F', 1500.0, false, self::BAT));

        [$bill] = $this->plan($above, $this->lacking($this->block(serial: 700, type: 'Transport')));

        $this->assertSame(BillDetailStatus::InOtherBill, $bill->status);
        $this->assertStringContainsString('1500.00', $bill->note);
    }

    public function test_lines_file_names_and_copies_are_checked_before_a_bill_is_new(): void
    {
        $bills = $this->plan(
            $this->lacking($this->block(serial: 700, type: 'C&F', total: 1200.0)),
            $this->lacking($this->block(serial: 701, type: 'C&F', file: 'bat/999.xls')),
            $this->lacking($this->block(serial: 702, type: 'C&F', file: 'a/702.xls')),
            $this->lacking($this->block(serial: 702, type: 'C&F', file: 'b/702.xls')),
            $this->lacking($this->block(serial: 703, type: 'C&F', file: 'a/703.xls')),
            $this->lacking($this->block(serial: 703, type: 'C&F', file: 'b/703.xls', amount: 5.0)),
        );

        $this->assertSame([
            BillDetailStatus::NewBill, BillDetailStatus::FileNameDiffers,
            BillDetailStatus::NewBill, BillDetailStatus::SameAsOtherFile,
            BillDetailStatus::NewBill, BillDetailStatus::OtherFileUsed,
        ], array_map(fn (BillDetailNewBill $bill) => $bill->status, $bills));
    }

    public function test_a_file_named_after_its_cnf_bill_may_hold_a_transport_bill_with_the_next_number(): void
    {
        [$cnf, $transport] = $this->plan(
            $this->lacking($this->block(serial: 700, type: 'C&F')),
            $this->lacking($this->block(serial: 701, type: 'Transport')),
        );

        $this->assertSame([BillDetailStatus::NewBill, BillDetailStatus::NewBill, '2026/000701'], [$cnf->status, $transport->status, $transport->billNo]);
    }

    public function test_a_job_the_erp_lacks_gets_its_number_only_when_the_text_is_clear(): void
    {
        $finder = new BillDetailJobFinder;

        $this->assertSame('CF_IMCTG-2026-000999', $finder->missingJob('999/2026', '2026/000700', self::BAT));
        $this->assertSame('CF_IMDHK-2026-100400', $finder->missingJob('400/2026', '2026/100020', self::BAT));
        $this->assertSame('CF_EXDHK-2026-110400', $finder->missingJob('400/2026(EXP)', '2026/100020', self::BAT));
        $this->assertNull($finder->missingJob('700/2026', '2026/000700', self::BAT), 'The Chittagong list is complete up to 800.');
        $this->assertNull($finder->missingJob('765/2026', '2026/000700', self::BAT), 'The ERP has this job.');
        $this->assertNull($finder->missingJob('ABC', '2026/000700', self::BAT));
        $this->assertNull($finder->missingJob('', '2026/000700', self::BAT));
    }

    public function test_a_customer_with_dhaka_exports_only_needs_no_exp_in_the_job_text(): void
    {
        DB::table('chevron_jobs')->insert(['id' => 20, 'job_no' => 'CF_EXDHK-2026-110033', 'customer_id' => 2]);
        $finder = new BillDetailJobFinder;

        $this->assertSame(20, $finder->find('33/2026', '2026/100020', 'RENATA PLC.')['job']['id']);
        $this->assertSame('CF_EXDHK-2026-110034', $finder->missingJob('34/2026', '2026/100020', 'RENATA PLC.'));
        $this->assertSame('CF_IMDHK-2026-100034', $finder->missingJob('34/2026(IMPORT)', '2026/100020', 'RENATA PLC.'));
    }

    public function test_a_job_of_another_customer_record_is_taken_when_the_papers_or_saved_bills_prove_it(): void
    {
        $this->assertSame(8, (new BillDetailJobFinder)->find('800/2026', '2026/000700', self::BAT, 'C-123456')['job']['id']);
        $this->assertSame('job_other_customer', (new BillDetailJobFinder)->find('800/2026', '2026/000700', self::BAT, 'C-999999')['reason']);

        $this->saved('2026/000650', 'C&F', 1, ['job_id' => 8]);

        $this->assertSame(8, (new BillDetailJobFinder)->find('800/2026', '2026/000700', self::BAT)['job']['id']);
        $this->assertSame('job_other_customer', (new BillDetailJobFinder)->find('800/2026', '2026/000700', self::BAT, 'C-999999')['reason'], 'Another B/E number is another job.');
    }

    public function test_a_wrong_or_missing_date_is_replaced_and_the_note_says_so(): void
    {
        $this->saved('2026/000699', 'C&F', 1, ['bill_date' => '2026-05-20']);
        $tomorrow = now()->addDay()->toDateString();

        $bills = $this->plan(
            $this->lacking($this->block(serial: 700, type: 'C&F', date: '')),
            $this->lacking($this->block(serial: 701, type: 'C&F', file: 'bat/701.xls', date: $tomorrow)),
            $this->lacking($this->block(serial: 702, type: 'C&F', file: 'bat/702.xls', date: '2025-04-18')),
            $this->lacking($this->block(serial: 720, type: 'C&F', file: 'bat/720.xls', date: '2026-04-19')),
        );

        $this->assertSame(['2026-05-20', '2026-05-20', '2026-04-18', '2026-04-19'], array_map(fn (BillDetailNewBill $bill) => $bill->billDate, $bills));
        $this->assertStringContainsString('The file shows no bill date', $bills[0]->note);
        $this->assertStringContainsString($tomorrow, $bills[1]->note);
        $this->assertStringContainsString('2025-04-18', $bills[2]->note);
        $this->assertSame('', $bills[3]->note);
    }

    public function test_the_file_named_with_the_number_wins_and_a_customs_file_is_a_bill_of_its_own(): void
    {
        $bat = 'British American Tobacco/2026/CTG/05 MAY/';
        $bills = $this->plan(
            $this->lacking($this->block(serial: 700, type: 'C&F', file: 'x/700-USER.xls', amount: 5.0)),
            $this->lacking($this->block(serial: 700, type: 'C&F', file: 'x/700.xls')),
            $this->lacking($this->block(serial: 701, type: 'C&F', file: $bat.'701.xls')),
            $this->lacking($this->block(serial: 701, type: 'C&F', file: $bat.'701 - C.xls', amount: 5.0)),
        );

        $this->assertSame(
            [[BillDetailStatus::OtherFileUsed, '2026/000700'], [BillDetailStatus::NewBill, '2026/000700'], [BillDetailStatus::NewBill, '2026/000701'], [BillDetailStatus::NewBill, '2026/000701_PB1']],
            array_map(fn (BillDetailNewBill $bill) => [$bill->status, $bill->billNo], $bills),
        );
    }

    public function test_the_lines_of_a_transport_block_go_into_the_bill_that_has_its_amount(): void
    {
        $this->saved('2026/000700', 'C&F', 1, ['net_payable' => 1450]);
        $bill = new BillDetailBillCandidate(1, '2026/000700', 'C&F', 1450.0, false, self::BAT);

        [$cnf, $transport] = $this->secondLook(
            new BillDetailMatch($this->block(serial: 700, type: 'C&F'), BillDetailStatus::NetAboveFile, $bill),
            $this->lacking($this->block(serial: 700, type: 'Transport', amount: 500.0)),
        );

        $this->assertSame([BillDetailStatus::Ready, BillDetailStatus::InOtherBill], [$cnf->status, $transport->status]);
        $this->assertEquals([1500.0, 1500.0, 50.0], [$cnf->block->linesTotal(), $cnf->block->fileTotal, $cnf->deduction]);
        $this->assertFalse($transport->status->isProblem());

        // The amount is above both blocks together: the bill still takes their lines and the amount stays.
        $above = new BillDetailBillCandidate(1, '2026/000700', 'C&F', 9000.0, false, self::BAT);
        $matches = $this->secondLook(
            new BillDetailMatch($this->block(serial: 700, type: 'C&F'), BillDetailStatus::NetAboveFile, $above),
            $this->lacking($this->block(serial: 700, type: 'Transport', amount: 500.0)),
        );
        $this->assertSame([BillDetailStatus::NetAboveFile, BillDetailStatus::InOtherBill], [$matches[0]->status, $matches[1]->status]);
        $this->assertEquals(1500.0, $matches[0]->block->linesTotal());
    }

    public function test_a_bill_saved_under_another_customer_type_or_number_is_found_by_its_job(): void
    {
        $this->saved('2026/000700', 'Transport', 2, ['net_payable' => 1000, 'job_id' => 1]);
        $this->saved('2026/000750', 'C&F', 1, ['net_payable' => 333.33, 'job_id' => 7]);
        $this->saved('2026/000760', 'C&F', 1, ['net_payable' => 333.33, 'job_id' => 1]);

        $matches = $this->secondLook(
            $this->lacking($this->block(serial: 700, type: 'C&F')),
            $this->lacking($this->block(serial: 710, type: 'C&F', file: 'bat/710.xls', amount: 333.33)),
            $this->lacking($this->block(serial: 711, type: 'C&F', file: 'bat/711.xls', amount: 444.0)),
        );

        $this->assertSame(
            [[BillDetailStatus::Ready, '2026/000700'], [BillDetailStatus::Ready, '2026/000760'], [BillDetailStatus::NoDbBill, null]],
            array_map(fn (BillDetailMatch $match) => [$match->status, $match->bill?->billNo], $matches),
        );
        $this->assertStringContainsString('2026/000760', $matches[1]->note);
    }

    public function test_dates_are_read_day_first(): void
    {
        $this->assertSame(
            ['2026-04-12', '2026-04-12', '2026-04-26', '2026-04-12', '2026-04-12', '', '', '', ''],
            array_map(fn (mixed $value) => BillDetailHeaderReader::date($value), ['12-04-2026', '12.4.2026', '26 Apr 2026', '2026-04-12', 46124, '31-02-2026', 1200, 'soon', null]),
        );
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function saved(string $billNo, string $type, int $customerId, array $extra = []): void
    {
        DB::table('chevron_bills')->insert($extra + ['bill_no' => $billNo, 'bill_type' => $type, 'customer_id' => $customerId]);
    }

    /**
     * @return list<BillDetailNewBill>
     */
    private function plan(BillDetailMatch ...$matches): array
    {
        return (new BillDetailNewBillPlanner(new BillDetailJobFinder))->plan(array_values($matches));
    }

    /**
     * @return list<BillDetailMatch>
     */
    private function secondLook(BillDetailMatch ...$matches): array
    {
        return (new BillDetailSecondLook(new BillDetailMatcher, new BillDetailJobFinder))->improve(array_values($matches));
    }

    private function lacking(BillDetailBlock $block): BillDetailMatch
    {
        return (new BillDetailMatch($block, BillDetailStatus::NoDbBill))->withCustomerGuess(self::BAT);
    }

    private function block(int $serial, ?string $type, string $job = '765/2026', string $year = '2026', string $file = 'bat/700.xls', float $amount = 1000.0, ?float $total = null, string $date = '2026-04-12'): BillDetailBlock
    {
        return new BillDetailBlock(
            file: $file, sheet: 'BILL', row: 8, year: $year, serial: $serial, suffix: '', type: $type, hasTable: true,
            lines: [new BillDetailLine('Port charge', $amount)], fileTotal: $total ?? $amount, advance: null,
            header: new BillDetailHeader(jobNo: $job, billDate: $date),
        );
    }
}
