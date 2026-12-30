<?php

namespace Tests\Feature\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccFund;
use App\Models\Accounting\AccPartyControlHead;
use App\Models\Accounting\AccPartyLedger;
use App\Models\Accounting\AccTransactionMapping;
use App\Models\Accounting\AccVoucher;
use App\Models\Accounting\AccVoucherLine;
use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronBranch;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronJobExpense;
use App\Models\Chevron\ChevronMoneyReceipt;
use App\Services\Accounting\JobCostLedgerService;
use App\Services\Accounting\PostingService;
use App\Services\Accounting\Sources\Chevron;
use App\Services\Accounting\Sources\SourceRegistry;
use App\Services\Accounting\VoucherService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;

class BillVoucherTest extends AccountingTestCase
{
    private const PERMISSIONS = [
        'cnf.bill.list', 'cnf.bill.create', 'cnf.bill.edit', 'cnf.bill.delete', 'cnf.bill.print', 'cnf.bill.post-voucher',
    ];

    private ChevronBranch $office;

    private ChevronBranch $port;

    private ChevronCustomer $customer;

    private AccFund $cash;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fundsTable();
        $this->billTables();
        $this->app->instance(SourceRegistry::class, new SourceRegistry([Chevron\BillSource::class]));

        AccAccount::create([
            'code'     => '010210', 'name' => 'Job In Work in Process', 'level' => 3, 'type' => 'asset', 'nature' => 'dr',
            'is_group' => true, 'parent_id' => $this->group('0102'),
        ]);

        AccPartyControlHead::create([
            'company_id'       => $this->chevron()->id, 'party_type' => AccPartyControlHead::TYPE_BRANCH, 'role' => AccPartyControlHead::ROLE_PARKING,
            'group_account_id' => $this->group('010210'), 'next_serial' => 1,
        ]);
        $this->office = ChevronBranch::create(['name' => 'Head Office']);
        $this->port = ChevronBranch::create(['name' => 'Chittagong']);
        $this->partyHeads();
        $this->fundHeads();
        $this->customer = $this->chevronCustomer('ABC Traders');
        $this->cash = $this->chevronFund('Cash', 'Petty Cash');
        DB::table('chevron_jobs')->insert(['id' => 10, 'job_no' => 'JOB-10', 'party_name' => 'ABC Traders', 'customer_id' => $this->customer->id, 'branch_id' => $this->office->id]);

