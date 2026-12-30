<?php

namespace Tests\Feature\Accounting;

use App\Models\Accounting\AccVoucher;
use App\Models\Chevron\ChevronBill;
use App\Models\Company;
use App\Services\Accounting\ReportService;
use App\Services\Accounting\VoucherService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class VoucherAndReportTest extends AccountingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('chevron_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('job_no');
            $table->timestamps();
        });
        Schema::create('chevron_bills', function (Blueprint $table) {
            $table->id();
            $table->string('bill_no');
            $table->unsignedBigInteger('job_id')->nullable();
            $table->timestamps();
        });
        Schema::create('chevron_job_expenses', function (Blueprint $table) {
            $table->id();
            $table->string('expense_no');
            $table->unsignedBigInteger('job_id')->nullable();
            $table->string('job_no')->nullable();
            $table->timestamps();
        });
    }

    private function voucher(string $type, string $date, array $lines, ?int $companyId = null): AccVoucher
    {
        return app(VoucherService::class)->create([
            'company_id' => $companyId ?? $this->freights->id, 'voucher_type' => $type, 'voucher_date' => $date,
            'narration'  => 'Test', 'lines' => $lines,
        ], null);
    }

    private function line(string $account, float $debit, float $credit, array $extra = []): array
    {
        return ['account_id' => $this->acc[$account]->id, 'debit' => $debit, 'credit' => $credit] + $extra;
    }

    /** Opening capital, a sale with VAT, a receipt and an expense. */
    private function sampleBooks(): void
    {
        $this->voucher('journal', '2026-09-30', [$this->line('bank', 100000, 0), $this->line('capital', 0, 100000)]);
        $this->voucher('journal', '2026-10-05', [
            $this->line('ar', 52500, 0, ['party_type' => 'customer', 'party_id' => 7, 'party_name' => 'ABC Garments']),
            $this->line('sales', 0, 50000), $this->line('vat', 0, 2500),
        ]);
        $this->voucher('receipt', '2026-10-09', [
            $this->line('bank', 52500, 0),
            $this->line('ar', 0, 52500, ['party_type' => 'customer', 'party_id' => 7, 'party_name' => 'ABC Garments']),
        ]);
        $this->voucher('payment', '2026-10-15', [$this->line('rent', 20000, 0), $this->line('bank', 0, 20000)]);
    }

    public function test_voucher_validation_rules(): void
    {
        $cases = [
            'unbalanced'    => [$this->line('bank', 100, 0), $this->line('capital', 0, 90)],
            'single line'   => [$this->line('bank', 100, 0)],
            'both sides'    => [['account_id' => $this->acc['bank']->id, 'debit' => 100, 'credit' => 100], $this->line('capital', 0, 100)],
            'group account' => [['account_id' => $this->acc['bank']->parent_id, 'debit' => 100, 'credit' => 0], $this->line('capital', 0, 100)],
        ];

        foreach ($cases as $name => $lines) {
            try {
                $this->voucher('journal', '2026-10-01', $lines);
                $this->fail("{$name} should be rejected");
            } catch (ValidationException) {
                $this->assertTrue(true);
            }
        }
        $this->assertSame(0, AccVoucher::count());
    }

    public function test_numbering_is_per_company_type_and_year(): void
    {
        $chevronId = Company::where('slug', 'chevron-lines')->value('id');
        $lines = [$this->line('bank', 100, 0), $this->line('capital', 0, 100)];

        $this->assertSame('JV-2026-00001', $this->voucher('journal', '2026-10-01', $lines)->voucher_no);
        $this->assertSame('JV-2026-00002', $this->voucher('journal', '2026-10-02', $lines)->voucher_no);
        $this->assertSame('PV-2026-00001', $this->voucher('payment', '2026-10-02', $lines)->voucher_no);
        $this->assertSame('JV-2027-00001', $this->voucher('journal', '2027-01-02', $lines)->voucher_no);
        $this->assertSame('JV-2026-00001', $this->voucher('journal', '2026-10-02', $lines, $chevronId)->voucher_no);
    }

    public function test_ledger_running_balance_and_cancelled_vouchers_are_excluded(): void
    {
        $this->sampleBooks();
        $cancelled = $this->voucher('payment', '2026-10-20', [$this->line('rent', 999, 0), $this->line('bank', 0, 999)]);
        app(VoucherService::class)->cancel($cancelled, 'Wrong amount', null);

        $ledger = app(ReportService::class)->ledger($this->acc['bank'], $this->freights->id, '2026-10-01', '2026-10-31');

        $this->assertSame(100000.0, $ledger['opening']);
        $this->assertCount(2, $ledger['rows']);
        $this->assertSame(152500.0, $ledger['rows'][0]['balance']);
        $this->assertSame('Accounts Receivable', $ledger['rows'][0]['particulars']);
        $this->assertSame(132500.0, $ledger['closing']);
    }

    public function test_ledger_summarises_the_entries_that_the_period_leaves_out(): void
    {
        $this->sampleBooks();
        $cancelled = $this->voucher('payment', '2026-10-20', [$this->line('rent', 999, 0), $this->line('bank', 0, 999)]);
        app(VoucherService::class)->cancel($cancelled, 'Wrong amount', null);
        $chevronId = Company::where('slug', 'chevron-lines')->value('id');
        $reports = app(ReportService::class);

        $outside = $reports->outsidePeriod($this->acc['bank'], $this->freights->id, '2026-10-06', '2026-10-12');

        $this->assertSame(['count' => 1, 'first' => '2026-09-30', 'last' => '2026-09-30'], $outside['before']);
        $this->assertSame(['count' => 1, 'first' => '2026-10-15', 'last' => '2026-10-15'], $outside['after']);
        $this->assertSame(['count' => 0, 'first' => null, 'last' => null], $reports->outsidePeriod($this->acc['bank'], $chevronId, '2026-10-06', '2026-10-12')['before']);
        $this->assertSame(2, $reports->outsidePeriod($this->acc['ar'], null, '2026-10-12', '2026-10-31', 'customer', 7)['before']['count']);
        $this->assertSame(0, $reports->outsidePeriod($this->acc['ar'], null, '2026-10-12', '2026-10-31', 'customer', 8)['before']['count']);
    }

    public function test_ledger_page_points_to_the_entries_outside_the_period(): void
    {
        $this->sampleBooks();
        $user = $this->superUser();
        $filters = ['company_id' => $this->freights->id, 'account_id' => $this->acc['bank']->id];
        $url = fn (string $from, string $to) => route('admin.accounting.reports.ledger', $filters + ['from' => $from, 'to' => $to]);
        $link = fn (string $from, string $to) => 'href="'.e($url($from, $to)).'"';

        $this->actingAs($user)->get($url('2026-11-01', '2026-11-25'))->assertOk()
            ->assertSee('0102020001 – MBL Tejgaon (Cash At Bank)')
            ->assertSee('No entries in this period.')
            ->assertSee('Before 01-11-2026:')
            ->assertSee('3 entries')
            ->assertSee($link('2026-09-30', '2026-11-25'), false);

        $this->actingAs($user)->get($url('2026-09-01', '2026-10-06'))->assertOk()
            ->assertSee('After 06-10-2026:')
            ->assertSee('not listed and not in any balance')
            ->assertSee($link('2026-09-01', '2026-10-15'), false);

        $this->actingAs($user)->get($url('2026-09-01', '2026-10-31'))->assertOk()
            ->assertDontSee('Show all entries')
            ->assertDontSee('No entries in this period.');
    }

    public function test_entries_lists_voucher_by_voucher_in_date_order_with_total_debit_and_credit(): void
    {
        $this->sampleBooks();
        // Entered last but dated first, so date order must beat entry order.
        $this->voucher('journal', '2026-10-07', [$this->line('rent', 10, 0), $this->line('capital', 0, 10)]);
        $cancelled = $this->voucher('payment', '2026-10-20', [$this->line('rent', 999, 0), $this->line('bank', 0, 999)]);
        app(VoucherService::class)->cancel($cancelled, 'Wrong amount', null);
        $reports = app(ReportService::class);
        $figures = fn (array $entries) => array_map(
            fn (array $row) => [$row['code'], $row['voucher_no'], $row['debit'], $row['credit']], $entries['rows']);

        $entries = $reports->entries($this->freights->id, '2026-10-06', '2026-10-31');

        $this->assertSame([
            ['0502030042', 'JV-2026-00003', 10.0, 0.0],
            ['0303020001', 'JV-2026-00003', 0.0, 10.0],
            ['0102020001', 'RV-2026-00001', 52500.0, 0.0],
            ['0102040000', 'RV-2026-00001', 0.0, 52500.0],
            ['0502030042', 'PV-2026-00001', 20000.0, 0.0],
            ['0102020001', 'PV-2026-00001', 0.0, 20000.0],
        ], $figures($entries));
        $this->assertSame(72510.0, $entries['total_debit']);
        $this->assertSame(72510.0, $entries['total_credit']);
        $this->assertSame(
            ['receipt', 'MBL Tejgaon', null, null, 'Accounts Receivable'],
            [$entries['rows'][2]['voucher_type'], $entries['rows'][2]['account'], $entries['rows'][2]['job_no'],
                $entries['rows'][2]['source_no'], $entries['rows'][2]['particulars']],
        );
        $this->assertSame('010202', $entries['rows'][2]['parent_code']);
        $this->assertSame('Cash At Bank', $entries['rows'][2]['parent_name']);
        $this->assertNull($entries['rows'][2]['source_type']);
        $this->assertArrayNotHasKey('narration', $entries['rows'][2]);

        $customer = $reports->entries(null, '2026-10-01', '2026-10-31', 'customer', 7);
        $this->assertSame(['0102040000', '0102040000'], array_column($customer['rows'], 'code'));
        $this->assertSame([], $reports->entries($this->freights->id, '2026-11-01', '2026-11-25')['rows']);
        $this->assertSame(5, $reports->outsidePeriod(null, $this->freights->id, '2026-10-06', '2026-10-31')['before']['count']);
    }

    public function test_entries_expose_parent_account_and_source_job_number(): void
    {
        $jobId = DB::table('chevron_jobs')->insertGetId(['job_no' => 'JOB-101']);
        $billId = DB::table('chevron_bills')->insertGetId([
            'bill_no'    => 'BIL-0001', 'job_id' => $jobId,
            'created_at' => '2026-10-16 10:00:00', 'updated_at' => '2026-10-16 10:00:00',
        ]);
        $voucher = app(VoucherService::class)->create([
            'company_id'    => $this->freights->id, 'voucher_type' => 'journal', 'voucher_date' => '2026-10-16',
            'narration'     => 'Test', 'source_type' => ChevronBill::ACCOUNTING_SOURCE, 'source_id' => $billId,
            'source_doc_no' => 'BIL-0001',
            'lines'         => [$this->line('bank', 100, 0), $this->line('capital', 0, 100)],
        ], null);

        $rows = app(ReportService::class)->entries($this->freights->id, '2026-10-01', '2026-10-31')['rows'];
        $row = collect($rows)->firstWhere('voucher_id', $voucher->id);

        $this->assertSame('JOB-101', $row['job_no']);
        $this->assertSame('BIL-0001', $row['source_no']);
        $this->assertSame(ChevronBill::ACCOUNTING_SOURCE, $row['source_type']);
        $this->assertSame('010202', $row['parent_code']);
        $this->assertSame('Cash At Bank', $row['parent_name']);
    }

    public function test_ledger_page_without_an_account_shows_one_list_with_totals_only(): void
    {
        $this->travelTo('2026-11-25 12:00:00');
        $this->sampleBooks();
        $user = $this->superUser();
        $url = fn (array $params) => route('admin.accounting.reports.ledger', $params);
        $company = ['company_id' => $this->freights->id];
        $period = $company + ['from' => '2026-10-01', 'to' => '2026-10-31'];
        $drillDown = $company + ['account_id' => $this->acc['bank']->id, 'from' => '2026-10-01', 'to' => '2026-10-31'];

        // From and To default to today.
        $this->actingAs($user)->get($url([]))->assertOk()
            ->assertSee('Ledger — All accounts')
            ->assertSee('name="from" id="from" class="form-control form-control-sm" value="2026-11-25"', false)
            ->assertSee('name="to" id="to" class="form-control form-control-sm" value="2026-11-25"', false);

        $this->actingAs($user)->get($url($period))->assertOk()
            ->assertSeeInOrder(['>SL</th>', '>Date</th>', '>Job No</th>', '>Source No</th>', '>Type</th>', '>Parent Code</th>',
                '>Parent Name</th>', '>Code</th>', '>Account</th>', '>Particulars</th>', '>Debit</th>', '>Credit</th>',
                '>Action</th>'], false)
            ->assertSeeInOrder([
                '0102040000', '0401010001', '0201070001', // JV of 05-10
                '0102020001', '0102040000',               // RV of 09-10
                '0502030042', '0102020001',               // PV of 15-10
                'Total', '125,000.00',
            ])
            ->assertSee('aria-label="View voucher RV-2026-00001"', false)
            ->assertSee('<td class="text-nowrap">Cash At Bank</td>', false)
            ->assertSee('<td class="text-nowrap">MBL Tejgaon</td>', false)
            ->assertSee('class="text-center no-print"', false)
            ->assertSee('<td colspan="10">Total</td>', false)
            ->assertDontSee('href="'.e($url($drillDown)).'"', false)
            ->assertDontSee('Opening balance')
            ->assertDontSee('Closing balance')
            ->assertDontSee('>Balance</th>', false)
            ->assertDontSee('>Party</th>', false)
            ->assertDontSee('>Narration</th>', false)
            ->assertDontSee('Show all entries');

        // A chosen account keeps its statement with balances.
        $this->actingAs($user)->get($url($drillDown))->assertOk()
            ->assertSee('Opening balance')
            ->assertSee('132,500.00 Dr');

        $this->actingAs($user)->get($url($period + ['party_type' => 'customer', 'party_id' => 7]))->assertOk()
            ->assertSee('<option value="7" selected>ABC Garments</option>', false)
            // The bank has no row of its own under a party filter; it only shows as the other side of the party's row.
            ->assertDontSee('<td class="text-nowrap">MBL Tejgaon</td>', false)
            ->assertSee('<div class="side-ledger">0102020001 – MBL Tejgaon</div>', false);

        $this->actingAs($user)->get($url(['company_id' => $this->freights->id, 'from' => '2026-11-01', 'to' => '2026-11-25']))->assertOk()
            ->assertSee('No entries in this period.')
            ->assertSee('not listed')
            ->assertDontSee('<td colspan="10">Total</td>', false)
            ->assertSee('href="'.e($url(['company_id' => $this->freights->id, 'from' => '2026-09-30', 'to' => '2026-11-25'])).'"', false);
    }

    public function test_report_account_picker_names_the_group_and_lists_inactive_ledgers(): void
    {
        $user = $this->superUser();
        $this->acc['rent']->update(['is_active' => false]);
        $search = fn (array $params) => $this->actingAs($user)
            ->getJson(route('admin.accounting.accounts.ledgers', $params))->assertOk();

        $search(['q' => 'Office Rent'])->assertJsonCount(0, 'results');
        $search(['q' => 'Office Rent', 'report' => 1])
            ->assertJsonPath('results.0.text', '0502030042 – Office Rent (Administrative Expenses) [inactive]');
        $search(['q' => 'MBL'])->assertJsonPath('results.0.text', '0102020001 – MBL Tejgaon');
    }

    public function test_party_ledger_filters_by_customer(): void
    {
        $this->sampleBooks();
        $this->voucher('journal', '2026-10-06', [
            $this->line('ar', 1000, 0, ['party_type' => 'customer', 'party_id' => 8, 'party_name' => 'XYZ Textiles']),
            $this->line('sales', 0, 1000),
        ]);

        $ledger = app(ReportService::class)->ledger($this->acc['ar'], null, '2026-10-01', '2026-10-31', 'customer', 8);

        $this->assertCount(1, $ledger['rows']);
        $this->assertSame(1000.0, $ledger['closing']);
    }

    public function test_trial_balance_profit_loss_and_balance_sheet_agree(): void
    {
        $this->sampleBooks();
        $reports = app(ReportService::class);

        $tb = $reports->trialBalance($this->freights->id, '2026-10-01', '2026-10-31');
        $this->assertSame($tb['totals']['closing_dr'], $tb['totals']['closing_cr']);
        $this->assertSame(100000.0, $tb['totals']['opening_dr']);

        $level1 = collect($reports->trialBalance($this->freights->id, '2026-10-01', '2026-10-31', 1)['rows'])->keyBy('code');
        $this->assertSame(132500.0, $level1['01']['closing']);

        $pl = $reports->profitLoss($this->freights->id, '2026-10-01', '2026-10-31');
        $this->assertSame(50000.0, $pl['income']['total']);
        $this->assertSame(20000.0, $pl['expense']['total']);
        $this->assertSame(30000.0, $pl['net_profit']);
        $this->assertSame('Indirect Expenses', $pl['expense']['groups'][0]['name']);

        $bs = $reports->balanceSheet($this->freights->id, '2026-10-31');
        $this->assertSame(132500.0, $bs['total_assets']);
        $this->assertSame(30000.0, $bs['profit']);
        $this->assertSame(0.0, $bs['difference']);

        $this->assertSame(0.0, $reports->balanceSheet(Company::where('slug', 'chevron-lines')->value('id'), '2026-10-31')['total_assets']);
    }

    public function test_cash_book_and_day_book(): void
    {
        $this->sampleBooks();
        $reports = app(ReportService::class);

        $books = $reports->cashBook(null, '2026-10-01', '2026-10-31');
        $this->assertCount(1, $books);
        $this->assertSame('0102020001', $books[0]['account']->code);
        $this->assertSame(52500.0, $books[0]['total_debit']);
        $this->assertSame(20000.0, $books[0]['total_credit']);

        $this->assertCount(3, $reports->dayBook($this->freights->id, '2026-10-01', '2026-10-31'));
        $this->assertCount(1, $reports->dayBook($this->freights->id, '2026-10-01', '2026-10-31', 'payment'));
    }

    public function test_manual_voucher_http_create_edit_cancel_and_auto_voucher_is_not_editable(): void
    {
        $user = $this->superUser();

        $response = $this->actingAs($user)->postJson(route('admin.accounting.vouchers.store'), [
            'company_id' => $this->freights->id, 'voucher_type' => 'payment', 'voucher_date' => '2026-10-15', 'narration' => 'Rent',
            'lines'      => [$this->line('rent', 20000, 0), $this->line('bank', 0, 20000)],
        ])->assertOk();
        $voucher = AccVoucher::first();
        $response->assertJsonPath('redirect', route('admin.accounting.vouchers.show', $voucher));
        $this->assertSame($user->id, $voucher->created_by);

        $this->actingAs($user)->putJson(route('admin.accounting.vouchers.update', $voucher), [
            'company_id' => $this->freights->id, 'voucher_type' => 'payment', 'voucher_date' => '2026-10-16', 'narration' => 'Rent Oct',
            'lines'      => [$this->line('rent', 25000, 0), $this->line('cash', 0, 25000)],
        ])->assertOk();
        $voucher->refresh();
        $this->assertSame('PV-2026-00001', $voucher->voucher_no);
        $this->assertSame('25000.00', $voucher->total_amount);
        $this->assertSame($this->acc['cash']->id, $voucher->lines()->get()[1]->account_id);

        $this->actingAs($user)->postJson(route('admin.accounting.vouchers.cancel', $voucher), ['reason' => 'Duplicate'])->assertOk();
        $this->assertSame('cancelled', $voucher->fresh()->status);
        $this->actingAs($user)->postJson(route('admin.accounting.vouchers.cancel', $voucher), ['reason' => 'Again'])->assertStatus(422);

        $auto = $this->voucher('journal', '2026-10-01', [$this->line('bank', 100, 0), $this->line('capital', 0, 100)]);
        $auto->update(['is_auto' => true]);
        $this->actingAs($user)->putJson(route('admin.accounting.vouchers.update', $auto), [
            'company_id' => $this->freights->id, 'voucher_type' => 'journal', 'voucher_date' => '2026-10-01',
            'lines'      => [$this->line('bank', 200, 0), $this->line('capital', 0, 200)],
        ])->assertStatus(422);
    }

    public function test_report_and_voucher_pages_render(): void
    {
        $this->sampleBooks();
        $user = $this->superUser();
        $period = ['company_id' => $this->freights->id, 'from' => '2026-10-01', 'to' => '2026-10-31'];

        $this->actingAs($user)->get(route('admin.accounting.reports.ledger', $period + ['account_id' => $this->acc['bank']->id]))
            ->assertOk()->assertSee('132,500.00 Dr');
        $this->actingAs($user)->get(route('admin.accounting.reports.trial-balance', $period))->assertOk()->assertSee('Trial Balance');
        $this->actingAs($user)->get(route('admin.accounting.reports.profit-loss', $period))->assertOk()->assertSee('Net Profit');
        $this->actingAs($user)->get(route('admin.accounting.reports.balance-sheet', ['as_on' => '2026-10-31']))->assertOk()->assertSee('132,500.00');
        $this->actingAs($user)->get(route('admin.accounting.reports.day-book', $period))->assertOk()->assertSee('JV-2026-00002');
        $this->actingAs($user)->get(route('admin.accounting.reports.cash-book', $period))->assertOk()->assertSee('MBL Tejgaon');
        $this->actingAs($user)->get(route('admin.accounting.vouchers.show', AccVoucher::first()))
            ->assertOk()->assertSee('JV-2026-00001')
            ->assertSeeInOrder(['010202 – Cash At Bank', '0102020001'])
            ->assertSee('Source')->assertSee('Manual')->assertSee('Document')->assertSee('Job No');
        $this->actingAs($user)->get(route('admin.accounting.vouchers.create'))->assertOk();
        $this->actingAs($user)->get(route('admin.accounting.vouchers.edit', AccVoucher::first()))->assertOk()->assertSee('Edit Voucher JV-2026-00001');
        $this->actingAs($user)->get(route('admin.accounting.vouchers.index'))->assertOk();
        $this->actingAs($user)->get(route('admin.accounting.accounts.index'))->assertOk()->assertSee('Chart of Accounts');
        $this->actingAs($user)->get(route('admin.accounting.posting.index'))->assertOk()->assertSee('Load Entries');

        // A NAS Freights section only shows while it has a rule; this one leaves the bill's other parts without one.
        $this->map('freights.customer_bill', 'revenue', 'ar', 'sales');
        $this->map('freights.money_receipt', 'received', 'cash', 'ar', 'Cash');
        $this->actingAs($user)->get(route('admin.accounting.mappings.index'))->assertOk()
            ->assertSee('Local Logistics — Money Receipt')->assertSee('0102010001 – Cash In Hand')->assertSee('No rule yet');
    }

    public function test_voucher_list_shows_latest_entry_first_unless_a_column_is_sorted(): void
    {
        $user = $this->superUser();
        $lines = [$this->line('bank', 100, 0), $this->line('capital', 0, 100)];
        foreach (['2026-10-20', '2026-10-01', '2026-10-10'] as $date) {
            $this->voucher('journal', $date, $lines);
        }
        $dates = fn (array $params): array => $this->actingAs($user)
            ->getJson(route('admin.accounting.vouchers.index', $params + ['draw' => 1]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->json('data.*.voucher_date');

        $this->assertSame(['10-10-2026', '01-10-2026', '20-10-2026'], $dates([]));
        $this->assertSame(['01-10-2026', '10-10-2026', '20-10-2026'], $dates([
            'columns' => [['data' => 'voucher_date', 'name' => 'voucher_date', 'orderable' => 'true']],
            'order'   => [['column' => 0, 'dir' => 'asc']],
        ]));
    }

    public function test_mapping_rules_are_validated(): void
    {
        $user = $this->superUser();
        $rule = ['source_type' => 'freights.money_receipt', 'component' => 'received', 'match_key' => 'Cash',
            'debit_account_id' => $this->acc['cash']->id, 'credit_account_id' => $this->acc['ar']->id];

        $this->actingAs($user)->postJson(route('admin.accounting.mappings.store'), $rule)->assertOk();
        $this->actingAs($user)->postJson(route('admin.accounting.mappings.store'), $rule)->assertStatus(422)->assertJsonValidationErrors(['match_key']);
        $this->actingAs($user)->postJson(route('admin.accounting.mappings.store'), ['match_key' => 'Bitcoin'] + $rule)->assertStatus(422)->assertJsonValidationErrors(['match_key']);
        $this->actingAs($user)->postJson(route('admin.accounting.mappings.store'), ['component' => 'nope'] + $rule)->assertStatus(422)->assertJsonValidationErrors(['component']);
        $this->actingAs($user)->postJson(route('admin.accounting.mappings.store'), ['credit_account_id' => $this->acc['cash']->id] + $rule)->assertStatus(422)->assertJsonValidationErrors(['credit_account_id']);
        $this->actingAs($user)->postJson(route('admin.accounting.mappings.store'), ['debit_account_id' => $this->acc['cash']->parent_id] + $rule)->assertStatus(422)->assertJsonValidationErrors(['debit_account_id']);
    }
}