        app(JobCostLedgerService::class)->save($this->chevron(), [
            'wip'                  => ['group_account_id' => $this->group('010210')],
            'coss_receiptable'     => ['group_account_id' => $this->group('050203')],
            'coss_non_receiptable' => ['group_account_id' => $this->group('050203')],
        ], null);
    }

    public function test_preview_shows_the_sale_and_the_advance_used_without_creating_anything(): void
    {
        $bill = $this->bill([25000], ['advance_amount' => 12930]);
        $ledgers = AccAccount::count();

        $response = $this->previewVoucher($bill)->assertOk()
            ->assertJson(['problems' => [], 'doc_no' => 'BIL000001'])
            ->assertJsonPath('details.4', ['label' => 'Bill amount', 'value' => '25,000.00'])
            ->assertJsonPath('details.5', ['label' => 'Advance used', 'value' => '12,930.00'])
            ->assertJsonPath('details.6', ['label' => 'Due', 'value' => '12,070.00']);

        $this->assertSame(
            [$this->receivableCode(), $this->salesCode(), $this->advanceCode(), $this->receivableCode()],
            array_column($response->json('lines'), 'account_code'),
        );
        $this->assertEquals([25000, 0, 12930, 0], array_column($response->json('lines'), 'debit'));
        $this->assertEquals([0, 25000, 0, 12930], array_column($response->json('lines'), 'credit'));
        $this->assertSame(0, AccVoucher::count());
        $this->assertSame($ledgers, AccAccount::count());
    }

    public function test_posting_from_the_screen_is_written_to_the_activity_log(): void
    {
        $this->postVoucher($this->bill([20000]))->assertOk();

        $activity = Activity::query()->where('log_name', 'voucher')->orderByDesc('id')->firstOrFail();
        $voucher = AccVoucher::findOrFail($activity->subject_id);
        $this->assertSame('POST', $activity->event);
        $this->assertSame("Posted voucher: {$voucher->voucher_no}", $activity->description);
        $this->assertSame('BIL000001', $activity->properties['attributes']['source_document']);
        $this->assertSame((int) $voucher->company_id, (int) $activity->company_id);
        $this->assertSame(auth()->id(), (int) $activity->causer_id);
    }

    public function test_posting_creates_a_journal_voucher_from_the_bill(): void
    {
        $bill = $this->bill([20000, 5000], ['advance_amount' => 12930]);

        $this->postVoucher($bill)->assertOk()->assertJsonPath('message', 'Voucher JV-2026-00001 posted for BIL000001.');

        $voucher = AccVoucher::with('lines.account')->firstOrFail();
        $this->assertSame('journal', $voucher->voucher_type);
        $this->assertSame('2026-11-19', $voucher->voucher_date->toDateString());
        $this->assertSame($this->office->id, (int) $voucher->branch_id);
        $this->assertSame('chevron.bill', $voucher->source_type);
        $this->assertSame("chevron.bill:{$bill->id}", $voucher->source_ref);
        $this->assertSame($bill->id, (int) $voucher->source_id);
        $this->assertSame('BIL000001', $voucher->source_doc_no);
        $this->assertSame('C&F bill BIL000001 — job JOB-10 — ABC Traders', $voucher->narration);
        $this->assertTrue($voucher->is_auto);
        $this->assertEquals(37930, $voucher->total_amount);

        // The customer is on its own ledgers and not on Sales.
        foreach ($voucher->lines as $line) {
            $isSales = $line->account->code === $this->salesCode();
            $this->assertSame($isSales ? null : $this->customer->id, $line->party_id === null ? null : (int) $line->party_id);
        }

        // What is left receivable is the bill's due amount.
        $receivable = $voucher->lines->filter(fn ($line) => $line->account->code === $this->receivableCode());
        $this->assertEquals(12070, $receivable->sum('debit') - $receivable->sum('credit'));
        $this->assertFalse($bill->fresh()->isEditable());
    }

    public function test_a_bill_without_advance_has_only_the_sale_and_includes_the_commission(): void
    {
        $bill = $this->bill([1000], ['commission_amount' => 250]);

        $this->postVoucher($bill)->assertOk();

        $this->assertSame([[$this->receivableCode(), 1250.0, 0.0], [$this->salesCode(), 0.0, 1250.0]], $this->postedLines());
    }

    public function test_a_bill_rounded_up_posts_the_rounded_amount_and_takes_an_advance_of_it(): void
    {
        $bill = $this->bill([321.67], ['round_off' => 0.33, 'net_payable' => 322, 'advance_amount' => 322, 'due_amount' => 0]);

        $this->previewVoucher($bill)->assertOk()
            ->assertJson(['problems' => []])
            ->assertJsonPath('details.4', ['label' => 'Bill amount', 'value' => '322.00']);
        $this->postVoucher($bill)->assertOk();

        $this->assertSame([
            [$this->receivableCode(), 322.0, 0.0],
            [$this->salesCode(), 0.0, 322.0],
            [$this->advanceCode(), 322.0, 0.0],
            [$this->receivableCode(), 0.0, 322.0],
        ], $this->postedLines());
    }

    public function test_a_bill_rounded_down_posts_the_rounded_amount_and_the_posting_screen_reads_the_minus(): void
    {
        $bill = $this->bill([123.12], ['round_off' => -0.12, 'net_payable' => 123, 'due_amount' => 123]);

        $this->postVoucher($bill)->assertOk();

        $this->assertSame([[$this->receivableCode(), 123.0, 0.0], [$this->salesCode(), 0.0, 123.0]], $this->postedLines());

        $entry = app(Chevron\BillSource::class)->entries(Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30'))->sole();
        $this->assertSame(-0.12, collect($entry->parts)->firstWhere('component', 'round_off')['amount']);
    }

    public function test_vat_of_a_bill_is_credited_to_vat_payable_and_not_to_sales(): void
    {
        $bill = $this->bill([1000], ['commission_amount' => 200, 'vat_rate' => 15, 'vat_amount' => 150,
            'total_payable'                              => 1350, 'net_payable' => 1350, 'due_amount' => 1350]);

        $this->postVoucher($bill)->assertOk();

        $this->assertSame([
            [$this->receivableCode(), 1350.0, 0.0],
            [$this->salesCode(), 0.0, 1200.0],
            [$this->ledgerCode('job_cost', 'vat_payable'), 0.0, 150.0],
        ], $this->postedLines());
    }

    public function test_a_bill_with_vat_needs_the_vat_payable_ledger(): void
    {
        AccPartyLedger::where('party_type', 'job_cost')->where('role', 'vat_payable')->delete();

        $with = $this->bill([1000], ['vat_rate' => 15, 'vat_amount' => 150, 'total_payable' => 1150]);
        $this->assertStringContainsString('The VAT Payable ledger is not set up', implode(' ', $this->previewVoucher($with)->json('problems')));

        $this->previewVoucher($this->bill([500]))->assertOk()->assertJson(['problems' => []]);
    }

    public function test_a_bill_without_rows_is_previewed_and_posted_by_its_sub_total(): void
    {
        $bill = $this->bill([], ['sub_total' => 500, 'total_payable' => 500, 'net_payable' => 500, 'due_amount' => 500]);

        $this->previewVoucher($bill)->assertOk()->assertJson(['problems' => []]);
        $this->postVoucher($bill)->assertOk();

        $this->assertSame([[$this->receivableCode(), 500.0, 0.0], [$this->salesCode(), 0.0, 500.0]], $this->postedLines());
    }

    public function test_posting_needs_no_posting_rule_and_ignores_one(): void
    {
        $this->assertSame(0, AccTransactionMapping::count());
        $this->map('chevron.bill', 'line', 'cash', 'capital');

        $this->postVoucher($this->bill([500]))->assertOk();

        $this->assertSame([$this->receivableCode(), $this->salesCode()], array_column($this->postedLines(), 0));
    }

    public function test_a_bill_with_a_minus_less_e_payment_row_posts_its_net_amount(): void
    {
        $head = DB::table('chevron_expense_heads')->insertGetId(['name' => 'LESS E PAYMENT', 'is_less_e_payment' => true]);
        $bill = $this->bill([500, -400, 150]);
        $bill->items()->where('amount', -400)->update(['expense_head_id' => $head]);

        $this->postVoucher($bill)->assertOk();

        $this->assertEquals(250, AccVoucher::firstOrFail()->total_amount);
    }

    public function test_a_bill_with_a_minus_row_on_another_head_posts_its_net_amount(): void
    {
        $this->postVoucher($this->bill([-50, 100]))->assertOk();

        $this->assertSame([[$this->receivableCode(), 50.0, 0.0], [$this->salesCode(), 0.0, 50.0]], $this->postedLines());
    }

    public function test_a_bill_that_cannot_be_posted_is_refused(): void
    {
        $cases = [
            'A bill of type Advance cannot be posted, because it is not earned revenue yet.'                                                         => $this->bill([100], ['bill_type' => 'Advance']),
            'No customer is linked to this bill. Link a customer to the job, then save the bill again.'                                              => $this->bill([100], ['customer_id' => null, 'job_id' => null]),
            'This bill has no amount to post.'                                                                                                       => $this->bill([0]),
            'The advance applied (200.00) is more than the bill amount (100.00).'                                                                    => $this->bill([100], ['advance_amount' => 200]),
            'The charge rows add up to 100.00 but the sub total is 900.00. Open the bill, check the rows and save it again.'                         => $this->bill([100], ['sub_total' => 900]),
            'The advance on this bill is not linked to a customer. Open the bill and save it again.'                                                 => $this->bill([100], ['customer_id' => null, 'advance_amount' => 10]),
        ];

        foreach ($cases as $message => $bill) {
            $this->postVoucher($bill)->assertUnprocessable()->assertJsonPath('message', $message);
        }

        $this->assertSame(0, AccVoucher::count());
    }

    public function test_the_bill_migration_links_every_bill_that_has_no_customer(): void
    {
        DB::table('chevron_jobs')->insert(['id' => 14, 'job_no' => 'JOB-14', 'party_name' => 'ABC Traders', 'customer_id' => null]);
        $byJobNo = $this->legacyBill(['job_id' => null, 'customer_id' => null]);
        $byJobId = $this->legacyBill(['customer_id' => null]);
        $byJobParty = $this->legacyBill(['job_id' => 14, 'job_no' => 'JOB-14', 'customer_id' => null, 'party_name' => 'Old copy']);
        $byOwnParty = $this->legacyBill(['job_id' => null, 'job_no' => null, 'customer_id' => null]);
        $gone = $this->legacyBill(['customer_id' => 9999]);
        $withAdvance = $this->legacyBill(['customer_id' => null, 'advance_amount' => 10]);
        $this->postVoucher($byJobNo)->assertUnprocessable()->assertJsonPath(
            'message',
            'No customer is linked to this bill. Link a customer to the job, then save the bill again.',
        );

        $migration = require database_path('migrations/2026_12_02_113516_link_legacy_bill_to_job_and_customer.php');
        $migration->up();
        $migration->up();

        $expected = [[$byJobNo, 10], [$byJobId, 10], [$byJobParty, 14], [$byOwnParty, null], [$gone, 10], [$withAdvance, 10]];
        foreach ($expected as $index => [$bill, $jobId]) {
            $this->assertEquals($jobId, $bill->fresh()->job_id, "bill {$index} job");
            $this->assertSame($this->customer->id, (int) $bill->fresh()->customer_id, "bill {$index} customer");
        }
        $this->assertEquals(-10, $this->customer->fresh()->advance_balance);
        $this->postVoucher($byJobNo->fresh())->assertOk();
        $this->assertSame(1, AccVoucher::count());
    }

    public function test_the_bill_migration_leaves_bills_alone_when_a_guess_would_be_needed(): void
    {
        DB::table('chevron_jobs')->insert([
            ['id' => 11, 'job_no' => 'JOB-TWICE', 'party_name' => 'Nobody', 'customer_id' => null],
            ['id' => 12, 'job_no' => 'JOB-TWICE', 'party_name' => 'Nobody', 'customer_id' => null],
            ['id' => 13, 'job_no' => 'JOB-NO-CUSTOMER', 'party_name' => 'Nobody', 'customer_id' => null],
        ]);
        $this->chevronCustomer('Twin');
        $this->chevronCustomer('Twin');
        $other = $this->chevronCustomer('Other Ltd');
        $unlinked = ['job_id' => null, 'customer_id' => null, 'party_name' => 'Nobody'];

        $cases = [
            'job number matches no job'              => [$this->legacyBill(['job_no' => 'JOB-MISSING'] + $unlinked), null, null],
            'job number matches two jobs'            => [$this->legacyBill(['job_no' => 'JOB-TWICE'] + $unlinked), null, null],
            'job has no customer, name matches none' => [$this->legacyBill(['job_id' => 13, 'job_no' => 'JOB-NO-CUSTOMER', 'customer_id' => null, 'party_name' => 'ABC Traders']), 13, null],
            'party name shared by two customers'     => [$this->legacyBill(['job_no' => null, 'party_name' => 'Twin'] + $unlinked), null, null],
            'bill already has another customer'      => [$this->legacyBill(['customer_id' => $other->id]), 10, $other->id],
        ];

        $migration = require database_path('migrations/2026_12_02_113516_link_legacy_bill_to_job_and_customer.php');
        $migration->up();

        foreach ($cases as $label => [$bill, $jobId, $customerId]) {
            $this->assertEquals($jobId, $bill->fresh()->job_id, "{$label}: job");
            $this->assertEquals($customerId, $bill->fresh()->customer_id, "{$label}: customer");
        }
    }

    public function test_deductions_do_not_stop_posting_and_the_voucher_carries_only_receivable_and_sales(): void
    {
        // No cost ledgers at all: a job without expense cost needs neither Work in Process nor Cost of Service.
        AccPartyLedger::where('party_type', 'job_cost')->whereIn('role', ['wip', 'coss_receiptable', 'coss_non_receiptable'])->delete();
        $bill = $this->bill([1000], ['commission_amount' => 200, 'less_customs_duty_tax' => 150, 'income_tax_cnf_com' => 60]);

        $this->previewVoucher($bill)->assertOk()->assertJsonPath('problems', []);
        $this->postVoucher($bill)->assertOk();

        $this->assertSame([
            [$this->receivableCode(), 1200.0, 0.0], [$this->salesCode(), 0.0, 1200.0],
        ], $this->postedLines());
        $this->assertEquals(1200, AccVoucher::firstOrFail()->total_amount);
    }

    public function test_a_missing_sales_ledger_blocks_posting_and_creates_nothing(): void
    {
        AccPartyLedger::where('party_type', 'job_cost')->where('role', 'sales')->delete();
        $bill = $this->bill([100]);
        $ledgers = AccAccount::count();

        $this->postVoucher($bill)->assertUnprocessable()->assertJsonPath(
            'message',
            'The Sales Accounts ledger is not set up. Set it up under Transaction Mapping → Company ledger heads.',
        );

        $this->assertSame($ledgers, AccAccount::count());
        $this->assertSame(0, AccVoucher::count());
    }

    public function test_a_customer_without_ledgers_blocks_posting_and_creates_nothing(): void
    {
        $other = $this->chevronCustomerWithoutLedger('No Ledger Ltd');
        $bill = $this->bill([100], ['customer_id' => $other->id, 'job_id' => null]);
        $ledgers = AccAccount::count();

        $this->postVoucher($bill)->assertUnprocessable();

        $this->assertSame(
            ['No Ledger Ltd has no Accounts Receivable ledger. Set it up under Transaction Mapping → Customer ledger heads.'],
            $this->previewVoucher($bill)->json('problems'),
        );
        $this->assertSame($ledgers, AccAccount::count());
        $this->assertSame(0, AccVoucher::count());
    }

    public function test_an_inactive_ledger_blocks_posting(): void
    {
        AccAccount::where('code', $this->salesCode())->update(['is_active' => false]);
        $bill = $this->bill([100]);

        $this->postVoucher($bill)->assertUnprocessable();

        $this->assertStringContainsString('is inactive', $this->previewVoucher($bill)->json('problems.0'));
        $this->assertSame(0, AccVoucher::count());
    }

    public function test_the_preview_warns_when_the_advance_used_is_not_posted_yet(): void
    {
        $bill = $this->bill([1000], ['advance_amount' => 400]);

        $note = $this->previewVoucher($bill)->assertOk()->assertJsonPath('problems', [])->json('notes.0');
        $this->assertStringContainsString('Only 0.00 of advance is posted', $note);

        $advanceLedger = AccAccount::where('code', $this->advanceCode())->value('id');
        app(VoucherService::class)->create([
            'company_id' => $this->chevron()->id, 'voucher_type' => 'receipt', 'voucher_date' => '2026-11-01',
            'lines'      => [
                ['account_id' => $this->acc['cash']->id, 'debit' => 400],
                ['account_id' => $advanceLedger, 'credit' => 400],
            ],
        ], null);

        $this->previewVoucher($bill)->assertJsonPath('notes', ['Job JOB-10 has no approved expense cost, so no job cost is posted.']);
    }

    public function test_an_unposted_advance_receipt_is_posted_with_the_bill(): void
    {
        $receipt = $this->receipt([['Cash', $this->cash->id, 400]]);
        $bill = $this->bill([1000], ['advance_amount' => 400]);

        $this->previewVoucher($bill)->assertOk()
            ->assertJsonPath('problems', [])
            ->assertJsonPath('notes', [
                'Posting this bill will also post Advance receipt(s) MR000001.',
                'Job JOB-10 has no approved expense cost, so no job cost is posted.',
            ]);

        $this->postVoucher($bill)->assertOk();

        $this->assertNotNull(AccVoucher::where('source_type', ChevronMoneyReceipt::ACCOUNTING_SOURCE)->where('source_id', $receipt->id)->first());
        $this->assertSame(2, AccVoucher::posted()->count());
        $this->assertEquals(0.0, $this->balance($this->advanceCode()));
        $this->assertEquals(600.0, $this->balance($this->receivableCode()));
    }

    public function test_an_unpostable_advance_receipt_blocks_the_bill(): void
    {
        $this->receipt([['Cash', null, 400]]);
        $bill = $this->bill([1000], ['advance_amount' => 400]);

        $this->postVoucher($bill)->assertUnprocessable()->assertJsonPath(
            'message',
            'Receipt MR000001 cannot be posted with this bill: Payment row 1: select the account the money was received in.',
        );
        $this->assertSame(0, AccVoucher::count());
    }

    public function test_the_voucher_also_moves_the_job_cost_from_work_in_process_into_cost_of_service(): void
    {
        $this->expense(42523.80);
        $this->expense(0, 50);
        $bill = $this->bill([1000], ['advance_amount' => 1000]);
        $vouchers = AccVoucher::count();
        $codes = [
            $this->receivableCode(), $this->salesCode(), $this->cossCode(), $this->cossNonCode(), $this->wipCode(),
            $this->advanceCode(), $this->receivableCode(),
        ];

        $response = $this->previewVoucher($bill)->assertOk()
            ->assertJsonPath('problems', [])
            ->assertJsonPath('details.7', ['label' => 'Receiptable cost', 'value' => '42,523.80'])
            ->assertJsonPath('details.8', ['label' => 'Non-receiptable cost', 'value' => '50.00']);

        $this->assertSame($codes, array_column($response->json('lines'), 'account_code'));
        $this->assertEquals([1000, 0, 42523.80, 50, 0, 1000, 0], array_column($response->json('lines'), 'debit'));
        $this->assertEquals([0, 1000, 0, 0, 42573.80, 0, 1000], array_column($response->json('lines'), 'credit'));
        $this->assertSame($vouchers, AccVoucher::count());

        $this->postVoucher($bill)->assertOk();

        $voucher = AccVoucher::posted()->with('lines.account')->where('source_type', ChevronBill::ACCOUNTING_SOURCE)->firstOrFail();
        $this->assertEquals(44573.80, $voucher->total_amount);
        $this->assertSame($codes, $voucher->lines->sortBy('sort_order')->map(fn ($line) => $line->account->code)->values()->all());
        $this->assertSame(0.0, $this->balance($this->wipCode()), 'Work in Process of the job is empty again.');
        $this->assertSame(42523.80, $this->balance($this->cossCode()));
        $this->assertSame(50.0, $this->balance($this->cossNonCode()));
        foreach ($voucher->lines as $line) {
            $onCustomerLedger = in_array($line->account->code, [$this->receivableCode(), $this->advanceCode()], true);
            $this->assertSame($onCustomerLedger ? $this->customer->id : null, $line->party_id === null ? null : (int) $line->party_id);
        }
    }

    public function test_a_kind_of_cost_the_job_does_not_have_gets_no_line(): void
    {
        $this->expense(0, 300);

        $this->postVoucher($this->bill([1000]))->assertOk();

        $this->assertSame([
            [$this->receivableCode(), 1000.0, 0.0], [$this->salesCode(), 0.0, 1000.0],
            [$this->cossNonCode(), 300.0, 0.0], [$this->wipCode(), 0.0, 300.0],
        ], $this->postedLines());
    }

    public function test_an_approved_expense_that_is_not_posted_is_posted_with_the_bill(): void
    {
        $this->expense(100);
        $waiting = $this->expense(40, posted: false);
        $this->expense(0, posted: false);
        $bill = $this->bill([1000]);

        $this->previewVoucher($bill)->assertOk()
            ->assertJsonPath('problems', [])
            ->assertJsonPath('notes', ['Posting this bill will also post approved expenses of job JOB-10: EXP000002.']);

        $this->postVoucher($bill)->assertOk();

        $this->assertNotNull(AccVoucher::where('source_type', ChevronJobExpense::WIP_SOURCE)->where('source_id', $waiting)->first());
        $this->assertSame(3, AccVoucher::posted()->count());
        $this->assertSame(140.0, $this->balance($this->cossCode()));
        $this->assertSame(0.0, $this->balance($this->wipCode()));
    }

    public function test_a_long_list_of_unposted_expenses_is_cut_short(): void
    {
        foreach (range(1, 12) as $ignored) {
            $this->expense(10, posted: false);
        }

        $response = $this->previewVoucher($this->bill([1000]))->assertOk()->assertJsonPath('problems', []);
        $note = $response->json('notes.0');

        $this->assertStringContainsString('EXP000010 and 2 more.', $note);
        $this->assertStringNotContainsString('EXP000011', $note);
    }

    public function test_expenses_of_every_branch_are_counted_and_only_unapproved_ones_are_left_out_with_a_note(): void
    {
        $this->expense(100);
        $this->expense(999, overrides: ['status' => 'Draft'], posted: false);
        $this->expense(500, overrides: ['branch_id' => $this->port->id]);
        $this->expense(600, overrides: ['branch_id' => $this->port->id], posted: false);
        $this->expense(700, overrides: ['job_id' => 11]);

        $response = $this->previewVoucher($this->bill([1000]))->assertOk()
            ->assertJsonPath('problems', [])
            ->assertJsonPath('notes', [
                'Posting this bill will also post approved expenses of job JOB-10: EXP000004.',
                'Not counted, because not approved: 1 expense of this job.',
            ]);

        $this->assertEquals([1000, 0, 1200, 0], array_column($response->json('lines'), 'debit'));
    }

    public function test_the_job_cost_of_another_branch_is_posted_with_the_bill_through_that_branchs_parking_ledger(): void
    {
        $portExpense = $this->expense(600, 30, overrides: ['branch_id' => $this->port->id], posted: false);
        $bill = $this->bill([1000]);

        $this->postVoucher($bill)->assertOk();

        $expenseVoucher = AccVoucher::posted()->with('lines.account')
            ->where('source_type', ChevronJobExpense::WIP_SOURCE)->where('source_id', $portExpense)->firstOrFail();
        $credited = $expenseVoucher->lines->filter(fn ($line) => (float) $line->credit > 0)->map(fn ($line) => $line->account->code)->values()->all();

        $this->assertSame($this->port->id, (int) $expenseVoucher->branch_id);
        $this->assertSame([$this->parkingCode($this->port)], $credited);
        $this->assertSame(-630.0, $this->balance($this->parkingCode($this->port)));
        $this->assertSame(0.0, $this->balance($this->parkingCode($this->office)));
        $this->assertSame(600.0, $this->balance($this->cossCode()));
        $this->assertSame(30.0, $this->balance($this->cossNonCode()));
        $this->assertSame(0.0, $this->balance($this->wipCode()));
        $this->assertSame($this->office->id, (int) $bill->postedVoucher()->firstOrFail()->branch_id);
    }

    public function test_an_expense_of_a_branch_without_a_parking_ledger_blocks_the_bill(): void
    {
        $this->expense(100, overrides: ['branch_id' => $this->port->id], posted: false);
        $this->expense(50, overrides: ['branch_id' => $this->port->id], posted: false);
        AccPartyLedger::where(['party_type' => 'branch', 'party_id' => $this->port->id, 'role' => 'parking'])->delete();
        $bill = $this->bill([1000]);

        $this->previewVoucher($bill)->assertJsonPath('problems', [
            'Expenses EXP000001, EXP000002 cannot be posted with this bill: Branch Chittagong has no Job In Work in Process Parking ledger. Set it up under Transaction Mapping → Branch parking ledger head.',
        ]);

        $this->postVoucher($bill)->assertUnprocessable();
        $this->assertSame(0, AccVoucher::count());
    }

    public function test_a_bill_with_no_job_or_no_cost_posts_the_sale_only(): void
    {
        $withoutJob = $this->bill([100], ['job_id' => null, 'job_no' => null]);
        $this->previewVoucher($withoutJob)->assertJsonPath('notes', ['This bill has no job, so no job cost is posted.']);

        // The cost ledgers are not needed when there is no cost.
        AccPartyLedger::where('party_type', 'job_cost')->whereIn('role', ['wip', 'coss_receiptable', 'coss_non_receiptable'])->delete();
        $withoutCost = $this->bill([100]);

        $this->previewVoucher($withoutCost)->assertJsonPath('notes', ['Job JOB-10 has no approved expense cost, so no job cost is posted.']);
        $this->postVoucher($withoutJob)->assertOk();
        $this->postVoucher($withoutCost)->assertOk();
        $this->assertEquals([100, 100], AccVoucher::pluck('total_amount')->all());
    }

    public function test_a_missing_cost_ledger_blocks_a_bill_that_has_cost(): void
    {
        $this->expense(100, 20);
        $bill = $this->bill([1000]);
        AccPartyLedger::where('party_type', 'job_cost')->whereIn('role', ['wip', 'coss_non_receiptable'])->delete();

        $this->previewVoucher($bill)->assertJsonPath('problems', [
            'The Cost of Service Non_Receiptable (COSS) ledger is not set up. Set it up under Transaction Mapping → Company ledger heads.',
            'The Job In Work in Process ledger is not set up. Set it up under Transaction Mapping → Company ledger heads.',
        ]);
        $this->postVoucher($bill)->assertUnprocessable();
        $this->assertSame(0, AccVoucher::where('source_type', ChevronBill::ACCOUNTING_SOURCE)->count());
    }

    public function test_a_second_bill_of_the_job_takes_only_the_cost_not_moved_yet(): void
    {
        $this->expense(100, 10);
        $first = $this->bill([1000]);
        $this->postVoucher($first)->assertOk();
        $firstVoucher = $first->postedVoucher()->firstOrFail();
        $second = $this->bill([500]);

        $this->previewVoucher($second)->assertJsonPath('problems', [])
            ->assertJsonPath('notes', ["The cost of job JOB-10 is already in Cost of Service ({$firstVoucher->voucher_no}), so it is not posted again."])
            ->assertJsonCount(2, 'lines');

        $this->expense(40);
        $this->postVoucher($second)->assertOk();

        $this->assertSame(140.0, $this->balance($this->cossCode()));
        $this->assertSame(10.0, $this->balance($this->cossNonCode()));
        $this->assertSame(0.0, $this->balance($this->wipCode()));

        // Cancelling the first voucher releases the cost it moved, and only that.
        app(VoucherService::class)->cancel($firstVoucher, 'Wrong date', null);

        $this->previewVoucher($first->fresh())->assertJsonPath('details.7.value', '100.00')->assertJsonPath('details.8.value', '10.00');
    }

    public function test_cost_moved_by_a_job_cost_transfer_is_not_posted_again(): void
    {
        $this->expense(100);
        $this->transferVoucher($this->ledgerCode('job_cost', 'coss_receiptable'), 30);
        // A transfer rule may debit a ledger that is not on the card.
        $this->map('chevron.job_cost_transfer', 'receiptable', 'rent', 'capital');
        $this->transferVoucher($this->acc['rent']->code, 25);

        $this->previewVoucher($this->bill([1000]))->assertJsonPath('details.7.value', '45.00');
    }

    public function test_the_bill_is_refused_when_more_cost_was_moved_than_work_in_process_holds(): void
    {
        $expense = $this->expense(100);
        $first = $this->bill([1000]);
        $this->postVoucher($first)->assertOk();
        $firstVoucher = $first->postedVoucher()->firstOrFail();

        app(VoucherService::class)->cancel(AccVoucher::posted()->where('source_type', ChevronJobExpense::WIP_SOURCE)->firstOrFail(), 'Wrong', null);
        DB::table('chevron_job_expenses')->where('id', $expense)->update(['status' => 'Draft']);

        $this->postVoucher($this->bill([500]))->assertUnprocessable()->assertJsonPath(
            'message',
            "More cost of job JOB-10 was moved to Cost of Service ({$firstVoucher->voucher_no}) than is now in Work in Process. Cancel that voucher, then post again.",
        );
    }

    public function test_the_job_cost_transfer_offers_only_what_the_bill_voucher_left(): void
    {
        $this->app->instance(SourceRegistry::class, new SourceRegistry([Chevron\JobCostTransferSource::class]));
        $this->expense(100, 10);
        $this->expense(500, overrides: ['branch_id' => $this->port->id]);
        $this->postVoucher($this->bill([1000]))->assertOk();
        $entries = fn () => collect(app(PostingService::class)
            ->entries($this->chevron(), Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30')))
            ->pluck('amount', 'ref')->all();

        $this->assertSame([], $entries(), 'The bill voucher moved the cost of both branches.');

        $this->expense(40, overrides: ['branch_id' => $this->port->id]);

        $this->assertSame(["chevron.job_cost_transfer:10-{$this->office->id}" => 40.0], $entries());
    }

    public function test_a_bill_cannot_be_posted_twice(): void
    {
        $bill = $this->bill([100]);
        $this->postVoucher($bill)->assertOk();

        $this->postVoucher($bill)->assertUnprocessable()->assertJsonPath('message', 'This bill is already posted as JV-2026-00001.');

        $this->assertSame(1, AccVoucher::count());
    }

    public function test_cancelling_the_voucher_unlocks_the_bill_and_it_can_be_posted_again(): void
    {
        $bill = $this->bill([100]);
        $this->postVoucher($bill)->assertOk();

        app(VoucherService::class)->cancel(AccVoucher::firstOrFail(), 'Wrong amount', null);

        $this->assertTrue($bill->fresh()->isEditable());
        $this->postVoucher($bill)->assertOk();
        $this->assertSame(1, AccVoucher::posted()->count());
        $this->assertSame(2, AccVoucher::count());
    }

    public function test_the_posting_screen_sees_a_list_posted_bill_as_posted_even_after_money_is_collected(): void
    {
        $bill = $this->bill([100]);
        $this->postVoucher($bill)->assertOk();
        $status = fn () => app(PostingService::class)
            ->entries($this->chevron(), Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30'))[0]['status'];
        $this->assertSame('posted', $status());

        $this->travelTo(Carbon::parse('2026-11-29 10:00:00'));
        DB::table('chevron_money_receipt_allocations')->insert(['receipt_id' => 1, 'bill_id' => $bill->id, 'amount' => 40]);
        $bill->fresh()->syncReceivedAmount();

        $this->assertEquals(40, $bill->fresh()->received_amount);
        $this->assertSame('posted', $status());
    }

    public function test_a_posted_bill_cannot_be_edited_updated_or_deleted(): void
    {
        $bill = $this->bill([100]);
        $this->postVoucher($bill)->assertOk();
        $reason = 'Voucher JV-2026-00001 is posted. Cancel it in Accounting to change this bill.';

        $this->asChevron()->get(route('chevron.cnf.bills.edit', $bill->id))->assertForbidden();
        $this->asChevron()->put(route('chevron.cnf.bills.update', $bill->id), $this->payload(999))
            ->assertRedirect(route('chevron.cnf.bills.show', $bill->id))
            ->assertSessionHas('error', $reason);
        $this->asChevron()->deleteJson(route('chevron.cnf.bills.destroy', $bill->id))
            ->assertUnprocessable()
            ->assertJsonPath('message', $reason);

        $this->assertEquals(100, $bill->fresh()->sub_total);
        $this->assertSame(1, $bill->items()->count());
    }

    public function test_an_unposted_bill_can_still_be_edited_and_deleted(): void
    {
        $bill = $this->bill([100]);

        $this->asChevron()->get(route('chevron.cnf.bills.edit', $bill->id))->assertOk();
        $this->asChevron()->put(route('chevron.cnf.bills.update', $bill->id), $this->payload(300))->assertSessionHasNoErrors();
        $this->assertEquals(300, $bill->fresh()->sub_total);

        $this->asChevron()->deleteJson(route('chevron.cnf.bills.destroy', $bill->id))->assertOk();
        $this->assertNull($bill->fresh());
    }

    public function test_another_branchs_bill_is_not_found(): void
    {
        $bill = $this->bill([100], ['branch_id' => $this->port->id]);

        $this->asChevron()->get(route('chevron.cnf.bills.show', $bill->id))->assertNotFound();
        $this->asChevron()->get(route('chevron.cnf.bills.edit', $bill->id))->assertNotFound();
        $this->asChevron()->get(route('chevron.cnf.bills.print', $bill->id))->assertNotFound();
        $this->asChevron()->put(route('chevron.cnf.bills.update', $bill->id), $this->payload(999))->assertNotFound();
        $this->asChevron()->deleteJson(route('chevron.cnf.bills.destroy', $bill->id))->assertNotFound();
        $this->previewVoucher($bill)->assertNotFound();
        $this->postVoucher($bill)->assertNotFound();

        $this->assertSame($this->port->id, (int) $bill->fresh()->branch_id);
        $this->assertEquals(100, $bill->fresh()->sub_total);
        $this->assertSame(0, AccVoucher::count());
    }

    public function test_posting_needs_its_own_permission(): void
    {
        $bill = $this->bill([100]);
        $others = array_values(array_diff(self::PERMISSIONS, ['cnf.bill.post-voucher']));

        $this->previewVoucher($bill, $others)->assertForbidden();
        $this->postVoucher($bill, $others)->assertForbidden();

        $this->assertSame(0, AccVoucher::count());
    }

    public function test_the_list_offers_posting_and_locks_a_posted_bill(): void
    {
        $posted = $this->bill([100]);
        $open = $this->bill([100]);
        $advance = $this->bill([100], ['bill_type' => 'Advance']);
        $this->postVoucher($posted)->assertOk();

        $rows = collect($this->listRows())->keyBy('bill_no');

        $this->assertStringContainsString('btn-post-voucher', $rows[$open->bill_no]['action']);
        $this->assertStringContainsString('Not posted', $rows[$open->bill_no]['voucher']);
        $this->assertStringContainsString('/edit', $rows[$open->bill_no]['action']);

        $this->assertStringNotContainsString('btn-post-voucher', $rows[$posted->bill_no]['action']);
        $this->assertStringContainsString('JV-2026-00001', $rows[$posted->bill_no]['voucher']);
        $this->assertStringContainsString('fa-lock', $rows[$posted->bill_no]['action']);
        $this->assertStringContainsString('fa-eye', $rows[$posted->bill_no]['action']);
        $this->assertStringNotContainsString('/edit', $rows[$posted->bill_no]['action']);
        $this->assertStringNotContainsString('btn-delete', $rows[$posted->bill_no]['action']);

        $this->assertStringNotContainsString('btn-post-voucher', $rows[$advance->bill_no]['action']);
        $this->assertStringNotContainsString('Not posted', $rows[$advance->bill_no]['voucher']);

        $without = collect($this->listRows(['cnf.bill.list']))->keyBy('bill_no');
        $this->assertStringNotContainsString('btn-post-voucher', $without[$open->bill_no]['action']);
    }

    public function test_the_list_can_be_filtered_by_voucher_state_and_still_searched(): void
    {
        $posted = $this->bill([100]);
        $this->bill([100]);
        $this->bill([100], ['bill_type' => 'Advance']);
        $this->postVoucher($posted)->assertOk();

        $numbers = fn (string $voucher, string $global = '') => collect($this->listRows(query: [
            'search'  => ['value' => $global],
            'columns' => [
                ['data' => 'bill_no', 'name' => 'bill_no', 'searchable' => 'true', 'search' => ['value' => '']],
                ['data' => 'voucher', 'name' => 'voucher', 'searchable' => 'true', 'search' => ['value' => $voucher]],
            ],
        ]))->pluck('bill_no')->sort()->values()->all();

        $this->assertSame(['BIL000001'], $numbers('posted'));
        $this->assertSame(['BIL000002'], $numbers('unposted'));
        $this->assertSame(['BIL000001', 'BIL000002', 'BIL000003'], $numbers(''));
        $this->assertSame(['BIL000002'], $numbers('', 'BIL000002'));

        $this->asChevron()->get(route('chevron.cnf.bills.index'))->assertOk()
            ->assertSee('Filter by voucher')
            ->assertSee('.btn-post-voucher', false);
    }

    public function test_the_list_totals_cover_every_matching_bill_not_only_the_page(): void
    {
        $this->bill([1000], ['advance_amount' => 300, 'received_amount' => 100]);
        $this->bill([500.5]);
        $this->bill([200], ['bill_type' => 'Advance']);
        $totals = [
            'net_payable'    => '1,700.50', 'advance_amount' => '300.00', 'received_amount' => '100.00',
            'settled_amount' => '0.00', 'due_amount' => '1,300.50',
        ];

        foreach ([0, 2] as $start) {
            $page = $this->listResponse(query: ['start' => $start, 'length' => 1]);

            $this->assertCount(1, $page['data']);
            $this->assertSame($totals, $page['totals']);
        }
    }

    public function test_the_list_due_falls_by_everything_collected_and_sorts_by_it(): void
    {
        $this->bill([1000], [
            'advance_amount'  => 200, 'received_amount' => 500, 'received_ait' => 50, 'received_vat' => 30,
            'settled_amount'  => 20,
        ]);
        $this->bill([100]);

        $answer = $this->listResponse(sort: 'due_amount');
        $this->assertSame(['BIL000002', 'BIL000001'], array_column($answer['data'], 'bill_no'));

        $row = $answer['data'][1];
        $this->assertSame(['200.00', '20.00'], [$row['advance_amount'], $row['settled_amount_fmt']]);
        $this->assertSame('200.00', $row['due_amount_fmt']);
        $this->assertStringContainsString('>Partial<', $row['payment_status']);
        $this->assertSame(['20.00', '300.00'], [$answer['totals']['settled_amount'], $answer['totals']['due_amount']]);
        $this->assertStringContainsString('AIT 50.00', $answer['totals']['received_amount']);

        $view = $this->asChevron()->get(route('chevron.cnf.bills.show', 1))->assertOk();
        $this->assertSame(200.0, $view->viewData('bill')->balance);
        $view->assertSeeInOrder(['Total received', 'AIT', '50.00', 'VAT', '30.00', 'Settled', '20.00', 'Outstanding balance', '200.00']);
    }

    public function test_the_list_payment_status_counts_only_money_receipts(): void
    {
        $this->bill([100]);
        $this->bill([100], ['advance_amount' => 40]);
        $this->bill([100], ['advance_amount' => 100]);
        $this->bill([100], ['received_amount' => 100]);
        $this->bill([100], ['received_amount' => 90, 'settled_amount' => 10]);
        $this->bill([100], ['received_amount' => 120, 'excess_amount' => 20]);
        $this->bill([]);
        // Over-collected, then raised: money is due again.
        $this->bill([150], ['received_amount' => 120, 'excess_amount' => 20]);

        $statuses = array_map(
            fn (array $row) => strip_tags($row['payment_status']),
            $this->listResponse(sort: 'bill_no')['data'],
        );

        $this->assertSame(['Not Collected', 'Not Collected', '—', 'Paid', 'Paid', 'Excess 20.00', '—', 'Partial'], $statuses);
    }

    public function test_the_list_totals_follow_the_filters_and_the_branch(): void
    {
        DB::table('chevron_jobs')->insert(['id' => 20, 'job_no' => 'JOB-20', 'customer_id' => $this->customer->id, 'branch_id' => $this->office->id]);
        $posted = $this->bill([100]);
        $this->bill([40], ['job_id' => 20]);
        $this->bill([9000], ['branch_id' => $this->port->id]);
        $this->postVoucher($posted)->assertOk();

        foreach ([
            'every bill of the branch' => [[], [], '140.00'],
            'job number'               => [['job_no' => 'JOB-20'], [], '40.00'],
            'voucher posted'           => [['voucher' => 'posted'], [], '100.00'],
            'global search'            => [[], ['search' => ['value' => 'BIL000002']], '40.00'],
            'no match'                 => [['job_no' => 'NOPE'], [], '0.00'],
        ] as $case => [$filters, $query, $total]) {
            $totals = $this->listResponse($filters, query: $query)['totals'];

            $this->assertSame([$total, $total], [$totals['net_payable'], $totals['due_amount']], $case);
        }
    }

    public function test_the_list_finds_a_party_name_typed_with_single_spaces(): void
    {
        // Imported names hold runs of spaces, which the screen shows as one.
        $this->bill([100], ['customer_id' => $this->chevronCustomer('SMC  ENTERPRISE   LTD.')->id]);
        $this->bill([100], ['customer_id' => $this->chevronCustomer('RENATA PLC.')->id]);
        // No customer: the party name is the job's.
        DB::table('chevron_jobs')->insert(['id' => 30, 'job_no' => 'JOB-30', 'party_name' => 'Walk In Traders', 'branch_id' => $this->office->id]);
        $this->bill([100], ['job_id' => 30, 'customer_id' => null]);
        $found = fn (array $filters, array $query = []): array => array_column(
            $this->listResponse($filters, query: $query)['data'],
            'bill_no',
        );

        foreach (['SMC ENTERPRISE', 'smc enterprise ltd.', '  Enterprise   LTD ', 'SMC  ENTERPRISE   LTD.'] as $typed) {
            $this->assertSame(['BIL000001'], $found(['party_name' => $typed]), $typed);
        }

        $this->assertSame(['BIL000002'], $found(['party_name' => 'renata']));
        $this->assertSame([], $found(['party_name' => 'LTD ENTERPRISE']));
        $this->assertSame(['BIL000001'], $found([], ['search' => ['value' => 'SMC ENTERPRISE']]));
        $this->assertSame(['BIL000003'], $found(['party_name' => 'walk in']));
        $this->assertSame(['BIL000003'], $found(['job_no' => 'JOB-30']));
    }

    public function test_the_list_shows_and_sorts_by_the_job_number_and_the_party_name(): void
    {
        DB::table('chevron_jobs')->insert([
            ['id' => 31, 'job_no' => 'JOB-31', 'party_name' => 'Cargo House', 'branch_id' => $this->office->id],
            ['id' => 5, 'job_no' => 'JOB-05', 'party_name' => 'Old Job Name', 'branch_id' => $this->office->id],
        ]);
        $this->bill([100]);
        $this->bill([100], ['job_id' => 31, 'customer_id' => null]);
        $this->bill([100], ['job_id' => 5, 'customer_id' => $this->chevronCustomer('Delta Mills')->id]);

        $listed = fn (string $sort, string $direction): array => array_map(
            fn (array $row) => [$row['job_no'], $row['party_name']],
            $this->listResponse(sort: $sort, direction: $direction)['data'],
        );

        $byNumber = [['JOB-05', 'Delta Mills'], ['JOB-10', 'ABC Traders'], ['JOB-31', 'Cargo House']];
        $byName = [['JOB-10', 'ABC Traders'], ['JOB-31', 'Cargo House'], ['JOB-05', 'Delta Mills']];

        $this->assertSame($byNumber, $listed('job_no', 'asc'));
        $this->assertSame(array_reverse($byNumber), $listed('job_no', 'desc'));
        $this->assertSame($byName, $listed('party_name', 'asc'));
        $this->assertSame(array_reverse($byName), $listed('party_name', 'desc'));
        $this->assertArrayNotHasKey('customer', $this->listResponse()['data'][0]);
    }

    public function test_a_bill_reads_its_job_number_and_party_from_the_job_and_the_customer(): void
    {
        $customer = $this->chevronCustomer('Delta Mills');
        $customer->update(['address' => 'Delta Road']);
        DB::table('chevron_jobs')->insert(['id' => 40, 'job_no' => 'JOB-40', 'party_name' => 'Job Party', 'party_address' => 'Job Road', 'customer_id' => $customer->id]);

        $bill = $this->bill([100], ['job_id' => 40, 'customer_id' => $customer->id]);
        $this->assertSame(['JOB-40', 'Delta Mills', 'Delta Road'], [$bill->job_no, $bill->party_name, $bill->party_address]);

        // A renamed customer shows on the saved bill.
        $customer->update(['name' => 'Delta Mills Ltd', 'address' => null]);
        $bill = $bill->fresh();
        $this->assertSame(['Delta Mills Ltd', 'Job Road'], [$bill->party_name, $bill->party_address]);

        // The job's address is not used for another party.
        $bill->update(['customer_id' => $this->customer->id]);
        $this->assertNull($bill->fresh()->party_address);

        $bill->update(['customer_id' => null]);
        $this->assertSame(['Job Party', 'Job Road'], [$bill->fresh()->party_name, $bill->fresh()->party_address]);
    }

    public function test_the_migrations_keep_the_address_on_the_customer_and_drop_the_three_columns(): void
    {
        $blank = $this->chevronCustomer('Blank Address Ltd');
        $filled = $this->chevronCustomer('Filled Address Ltd');
        $filled->update(['address' => 'Kept']);
        DB::table('chevron_jobs')->where('id', 10)->update(['party_address' => 'Job Road']);
        $old = $this->legacyBill(['customer_id' => $blank->id, 'party_name' => $blank->name]);
        $new = $this->legacyBill(['customer_id' => $blank->id, 'party_name' => $blank->name]);
        $other = $this->legacyBill(['customer_id' => $filled->id, 'party_name' => $filled->name]);
        // No customer, and the same name and address as its job: nothing to lose.
        $walkIn = $this->legacyBill(['customer_id' => null]);
        Schema::table('chevron_bills', fn (Blueprint $table) => $table->text('party_address')->nullable());
        foreach ([[$old, '2026-11-01', 'Old Road'], [$new, '2026-11-02', 'New Road'], [$other, '2026-11-02', 'Bill Road'], [$walkIn, '2026-11-02', 'Job Road']] as [$bill, $date, $address]) {
            DB::table('chevron_bills')->where('id', $bill->id)->update(['bill_date' => $date, 'party_address' => $address]);
        }

        $fill = require database_path('migrations/2026_12_14_132336_fill_empty_chevron_customer_addresses_from_bills.php');
        $fill->up();

        $this->assertSame(['New Road', 'Kept'], [$blank->fresh()->address, $filled->fresh()->address]);

        $remove = require database_path('migrations/2026_12_14_132337_remove_job_and_party_columns_from_chevron_bills_table.php');
        $listed = function () use ($remove): string {
            try {
                $remove->up();
            } catch (\RuntimeException $exception) {
                $this->assertTrue(Schema::hasColumn('chevron_bills', 'job_no'));

                return Str::after($exception->getMessage(), 'migrate again: ');
            }
            $this->fail('A value that would be lost must stop the migration.');
        };
        $set = fn (ChevronBill $bill, array $values) => DB::table('chevron_bills')->where('id', $bill->id)->update($values);

        // An address the customer does not have.
        $this->assertSame("{$old->bill_no}, {$other->bill_no}", $listed());
        $set($old, ['party_address' => 'New Road']);
        $set($other, ['party_address' => 'Kept']);

        $set($new, ['party_name' => 'Someone Else']);
        $this->assertSame($new->bill_no, $listed());
        $set($new, ['party_name' => $blank->name]);

        // A job number with no job.
        $set($old, ['job_id' => null]);
        $this->assertSame($old->bill_no, $listed());
        $set($old, ['job_id' => 10]);

        $remove->up();
        $this->assertFalse(Schema::hasColumn('chevron_bills', 'job_no'));
        $this->assertFalse(Schema::hasColumn('chevron_bills', 'party_name'));
        $this->assertFalse(Schema::hasColumn('chevron_bills', 'party_address'));
        $this->assertSame('JOB-10', DB::table('chevron_job_bill_view')->where('bill_id', $new->id)->value('job_no'));
        $this->assertSame('Blank Address Ltd', DB::table('chevron_job_bill_view')->where('bill_id', $new->id)->value('party_name'));

        $remove->down();
        $this->assertSame(
            ['JOB-10', 'Blank Address Ltd', 'New Road'],
            array_values((array) DB::table('chevron_bills')->where('id', $new->id)->first(['job_no', 'party_name', 'party_address'])),
        );
    }

    public function test_the_list_is_newest_first_and_sorts_by_the_clicked_column(): void
    {
        $this->bill([200]);
        $this->bill([300]);
        $this->bill([100]);
        // Same amount as the second bill: the later one comes first.
        $this->bill([300]);

        foreach ([
            'newest first' => [null, 'asc', [4, 3, 2, 1]],
            'amount up'    => ['net_payable', 'asc', [3, 1, 4, 2]],
            'amount down'  => ['net_payable', 'desc', [4, 2, 1, 3]],
            'number up'    => ['bill_no', 'asc', [1, 2, 3, 4]],
        ] as $case => [$column, $direction, $numbers]) {
            $this->assertSame(
                array_map(fn (int $number) => "BIL00000{$number}", $numbers),
                array_column($this->listResponse(sort: $column, direction: $direction)['data'], 'bill_no'),
                $case,
            );
        }

        $page = $this->asChevron()->get(route('chevron.cnf.bills.index'))->assertOk();

        foreach (['net_payable', 'advance_amount', 'received_amount', 'settled_amount', 'due_amount'] as $column) {
            // Once under the heading and once in the Total row.
            $this->assertSame(2, substr_count($page->getContent(), 'data-total="'.$column.'"'), $column);
        }
    }

    public function test_the_view_page_offers_posting_and_then_shows_the_voucher_and_the_lock(): void
    {
        $bill = $this->bill([100]);
        $url = route('chevron.cnf.bills.show', $bill->id);

        $this->asChevron()->get($url)->assertOk()
            ->assertSee('btn-post-voucher', false)
            ->assertDontSee('Accounting Voucher');

        $this->postVoucher($bill)->assertOk();

        $this->asChevron()->get($url)->assertOk()
            ->assertSee('Accounting Voucher')
            ->assertSee('JV-2026-00001')
            ->assertSee($this->salesCode())
            ->assertSee('Cancel it in Accounting to change this bill.')
            ->assertDontSee('btn-post-voucher', false)
            ->assertDontSee(route('chevron.cnf.bills.edit', $bill->id), false);
    }

    public function test_saving_works_out_the_totals_from_the_rows(): void
    {
        $this->asChevron()->post(route('chevron.cnf.bills.store'), ['sub_total' => 999999] + $this->payload(750))
            ->assertSessionHasNoErrors();

        $bill = ChevronBill::firstOrFail();
        $this->assertEquals(750, $bill->sub_total);
        $this->assertEquals(750, $bill->total_payable);
        $this->assertEquals(750, $bill->due_amount);

        $this->postVoucher($bill)->assertOk();
        $this->assertEquals(750, AccVoucher::firstOrFail()->total_amount);
    }

    public function test_negative_amounts_are_rejected_when_saving(): void
    {
        $payload = ['commission_amount' => -1, 'less_customs_duty_tax' => -2, 'income_tax_cnf_com' => -3] + $this->payload(-5);
        $errors = ['commission_amount', 'less_customs_duty_tax', 'income_tax_cnf_com'];

        $this->asChevron()->post(route('chevron.cnf.bills.store'), $payload)->assertSessionHasErrors($errors);

        $bill = $this->bill([100]);
        $this->asChevron()->put(route('chevron.cnf.bills.update', $bill->id), $payload)->assertSessionHasErrors($errors);

        $this->assertSame(1, ChevronBill::count());
        $this->assertEquals(100, $bill->fresh()->sub_total);
    }

    public function test_a_normal_branch_cannot_bill_another_branchs_job(): void
    {
        $this->portJob(20);
        $store = route('chevron.cnf.bills.store');

        $this->asChevron()->get(route('chevron.cnf.bills.create'))->assertOk()->assertSee('No job found in this branch.');
        $this->asChevron()->post($store, ['job_id' => 20] + $this->payload(500))
            ->assertSessionHasErrors(['job_id' => 'This job belongs to another branch. Only the main branch can bill it.']);
        // A bill needs a job.
        $this->asChevron()->post($store, ['job_id' => null] + $this->payload(500))
            ->assertSessionHasErrors('job_id');

        $this->assertSame(0, ChevronBill::count());
    }

    public function test_the_main_branch_bills_another_branchs_job_under_its_own_name(): void
    {
        $this->portJob(20);
        $this->office->update(['is_main' => true]);

        $this->asChevron()->get(route('chevron.cnf.bills.create'))->assertOk()->assertDontSee('No job found in this branch.');
        // The job number is the job's own, whatever the browser sends.
        $this->asChevron()->post(route('chevron.cnf.bills.store'), ['job_id' => 20, 'job_no' => 'JOB-10'] + $this->payload(500))
            ->assertSessionHasNoErrors();

        $bill = ChevronBill::sole();
        $this->assertSame([20, 'JOB-20', $this->office->id], [(int) $bill->job_id, $bill->job_no, (int) $bill->branch_id]);
    }

    public function test_a_bill_keeps_another_branchs_job_but_cannot_move_to_one(): void
    {
        $this->portJob(20);
        $this->portJob(21);
        // Made while Head Office was the main branch. It is not main now.
        $bill = $this->bill([100], ['job_id' => 20]);
        $unlinked = $this->bill([100], ['job_id' => null]);
        $update = fn (ChevronBill $saved) => route('chevron.cnf.bills.update', $saved->id);

        $this->asChevron()->put($update($bill), ['job_id' => 20] + $this->payload(200))->assertSessionHasNoErrors();
        // An old bill with no job has to be given one.
        $this->asChevron()->put($update($unlinked), ['job_id' => null] + $this->payload(200))->assertSessionHasErrors('job_id');
        $this->asChevron()->put($update($bill), ['job_id' => 21] + $this->payload(300))->assertSessionHasErrors('job_id');

        $this->assertSame([20, 'JOB-20'], [(int) $bill->fresh()->job_id, $bill->fresh()->job_no]);
        $this->assertEquals(200, $bill->fresh()->sub_total);
    }

    private function portJob(int $id): void
    {
        DB::table('chevron_jobs')->insert([
            'id'        => $id, 'job_no' => "JOB-{$id}", 'party_name' => 'ABC Traders', 'customer_id' => $this->customer->id,
            'branch_id' => $this->port->id,
        ]);
    }

    private function group(string $code): int
    {
        return AccAccount::where('code', $code)->firstOrFail()->id;
    }

    /**
     * A Head Office expense of the bill's job, posted into Work in Process unless told otherwise.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function expense(float $receiptable, float $nonReceiptable = 0, array $overrides = [], bool $posted = true): int
    {
        $number = DB::table('chevron_job_expenses')->count() + 1;
        $id = DB::table('chevron_job_expenses')->insertGetId($overrides + [
            'expense_no' => 'EXP'.str_pad((string) $number, 6, '0', STR_PAD_LEFT), 'branch_id' => $this->office->id,
            'job_id'     => 10, 'status' => 'Approved', 'created_at' => '2026-11-18 10:00:00', 'updated_at' => '2026-11-18 10:00:00',
        ]);
        foreach (['Yes' => $receiptable, 'No' => $nonReceiptable] as $flag => $amount) {
            DB::table('chevron_job_expense_items')->insert(['job_expense_id' => $id, 'receiptable' => $flag, 'approved_amount' => $amount]);
        }
        if ($posted) {
            $this->postExpenseVoucher($id);
        }

        return $id;
    }

    private function receipt(array $items, array $overrides = []): ChevronMoneyReceipt
    {
        $number = DB::table('chevron_money_receipts')->count() + 1;
        $id = DB::table('chevron_money_receipts')->insertGetId($overrides + [
            'branch_id'    => $this->office->id,
            'receipt_no'   => 'MR'.str_pad((string) $number, 6, '0', STR_PAD_LEFT),
            'receipt_date' => '2026-11-19',
            'receipt_type' => 'Advance',
            'party_id'     => $this->customer->id,
            'party_name'   => 'ABC Traders',
            'pay_type'     => 'Cash',
            'total_amount' => array_sum(array_column($items, 2)),
            'created_at'   => '2026-11-19 10:00:00',
            'updated_at'   => '2026-11-19 10:00:00',
        ]);
        foreach ($items as $item) {
            DB::table('chevron_money_receipt_items')->insert([
                'receipt_id'   => $id,
                'payment_type' => $item[0],
                'fund_id'      => $item[1],
                'amount'       => $item[2],
                'cheque_date'  => $item[3] ?? null,
                'created_at'   => '2026-11-19 10:00:00',
                'updated_at'   => '2026-11-19 10:00:00',
            ]);
        }

        return ChevronMoneyReceipt::findOrFail($id);
    }

    /**
     * The voucher the expense list posts: Work in Process debited with the expense's approved amount.
     */
    private function postExpenseVoucher(int $expenseId): void
    {
        $amount = (float) DB::table('chevron_job_expense_items')->where('job_expense_id', $expenseId)->sum('approved_amount');
        app(VoucherService::class)->create([
            'company_id'  => $this->chevron()->id, 'voucher_type' => 'journal', 'voucher_date' => '2026-11-18',
            'branch_id'   => DB::table('chevron_job_expenses')->where('id', $expenseId)->value('branch_id'),
            'source_type' => ChevronJobExpense::WIP_SOURCE, 'source_id' => $expenseId, 'is_auto' => true,
            'lines'       => [
                ['account_id' => $this->accountId($this->wipCode()), 'debit' => $amount],
                ['account_id' => $this->acc['capital']->id, 'credit' => $amount],
            ],
        ], null);
    }

    /**
     * A posted Job Cost Transfer of job 10 in the Head Office.
     */
    private function transferVoucher(string $debitCode, float $amount): void
    {
        app(VoucherService::class)->create([
            'company_id'  => $this->chevron()->id, 'voucher_type' => 'journal', 'voucher_date' => '2026-11-19',
            'branch_id'   => $this->office->id, 'source_type' => 'chevron.job_cost_transfer', 'source_id' => 10, 'is_auto' => true,
            'lines'       => [
                ['account_id' => $this->accountId($debitCode), 'debit' => $amount],
                ['account_id' => $this->accountId($this->wipCode()), 'credit' => $amount],
            ],
        ], null);
    }

    private function accountId(string $code): int
    {
        return (int) AccAccount::where('code', $code)->value('id');
    }

    /**
     * Debit minus credit of a ledger over the posted vouchers.
     */
    private function balance(string $code): float
    {
        return round((float) AccVoucherLine::where('account_id', $this->accountId($code))
            ->whereHas('voucher', fn ($voucher) => $voucher->posted())
            ->sum(DB::raw('debit - credit')), 2);
    }

    private function wipCode(): string
    {
        return $this->ledgerCode('job_cost', 'wip');
    }

    private function cossCode(): string
    {
        return $this->ledgerCode('job_cost', 'coss_receiptable');
    }

    private function cossNonCode(): string
    {
        return $this->ledgerCode('job_cost', 'coss_non_receiptable');
    }

    public function test_the_view_and_edit_pages_have_the_header_bar_of_the_job_pages(): void
    {
        $bill = $this->bill([100]);

        $this->asChevron()->get(route('chevron.cnf.bills.show', $bill->id))->assertOk()
            ->assertSeeInOrder(['class="page-hdr"', 'Bill &mdash;', $bill->bill_no, 'Back'], false);
        $this->asChevron()->get(route('chevron.cnf.bills.edit', $bill->id))->assertOk()
            ->assertSeeInOrder(['class="page-hdr"', 'Edit Bill &mdash;', $bill->bill_no, 'Change No', 'Back to List'], false)
            ->assertSee('name="number" value="'.$bill->bill_no.'"', false);
    }

    /**
     * A saved Head Office bill of the customer's job.
     *
     * @param  list<float|int>  $rows  charge row amounts
     * @param  array<string, mixed>  $overrides
     */
    private function bill(array $rows, array $overrides = []): ChevronBill
    {
        $subTotal = array_sum($rows);
        $total = $subTotal + ($overrides['commission_amount'] ?? 0);

        $bill = ChevronBill::create($overrides + [
            'bill_no'               => 'BIL'.str_pad((string) (ChevronBill::count() + 1), 6, '0', STR_PAD_LEFT),
            'branch_id'             => $this->office->id, 'bill_type' => 'C&F', 'bill_date' => '2026-11-19',
            'job_id'                => 10, 'customer_id' => $this->customer->id,
            'sub_total'             => $subTotal, 'commission_amount' => 0, 'total_payable' => $total, 'net_payable' => $total,
            'less_customs_duty_tax' => 0, 'income_tax_cnf_com' => 0, 'advance_amount' => 0,
            'due_amount'            => $total - ($overrides['advance_amount'] ?? 0), 'received_amount' => 0, 'status' => 'Active',
        ]);
        foreach ($rows as $amount) {
            $bill->items()->create(['amount' => $amount]);
        }

        return $bill->fresh();
    }

    /**
     * A bill as it was before its job number and party columns were dropped (context/plans/043), for the migration
     * that read them.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function legacyBill(array $overrides = []): ChevronBill
    {
        if (! Schema::hasColumn('chevron_bills', 'job_no')) {
            Schema::table('chevron_bills', function (Blueprint $table) {
                $table->string('job_no')->nullable();
                $table->string('party_name')->nullable();
            });
        }

        $old = $overrides + ['job_no' => 'JOB-10', 'party_name' => 'ABC Traders'];
        $bill = $this->bill([100], Arr::except($overrides, ['job_no', 'party_name']));
        DB::table('chevron_bills')->where('id', $bill->id)->update(Arr::only($old, ['job_no', 'party_name']));

        return $bill->fresh();
    }

    /**
     * The bill form with one charge row.
     *
     * @return array<string, mixed>
     */
    private function payload(int $amount): array
    {
        return [
            'bill_date'     => '2026-11-19', 'job_id' => 10, 'bill_type' => 'C&F',
            'commission_on' => 'MINIMUM', 'commission_amount' => 0, 'advance_amount' => 0,
            'rows'          => [['expense_category_id' => 1, 'expense_head_id' => '', 'rate' => '', 'qty' => '', 'amount' => $amount, 'note' => '']],
        ];
    }

    /**
     * @param  list<string>  $permissions
     */
    private function asChevron(array $permissions = self::PERMISSIONS): static
    {
        return $this->actingAs($this->userWith($permissions))->withSession([
            'active_company_id'   => $this->chevron()->id,
            'active_company_slug' => 'chevron-lines',
            'active_company_name' => 'Chevron Lines',
            'active_company_type' => 'cnf',
            'active_branch_id'    => $this->office->id,
        ]);
    }

    /**
     * @param  list<string>  $permissions
     */
    private function previewVoucher(ChevronBill $bill, array $permissions = self::PERMISSIONS): TestResponse
    {
        return $this->asChevron($permissions)->getJson(route('chevron.cnf.bills.voucher.preview', $bill->id));
    }

    /**
     * @param  list<string>  $permissions
     */
    private function postVoucher(ChevronBill $bill, array $permissions = self::PERMISSIONS): TestResponse
    {
        return $this->asChevron($permissions)->postJson(route('chevron.cnf.bills.voucher.store', $bill->id));
    }

    /**
     * @param  list<string>  $permissions
     * @param  array<string, mixed>  $query
     * @return list<array<string, mixed>>
     */
    private function listRows(array $permissions = self::PERMISSIONS, array $query = []): array
    {
        return $this->asChevron($permissions)
            ->get(route('chevron.cnf.bills.index', $query + ['draw' => 1, 'start' => 0, 'length' => 50]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json('data');
    }

    /**
     * The list's AJAX answer, asked the way the table asks it.
     *
     * @param  array<string, string>  $filters  column name => column search value
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function listResponse(array $filters = [], ?string $sort = null, string $direction = 'asc', array $query = []): array
    {
        $names = ['voucher', 'bill_no', 'job_no', 'party_name', 'net_payable', 'due_amount'];
        $amounts = ['net_payable', 'due_amount'];
        $columns = array_map(fn (string $name) => [
            'data'      => $name, 'name' => $name, 'searchable' => in_array($name, $amounts, true) ? 'false' : 'true',
            'orderable' => 'true', 'search' => ['value' => $filters[$name] ?? ''],
        ], $names);
        $order = $sort === null ? [] : ['order' => [['column' => array_search($sort, $names, true), 'dir' => $direction]]];

        return $this->asChevron()
            ->get(route('chevron.cnf.bills.index', $query + $order + ['draw' => 1, 'start' => 0, 'length' => 50, 'columns' => $columns]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json();
    }

    /**
     * @return list<array{string, float, float}> code, debit, credit of the posted voucher
     */
    private function postedLines(): array
    {
        return AccVoucher::posted()->where('source_type', ChevronBill::ACCOUNTING_SOURCE)->firstOrFail()
            ->lines()->with('account')->get()
            ->map(fn ($line) => [$line->account->code, (float) $line->debit, (float) $line->credit])
            ->all();
    }

    private function receivableCode(): string
    {
        return $this->ledgerCode('customer', 'receivable');
    }

    private function advanceCode(): string
    {
        return $this->ledgerCode('customer', 'advance');
    }

    private function salesCode(): string
    {
        return $this->ledgerCode('job_cost', 'sales') ?? $this->acc['sales']->code;
    }

    private function parkingCode(ChevronBranch $branch): string
    {
        return AccPartyLedger::with('account')->where(['party_type' => 'branch', 'party_id' => $branch->id, 'role' => 'parking'])->firstOrFail()->account->code;
    }

    private function ledgerCode(string $partyType, string $role): ?string
    {
        return AccPartyLedger::with('account')->where('party_type', $partyType)->where('role', $role)->orderBy('id')->first()?->account->code;
    }

    private function billTables(): void
    {
        Schema::create('chevron_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('job_no')->nullable();
            $table->string('party_name')->nullable();
            $table->string('party_address')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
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
        Schema::create('chevron_expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_bill')->default(true);
        });
        Schema::create('chevron_expense_heads', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('expense_category_id')->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->boolean('is_bill')->default(true);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_customs_duty')->default(false);
            $table->boolean('is_less_e_payment')->default(false);
        });
        Schema::create('chevron_bills', function (Blueprint $table) {
            $table->decimal('vat_rate', 5, 2)->nullable();
            $table->decimal('vat_amount', 15, 2)->default(0);
            $table->id();
            $table->decimal('round_off', 15, 2)->nullable();
            $table->unsignedInteger('bill_serial')->nullable();
            $table->unsignedBigInteger('serial_branch_id')->nullable();
            $table->unsignedInteger('bill_year')->nullable();
            $table->string('bill_suffix', 8)->default('');
            $table->string('statement_bill_no')->nullable();
            foreach ([
                'bill_no', 'bill_type', 'bill_date', 'delivery_date', 'goods_description',
                'mate_code', 'po_no', 'quantity', 'quantity_unit', 'quantity_remark', 'gross_weight', 'gross_weight_unit', 'lc_no',
                'lc_ref', 'be_no', 'be_date', 'invoice_no', 'invoice_ref', 'invoice_date', 'bl_no', 'bl_ref', 'bl_date', 'opc_iv_bc_ic', 'hs_code',
                'currency_type', 'remarks', 'commission_on', 'billing_case', 'status',
            ] as $column) {
                $table->string($column)->nullable();
            }
            foreach ([
                'assessable_value', 'invoice_value_bdt', 'invoice_value', 'currency_rate', 'sub_total', 'commission_rate',
                'commission_amount', 'total_payable', 'less_customs_duty_tax', 'income_tax_cnf_com', 'net_payable',
                'advance_amount', 'due_amount', 'received_amount',
            ] as $column) {
                $table->decimal($column, 15, 2)->nullable()->default(0);
            }
            $table->unsignedBigInteger('job_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->timestamps();
        });
        Schema::create('chevron_bill_items', function (Blueprint $table) {
            $table->boolean('apply_vat')->default(false);
            $table->string('receiptable', 3)->nullable();
            $table->id();
            $table->unsignedBigInteger('bill_id');
            $table->unsignedBigInteger('expense_category_id')->nullable();
            $table->unsignedBigInteger('expense_head_id')->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->string('note')->nullable();
            $table->decimal('rate', 15, 2)->nullable();
            $table->decimal('qty', 15, 3)->nullable();
            $table->timestamps();
        });
        Schema::create('chevron_money_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('receipt_no')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->date('receipt_date')->nullable();
            $table->string('receipt_type', 10)->nullable();
            $table->unsignedBigInteger('party_id')->nullable();
            $table->string('party_name')->nullable();
            $table->string('pay_type')->nullable();
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->timestamps();
        });
        Schema::create('chevron_money_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receipt_id');
            $table->string('payment_type', 50);
            $table->unsignedBigInteger('fund_id')->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->date('cheque_date')->nullable();
            $table->timestamps();
        });
        Schema::create('chevron_money_receipt_allocations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receipt_id');
            $table->unsignedBigInteger('bill_id')->nullable();
            $table->unsignedBigInteger('job_id')->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->timestamps();
        });

        (require database_path('migrations/2026_12_24_000001_add_collection_columns_to_chevron_money_receipts_and_bills.php'))->up();

        DB::table('chevron_expense_categories')->insert(['id' => 1, 'name' => 'Charges']);
    }
}
