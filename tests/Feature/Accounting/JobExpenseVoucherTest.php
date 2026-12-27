<?php

namespace Tests\Feature\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccPartyControlHead;
use App\Models\Accounting\AccPartyLedger;
use App\Models\Accounting\AccTransactionMapping;
use App\Models\Accounting\AccVoucher;
use App\Models\Chevron\ChevronBranch;
use App\Models\Chevron\ChevronJobExpense;
use App\Services\Accounting\JobCostLedgerService;
use App\Services\Accounting\PostingService;
use App\Services\Accounting\Sources\Chevron;
use App\Services\Accounting\Sources\SourceRegistry;
use App\Services\Accounting\VoucherService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;

class JobExpenseVoucherTest extends AccountingTestCase
{
    private const PERMISSIONS = [
        'cnf.job-expense.list', 'cnf.job-expense.create', 'cnf.job-expense.edit',
        'cnf.job-expense.delete', 'cnf.job-expense.post-voucher',
    ];

    private ChevronBranch $office;

    private ChevronBranch $port;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fundsTable();
        $this->expenseTables();
        $this->app->instance(SourceRegistry::class, new SourceRegistry([Chevron\JobExpenseSource::class]));

        $parent = AccAccount::where('code', '0102')->firstOrFail();
        AccAccount::create([
            'code'     => '010210', 'name' => 'Job In Work in Process', 'level' => 3, 'type' => 'asset', 'nature' => 'dr',
            'is_group' => true, 'parent_id' => $parent->id,
        ]);

        // The parking head is saved first, so each new branch gets its own parking ledger.
        AccPartyControlHead::create([
            'company_id'       => $this->chevron()->id, 'party_type' => 'branch', 'role' => AccPartyControlHead::ROLE_PARKING,
            'group_account_id' => $this->group('010210'), 'next_serial' => 1,
        ]);
        $this->office = ChevronBranch::create(['name' => 'Head Office']);
        $this->port = ChevronBranch::create(['name' => 'Chittagong']);

        app(JobCostLedgerService::class)->save($this->chevron(), [
            'wip'                  => ['group_account_id' => $this->group('010210')],
            'coss_receiptable'     => ['group_account_id' => $this->group('050203')],
            'coss_non_receiptable' => ['group_account_id' => $this->group('050203')],
        ], null);
    }

    public function test_preview_shows_the_work_in_process_debit_and_the_branch_parking_credit_without_creating_anything(): void
    {
        $expense = $this->expense([[3000, 3000, 'Yes'], [2500, 2000, 'No'], [100, 0, 'No']]);
        $ledgers = AccAccount::count();

        $response = $this->previewVoucher($expense)->assertOk()
            ->assertJson(['problems' => [], 'doc_no' => 'EXP000001', 'notes' => ['1 row with an approved amount of 0 cannot be approved after posting.']])
            ->assertJsonPath('details.4', ['label' => 'Claimed', 'value' => '5,600.00'])
            ->assertJsonPath('details.5', ['label' => 'Approved', 'value' => '5,000.00']);

        $this->assertSame([$this->wipCode(), $this->parkingCode($this->office)], array_column($response->json('lines'), 'account_code'));
        $this->assertEquals([5000, 0], array_column($response->json('lines'), 'debit'));
        $this->assertEquals([0, 5000], array_column($response->json('lines'), 'credit'));
        $this->assertSame(0, AccVoucher::count());
        $this->assertSame($ledgers, AccAccount::count());
    }

    public function test_posting_from_the_screen_is_written_to_the_activity_log(): void
    {
        $this->postVoucher($this->expense())->assertOk();

        $activity = Activity::query()->where('log_name', 'voucher')->orderByDesc('id')->firstOrFail();
        $voucher = AccVoucher::findOrFail($activity->subject_id);
        $this->assertSame('POST', $activity->event);
        $this->assertSame("Posted voucher: {$voucher->voucher_no}", $activity->description);
        $this->assertSame('EXP000001', $activity->properties['attributes']['source_document']);
        $this->assertSame((int) $voucher->company_id, (int) $activity->company_id);
        $this->assertSame(auth()->id(), (int) $activity->causer_id);
    }

    public function test_posting_creates_a_journal_voucher_from_the_expense(): void
    {
        $expense = $this->expense();

        $this->postVoucher($expense)->assertOk()->assertJsonPath('message', 'Voucher JV-2026-00001 posted for EXP000001.');

        $voucher = AccVoucher::with('lines')->firstOrFail();
        $this->assertSame('journal', $voucher->voucher_type);
        $this->assertSame('2026-11-19', $voucher->voucher_date->toDateString());
        $this->assertSame($this->office->id, (int) $voucher->branch_id);
        $this->assertSame('chevron.job_expense_wip', $voucher->source_type);
        $this->assertSame("chevron.job_expense_wip:{$expense->id}", $voucher->source_ref);
        $this->assertSame($expense->id, (int) $voucher->source_id);
        $this->assertSame('EXP000001', $voucher->source_doc_no);
        $this->assertSame('Job expense EXP000001 — job JOB-10 — Lutfur Rahman', $voucher->narration);
        $this->assertEquals(5000, $voucher->total_amount);
        $this->assertTrue($voucher->lines->every(fn ($line) => $line->party_type === null && $line->party_id === null));
        $this->assertSame([$this->wipCode() => [5000.0, 0.0], $this->parkingCode($this->office) => [0.0, 5000.0]], $this->postedAmounts());
        $this->assertFalse($expense->fresh()->isEditable());
    }

    public function test_each_branch_credits_its_own_parking_ledger(): void
    {
        $expense = $this->expense([[700, 700, 'Yes']], ['branch_id' => $this->port->id]);

        $this->postVoucher($expense, branch: $this->port)->assertOk();

        $this->assertNotSame($this->parkingCode($this->office), $this->parkingCode($this->port));
        $this->assertSame([$this->wipCode() => [700.0, 0.0], $this->parkingCode($this->port) => [0.0, 700.0]], $this->postedAmounts());
    }

    public function test_posting_needs_no_posting_rule_and_ignores_one(): void
    {
        $this->assertSame(0, AccTransactionMapping::count());
        $this->postingRule();
        $expense = $this->expense();

        $this->postVoucher($expense)->assertOk();

        $this->assertSame([$this->wipCode(), $this->parkingCode($this->office)], array_keys($this->postedAmounts()));
    }

    public function test_the_amount_comes_from_the_rows_not_the_header(): void
    {
        $expense = $this->expense([[400, 400, 'Yes']], ['total_approved_amount' => 999999]);

        $this->postVoucher($expense)->assertOk();

        $this->assertEquals(400, AccVoucher::firstOrFail()->total_amount);
    }

    public function test_an_expense_that_cannot_be_posted_is_refused(): void
    {
        $cases = [
            'Only Approved expenses can be posted.'                              => $this->expense([[100, 100, 'Yes']], ['status' => 'Draft', 'expense_no' => 'EXP000001']),
            'This expense has no approved amount to post.'                       => $this->expense([[100, 0, 'Yes']], ['status' => 'Approved', 'expense_no' => 'EXP000002']),
            'Row 1: the approved amount is negative. Correct it before posting.' => $this->expense([[0, -50, 'No'], [100, 100, 'Yes']], ['expense_no' => 'EXP000003']),
        ];

        foreach ($cases as $message => $expense) {
            $this->postVoucher($expense)->assertUnprocessable()->assertJsonPath('message', $message);
        }

        $this->assertSame(0, AccVoucher::count());
    }

    public function test_a_missing_work_in_process_ledger_blocks_posting_and_creates_nothing(): void
    {
        AccPartyLedger::where('party_type', 'job_cost')->where('role', 'wip')->delete();
        $expense = $this->expense();
        $ledgers = AccAccount::count();

        $this->postVoucher($expense)->assertUnprocessable()->assertJsonPath(
            'message',
            'The Job In Work in Process ledger is not set up. Set it up under Transaction Mapping → Company ledger heads.',
        );

        $this->assertSame($ledgers, AccAccount::count());
        $this->assertSame(0, AccVoucher::count());
    }

    public function test_a_branch_without_a_parking_ledger_blocks_posting_and_creates_nothing(): void
    {
        AccPartyLedger::where('party_type', 'branch')->where('party_id', $this->office->id)->delete();
        $expense = $this->expense();
        $ledgers = AccAccount::count();

        $this->postVoucher($expense)->assertUnprocessable()->assertJsonPath(
            'message',
            'Branch Head Office has no Job In Work in Process Parking ledger. Set it up under Transaction Mapping → Branch parking ledger head.',
        );

        $this->assertSame($ledgers, AccAccount::count());
        $this->assertSame(0, AccVoucher::count());
    }

    public function test_an_inactive_ledger_blocks_posting(): void
    {
        AccAccount::where('code', $this->wipCode())->update(['is_active' => false]);
        $expense = $this->expense();

        $this->postVoucher($expense)->assertUnprocessable();

        $this->assertStringContainsString('is inactive', $this->previewVoucher($expense)->json('problems.0'));
        $this->assertSame(0, AccVoucher::count());
    }

    public function test_an_expense_cannot_be_posted_twice(): void
    {
        $expense = $this->expense();
        $this->postVoucher($expense)->assertOk();

        $this->postVoucher($expense)->assertUnprocessable()->assertJsonPath('message', 'This expense is already posted as JV-2026-00001.');

        $this->assertSame(1, AccVoucher::count());
    }

    public function test_cancelling_the_voucher_unlocks_the_expense_and_it_can_be_posted_again(): void
    {
        $expense = $this->expense();
        $this->postVoucher($expense)->assertOk();

        app(VoucherService::class)->cancel(AccVoucher::firstOrFail(), 'Wrong amount', null);

        $this->assertTrue($expense->fresh()->isEditable());
        $this->postVoucher($expense)->assertOk();
        $this->assertSame(1, AccVoucher::posted()->count());
        $this->assertSame(2, AccVoucher::count());
    }

    public function test_a_posted_expense_cannot_be_edited_updated_or_deleted(): void
    {
        $expense = $this->expense();
        $this->postVoucher($expense)->assertOk();
        $reason = 'Voucher JV-2026-00001 is posted. Cancel it in Accounting to change this expense.';

        $this->asChevron()->get(route('chevron.cnf.job-expenses.edit', $expense->id))->assertForbidden();
        $this->asChevron()->put(route('chevron.cnf.job-expenses.update', $expense->id), $this->payload(999))
            ->assertRedirect(route('chevron.cnf.job-expenses.show', $expense->id))
            ->assertSessionHas('error', $reason);
        $this->asChevron()->deleteJson(route('chevron.cnf.job-expenses.destroy', $expense->id))
            ->assertUnprocessable()
            ->assertJsonPath('message', $reason);

        $this->assertEquals(5000, $expense->fresh()->total_approved_amount);
        $this->assertSame(2, $expense->items()->count());
    }

    public function test_an_unposted_expense_can_still_be_deleted(): void
    {
        $expense = $this->expense();

        $this->asChevron()->deleteJson(route('chevron.cnf.job-expenses.destroy', $expense->id))->assertOk();

        $this->assertNull($expense->fresh());
    }

    public function test_a_posting_screen_voucher_locks_the_expense_and_the_list_voucher_can_still_be_posted(): void
    {
        $this->postingRule();
        $expense = $this->expense([[500, 500, 'Yes']]);

        app(PostingService::class)->post($this->chevron(), Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30'),
            'chevron.job_expense', "chevron.job_expense:{$expense->id}", null, null, null);

        $this->assertFalse($expense->fresh()->isEditable());
        $this->assertTrue($expense->fresh()->canBePosted());
        $this->postVoucher($expense)->assertOk();
        $this->assertSame(2, AccVoucher::posted()->count());
    }

    public function test_another_branchs_expense_is_not_found(): void
    {
        $expense = $this->expense([[100, 100, 'Yes']], ['branch_id' => $this->port->id]);

        $this->asChevron()->get(route('chevron.cnf.job-expenses.show', $expense->id))->assertNotFound();
        $this->asChevron()->get(route('chevron.cnf.job-expenses.edit', $expense->id))->assertNotFound();
        $this->asChevron()->put(route('chevron.cnf.job-expenses.update', $expense->id), $this->payload(999))->assertNotFound();
        $this->asChevron()->deleteJson(route('chevron.cnf.job-expenses.destroy', $expense->id))->assertNotFound();
        $this->previewVoucher($expense)->assertNotFound();
        $this->postVoucher($expense)->assertNotFound();

        $this->assertEquals(100, $expense->fresh()->total_approved_amount);
        $this->assertSame(0, AccVoucher::count());
    }

    public function test_a_bill_user_can_view_another_branchs_expense_but_not_change_it(): void
    {
        $expense = $this->expense([[100, 100, 'Yes']], ['branch_id' => $this->port->id]);
        $permissions = [...self::PERMISSIONS, 'cnf.bill.list'];
        $show = route('chevron.cnf.job-expenses.show', $expense->id);
        $voucherView = route('chevron.cnf.job-expenses.voucher.view', $expense->id);
        $edit = route('chevron.cnf.job-expenses.edit', $expense->id);

        $this->asChevron($permissions)->get($show)->assertOk()
            ->assertSee('View only: this expense belongs to the '.$this->port->name.' branch.')
            ->assertDontSee('btn-post-voucher', false)
            ->assertDontSee($edit, false);

        $this->asChevron($permissions)->get($edit)->assertNotFound();
        $this->asChevron($permissions)->put(route('chevron.cnf.job-expenses.update', $expense->id), $this->payload(999))->assertNotFound();
        $this->asChevron($permissions)->deleteJson(route('chevron.cnf.job-expenses.destroy', $expense->id))->assertNotFound();
        $this->previewVoucher($expense, $permissions)->assertNotFound();
        $this->postVoucher($expense, $permissions)->assertNotFound();
        $this->assertSame(0, AccVoucher::count());

        // Posted from its own branch, the voucher can be read from the other one.
        $this->postVoucher($expense, $permissions, $this->port)->assertOk();

        $this->asChevron($permissions)->get($show)->assertOk()
            ->assertSee('Accounting Voucher')
            ->assertSee('JV-2026-00001');
        $this->asChevron($permissions)->getJson($voucherView)->assertOk()->assertJsonPath('voucher_no', 'JV-2026-00001');

        // Without the bill list permission nothing changes: another branch's expense stays hidden.
        $this->asChevron()->get($show)->assertNotFound();
        $this->asChevron()->getJson($voucherView)->assertNotFound();
    }

    public function test_posting_needs_its_own_permission(): void
    {
        $expense = $this->expense();
        $others = array_values(array_diff(self::PERMISSIONS, ['cnf.job-expense.post-voucher']));

        $this->previewVoucher($expense, $others)->assertForbidden();
        $this->postVoucher($expense, $others)->assertForbidden();

        $this->assertSame(0, AccVoucher::count());
    }

    public function test_the_list_offers_posting_and_locks_a_posted_expense(): void
    {
        $posted = $this->expense(overrides: ['expense_no' => 'EXP000001']);
        $open = $this->expense(overrides: ['expense_no' => 'EXP000002']);
        $draft = $this->expense([[100, 0, 'Yes']], ['expense_no' => 'EXP000003', 'status' => 'Draft']);
        $this->postVoucher($posted)->assertOk();

        $rows = collect($this->listRows())->keyBy('expense_no');

        $this->assertStringContainsString('btn-post-voucher', $rows[$open->expense_no]['action']);
        $this->assertStringContainsString('Not posted', $rows[$open->expense_no]['voucher']);
        $this->assertStringContainsString('/edit', $rows[$open->expense_no]['action']);

        $this->assertStringNotContainsString('btn-post-voucher', $rows[$posted->expense_no]['action']);
        $this->assertStringContainsString('JV-2026-00001', $rows[$posted->expense_no]['voucher']);
        $this->assertStringContainsString('fa-lock', $rows[$posted->expense_no]['action']);
        $this->assertStringContainsString('fa-eye', $rows[$posted->expense_no]['action']);
        $this->assertStringNotContainsString('/edit', $rows[$posted->expense_no]['action']);
        $this->assertStringNotContainsString('btn-delete', $rows[$posted->expense_no]['action']);

        $this->assertStringNotContainsString('btn-post-voucher', $rows[$draft->expense_no]['action']);
        $this->assertStringNotContainsString('Not posted', $rows[$draft->expense_no]['voucher']);

        $without = collect($this->listRows(['cnf.job-expense.list']))->keyBy('expense_no');
        $this->assertStringNotContainsString('btn-post-voucher', $without[$open->expense_no]['action']);
    }

    public function test_the_list_totals_cover_every_matching_expense_not_only_the_page(): void
    {
        $this->expense([[3000, 3000, 'Yes']], ['expense_no' => 'EXP000001']);
        $this->expense([[500.5, 400, 'No']], ['expense_no' => 'EXP000002']);
        $this->expense([[100, 0, 'No']], ['expense_no' => 'EXP000003']);
        $totals = ['expense' => '3,600.50', 'approved' => '3,400.00'];

        foreach ([0, 2] as $start) {
            $page = $this->listResponse(query: ['start' => $start, 'length' => 1]);

            $this->assertCount(1, $page['data']);
            $this->assertSame($totals, $page['totals']);
        }
    }

    public function test_the_list_totals_follow_the_filters_and_the_branch(): void
    {
        $posted = $this->expense([[3000, 3000, 'Yes']], ['expense_no' => 'EXP000001']);
        DB::table('chevron_jobs')->insert(['id' => 20, 'job_no' => 'JOB-20', 'branch_id' => $this->office->id]);
        $this->expense([[500, 400, 'No']], ['expense_no' => 'EXP000002', 'job_id' => 20]);
        $this->expense([[100, 0, 'No']], ['expense_no' => 'EXP000003']);
        $this->expense([[9000, 9000, 'Yes']], ['expense_no' => 'EXP000004', 'branch_id' => $this->port->id]);
        $this->postVoucher($posted)->assertOk();

        $this->assertSame(['expense' => '3,600.00', 'approved' => '3,400.00'], $this->listResponse()['totals']);

        foreach ([
            'job number'     => [['job_no' => 'JOB-20'], [], '500.00', '400.00'],
            'status'         => [['status' => 'Draft'], [], '100.00', '0.00'],
            'voucher posted' => [['voucher' => 'posted'], [], '3,000.00', '3,000.00'],
            'global search'  => [[], ['search' => ['value' => 'EXP000002']], '500.00', '400.00'],
            'no match'       => [['job_no' => 'NOPE'], [], '0.00', '0.00'],
        ] as $case => [$filters, $query, $expense, $approved]) {
            $this->assertSame(
                ['expense' => $expense, 'approved' => $approved],
                $this->listResponse($filters, query: $query)['totals'],
                $case,
            );
        }
    }

    public function test_the_list_is_newest_first_and_sorts_by_the_clicked_column(): void
    {
        DB::table('employees')->insert(['id' => 6, 'code' => 'E6', 'name' => 'Abdul Karim']);
        $this->expense([[100, 100, 'Yes']], ['expense_no' => 'EXP000001', 'created_at' => '2026-11-19 10:00:00']);
        $this->expense([[200, 200, 'Yes']], ['expense_no' => 'EXP000002', 'created_at' => '2026-11-21 10:00:00']);
        // EXP000003 and EXP000004 share amount and moment, as imported rows do: the later id comes first.
        $this->expense([[300, 300, 'Yes']], ['expense_no' => 'EXP000003', 'created_at' => '2026-11-20 10:00:00', 'employee_id' => 6]);
        $this->expense([[300, 300, 'Yes']], ['expense_no' => 'EXP000004', 'created_at' => '2026-11-20 10:00:00']);

        foreach ([
            'newest first'    => [null, 'asc', [2, 4, 3, 1]],
            'amount up'       => ['total_expense_amount', 'asc', [1, 2, 4, 3]],
            'amount down'     => ['total_expense_amount', 'desc', [4, 3, 2, 1]],
            'employee A to Z' => ['employee_name', 'asc', [3, 2, 4, 1]],
            'employee Z to A' => ['employee_name', 'desc', [2, 4, 1, 3]],
        ] as $case => [$column, $direction, $numbers]) {
            $this->assertSame(
                array_map(fn (int $number) => "EXP00000{$number}", $numbers),
                array_column($this->listResponse(sort: $column, direction: $direction)['data'], 'expense_no'),
                $case,
            );
        }
    }

    public function test_the_list_and_edit_pages_render(): void
    {
        $expense = $this->expense();

        $this->asChevron()->get(route('chevron.cnf.job-expenses.index'))->assertOk()
            ->assertSee('Filter by voucher')
            ->assertSee('.btn-post-voucher', false)
            ->assertSee(['id="headTotalExpense"', 'id="headTotalApproved"', 'id="footTotalExpense"', 'id="footTotalApproved"'], false);

        $this->asChevron()->get(route('chevron.cnf.job-expenses.edit', $expense->id))->assertOk()->assertSee('EXP000001');
    }

    public function test_the_list_can_be_filtered_by_voucher_state_and_still_searched(): void
    {
        $posted = $this->expense(overrides: ['expense_no' => 'EXP000001']);
        $this->expense(overrides: ['expense_no' => 'EXP000002']);
        $this->expense([[100, 0, 'Yes']], ['expense_no' => 'EXP000003', 'status' => 'Draft']);
        $this->postVoucher($posted)->assertOk();

        $numbers = fn (string $voucher, string $global = '') => collect($this->listRows(query: [
            'search'  => ['value' => $global],
            'columns' => [
                ['data' => 'expense_no', 'name' => 'expense_no', 'searchable' => 'true', 'search' => ['value' => '']],
                ['data' => 'voucher', 'name' => 'voucher', 'searchable' => 'true', 'search' => ['value' => $voucher]],
            ],
        ]))->pluck('expense_no')->sort()->values()->all();

        $this->assertSame(['EXP000001'], $numbers('posted'));
        $this->assertSame(['EXP000002'], $numbers('unposted'));
        $this->assertSame(['EXP000001', 'EXP000002', 'EXP000003'], $numbers(''));
        $this->assertSame(['EXP000002'], $numbers('', 'EXP000002'));
    }

    public function test_the_view_page_offers_posting_and_then_shows_the_voucher_and_the_lock(): void
    {
        $expense = $this->expense();
        $url = route('chevron.cnf.job-expenses.show', $expense->id);

        $this->asChevron()->get($url)->assertOk()
            ->assertSee('Expense Lines')
            ->assertSee('Customs duty')
            ->assertSee('btn-post-voucher', false)
            ->assertDontSee('Accounting Voucher');

        $this->postVoucher($expense)->assertOk();

        $this->asChevron()->get($url)->assertOk()
            ->assertSee('Accounting Voucher')
            ->assertSee('JV-2026-00001')
            ->assertSee($this->parkingCode($this->office))
            ->assertSee('Cancel it in Accounting to change this expense.')
            ->assertDontSee('btn-post-voucher', false)
            ->assertDontSee(route('chevron.cnf.job-expenses.edit', $expense->id), false);

        $this->asChevron(['cnf.job-expense.create'])->get($url)->assertForbidden();
    }

    public function test_the_voucher_screen_names_where_the_voucher_came_from(): void
    {
        $this->postVoucher($this->expense())->assertOk();

        $this->actingAs($this->superUser())->get(route('admin.accounting.vouchers.show', AccVoucher::firstOrFail()->id))
            ->assertOk()
            ->assertSee('C&F Operation — Job Expense (Work in Process)')
            ->assertSeeInOrder(['Document', 'EXP000001', 'Job No', 'JOB-10']);
    }

    public function test_the_work_in_process_ledger_is_locked_once_an_expense_is_posted_to_it(): void
    {
        $rows = fn () => app(JobCostLedgerService::class)->rows($this->chevron());
        $this->assertFalse($rows()['wip']['locked']);

        $this->postVoucher($this->expense())->assertOk();

        $this->assertSame('Documents are posted to the saved ledger. Cancel those vouchers first.', $rows()['wip']['lock_reason']);
        $this->assertFalse($rows()['coss_receiptable']['locked']);

        app(VoucherService::class)->cancel(AccVoucher::firstOrFail(), 'Wrong ledger', null);

        $this->assertFalse($rows()['wip']['locked']);
    }

    public function test_saving_works_out_the_totals_and_status_from_the_rows(): void
    {
        $this->asChevron()->post(route('chevron.cnf.job-expenses.store'), [
            'total_expense_amount' => 1, 'total_approved_amount' => 999999,
        ] + $this->payload(750))->assertSessionHasNoErrors();

        $expense = ChevronJobExpense::firstOrFail();
        $this->assertEquals(750, $expense->total_expense_amount);
        $this->assertEquals(750, $expense->total_approved_amount);
        $this->assertSame('Approved', $expense->status);

        $this->travelTo(Carbon::parse('2026-11-25 12:00:00'));
        $this->asChevron()->put(route('chevron.cnf.job-expenses.update', $expense->id), [
            'total_approved_amount' => 999999,
        ] + $this->payload(0))->assertSessionHas('success');

        $this->assertEquals(0, $expense->fresh()->total_approved_amount);
        $this->assertSame('Draft', $expense->fresh()->status);
        $this->assertSame('2026-11-25 12:00:00', $expense->fresh()->updated_at->toDateTimeString());
    }

    public function test_the_one_amount_is_saved_as_both_the_expense_and_the_approved_amount(): void
    {
        $payload = $this->payload(750);
        unset($payload['rows'][0]['approved_amount']);

        $this->asChevron()->post(route('chevron.cnf.job-expenses.store'), $payload)->assertSessionHasNoErrors();

        $expense = ChevronJobExpense::firstOrFail();
        $this->assertSame([[750.0, 750.0]], $this->rowAmounts($expense));
        $this->assertEquals([750, 750], [$expense->total_expense_amount, $expense->total_approved_amount]);
        $this->assertSame('Approved', $expense->status);

        // An approved amount sent by the browser is ignored.
        $payload['rows'][0]['expense_amount'] = 400;
        $payload['rows'][0]['approved_amount'] = 999;
        $this->asChevron()->put(route('chevron.cnf.job-expenses.update', $expense->id), $payload)->assertSessionHasNoErrors();

        $expense = $expense->fresh();
        $this->assertSame([[400.0, 400.0]], $this->rowAmounts($expense));
        $this->assertEquals([400, 400], [$expense->total_expense_amount, $expense->total_approved_amount]);
    }

    public function test_the_form_has_one_amount_column(): void
    {
        $expense = $this->expense([[500, 500, 'Yes']]);

        foreach ([route('chevron.cnf.job-expenses.create'), route('chevron.cnf.job-expenses.edit', $expense->id)] as $url) {
            $this->asChevron()->get($url)->assertOk()
                ->assertSee('>Amount</th>', false)
                ->assertSee('Total Amount')
                ->assertDontSee('Expense Amount')
                ->assertDontSee('Approved Amount')
                ->assertDontSee('[approved_amount]', false)
                ->assertDontSee('Saving sets both');
        }
    }

    public function test_the_edit_form_shows_the_approved_amount_and_says_when_the_claim_differs(): void
    {
        $expense = $this->expense([[600, 450, 'Yes'], [300, 0, 'No']]);

        $this->asChevron()->get(route('chevron.cnf.job-expenses.edit', $expense->id))->assertOk()
            ->assertSee('name="rows[0][expense_amount]" class="form-control form-control-sm expense-amt text-end" step="0.01" min="0" value="450.00"', false)
            ->assertSee('name="rows[1][expense_amount]" class="form-control form-control-sm expense-amt text-end" step="0.01" min="0" value="300.00"', false)
            ->assertSee('Claimed 600.00, approved 450.00. Saving sets both to this amount.')
            ->assertSee('Claimed 300.00, approved 0.00. Saving sets both to this amount.');
    }

    public function test_a_refused_save_keeps_the_typed_rows(): void
    {
        $payload = $this->payload(750);
        $payload['rows'][] = ['expense_head_id' => 1, 'receiptable' => 'Maybe', 'expense_amount' => 125, 'expense_date' => '2026-11-18', 'note' => str_repeat('n', 256)];

        $this->asChevron()->from(route('chevron.cnf.job-expenses.create'))
            ->post(route('chevron.cnf.job-expenses.store'), $payload)
            ->assertSessionHasErrors(['rows.1.note', 'rows.1.receiptable']);

        $this->get(route('chevron.cnf.job-expenses.create'))->assertOk()
            ->assertSee('value="750"', false)
            ->assertSee('value="125"', false)
            ->assertSee('value="2026-11-18"', false)
            ->assertSee(str_repeat('n', 256), false)
            ->assertSee('<option value="10" selected>JOB-10</option>', false);

        $this->assertSame(0, ChevronJobExpense::count());
    }

    public function test_a_new_expense_line_without_a_date_takes_the_header_date(): void
    {
        $this->travelTo('2026-12-01');
        $payload = $this->payload(750);
        $payload['rows'][0]['expense_date'] = '';

        $this->asChevron()->from(route('chevron.cnf.job-expenses.create'))
            ->post(route('chevron.cnf.job-expenses.store'), $payload)
            ->assertSessionHasErrors('rows.0.expense_date');

        $this->get(route('chevron.cnf.job-expenses.create'))->assertOk()
            ->assertSee('name="rows[0][expense_date]" class="form-control form-control-sm item-date" value="2026-11-19" aria-label="Expense date" data-auto>', false)
            ->assertDontSee('value="2026-12-01"', false);
    }

    public function test_the_edit_form_keeps_each_saved_line_date(): void
    {
        $expense = $this->expense([[500, 500, 'Yes']], ['date' => '2026-11-25']);

        $this->asChevron()->get(route('chevron.cnf.job-expenses.edit', $expense->id))->assertOk()
            ->assertSee('id="expenseDate" class="form-control form-control-sm" value="2026-11-25"', false)
            ->assertSee('name="rows[0][expense_date]" class="form-control form-control-sm item-date" value="2026-11-19" aria-label="Expense date" >', false);
    }

    public function test_the_migration_fills_missing_approved_amounts_and_updates_the_expense(): void
    {
        $draft = $this->expense([[100, 0, 'Yes'], [50, 0, 'No']], ['expense_no' => 'EXP000001']);
        $part = $this->expense([[3000, 0, 'Yes'], [2000, 1500, 'No']], ['expense_no' => 'EXP000002']);
        $nothing = $this->expense([[0, 0, 'Yes']], ['expense_no' => 'EXP000003']);
        $posted = $this->expense([[100, 100, 'Yes'], [70, 0, 'No']], ['expense_no' => 'EXP000004']);
        $this->postVoucher($posted)->assertOk();
        $migration = require database_path('migrations/2026_11_30_131230_fill_missing_chevron_job_expense_approved_amounts.php');

        $this->travelTo(Carbon::parse('2026-11-30 12:00:00'));
        $migration->up();

        $this->assertSame([[100.0, 100.0], [50.0, 50.0]], $this->rowAmounts($draft));
        $this->assertSame([[3000.0, 3000.0], [2000.0, 1500.0]], $this->rowAmounts($part));
        $this->assertSame([[0.0, 0.0]], $this->rowAmounts($nothing));
        $this->assertSame([[100.0, 100.0], [70.0, 0.0]], $this->rowAmounts($posted));

        $header = fn (ChevronJobExpense $expense) => [
            (float) $expense->fresh()->total_expense_amount, (float) $expense->fresh()->total_approved_amount,
            $expense->fresh()->status, $expense->fresh()->updated_at->toDateTimeString(),
        ];
        $this->assertSame([150.0, 150.0, 'Approved', '2026-11-30 12:00:00'], $header($draft));
        $this->assertSame([5000.0, 4500.0, 'Approved', '2026-11-30 12:00:00'], $header($part));
        $this->assertSame([0.0, 0.0, 'Draft', '2026-11-19 10:00:00'], $header($nothing));
        $this->assertSame([170.0, 100.0, 'Approved', '2026-11-19 10:00:00'], $header($posted));

        // Running it again changes nothing.
        $this->travelTo(Carbon::parse('2026-12-01 12:00:00'));
        $migration->up();
        $this->assertSame([150.0, 150.0, 'Approved', '2026-11-30 12:00:00'], $header($draft));
    }

    public function test_negative_amounts_are_rejected_when_saving(): void
    {
        $this->asChevron()->post(route('chevron.cnf.job-expenses.store'), $this->payload(-5))
            ->assertSessionHasErrors(['rows.0.expense_amount']);

        $expense = $this->expense();
        $this->asChevron()->put(route('chevron.cnf.job-expenses.update', $expense->id), $this->payload(-5))
            ->assertSessionHasErrors(['rows.0.expense_amount']);

        $this->assertSame(1, ChevronJobExpense::count());
        $this->assertEquals(5000, $expense->fresh()->total_approved_amount);
    }

    public function test_job_expense_create_update_and_delete_are_written_to_the_activity_log(): void
    {
        $this->asChevron()->post(route('chevron.cnf.job-expenses.store'), $this->payload(500))->assertSessionHasNoErrors();
        $expense = ChevronJobExpense::firstOrFail();
        $activity = $this->assertLastActivity('chevron_job_expense', 'CREATE', "Created job expense: {$expense->expense_no}");
        $this->assertStringContainsString('[Yes] 500.00 / 500.00', $activity->properties['attributes']['rows']);
        $this->assertSame([$this->chevron()->id, $this->office->id], [(int) $activity->company_id, (int) $activity->branch_id]);

        $this->asChevron()->put(route('chevron.cnf.job-expenses.update', $expense->id), $this->payload(800))->assertSessionHasNoErrors();
        $activity = $this->assertLastActivity('chevron_job_expense', 'UPDATE', "Updated job expense: {$expense->expense_no}");
        $this->assertStringContainsString('500.00 / 500.00', $activity->properties['old']['rows']);
        $this->assertStringContainsString('800.00 / 800.00', $activity->properties['attributes']['rows']);

        $this->asChevron()->deleteJson(route('chevron.cnf.job-expenses.destroy', $expense->id))->assertOk();
        $this->assertLastActivity('chevron_job_expense', 'DELETE', "Deleted job expense: {$expense->expense_no}");
    }

    /**
     * @return list<array{0: float, 1: float}> expense amount and approved amount of each row
     */
    private function rowAmounts(ChevronJobExpense $expense): array
    {
        return $expense->items()->orderBy('id')->get()
            ->map(fn ($item) => [(float) $item->expense_amount, (float) $item->approved_amount])
            ->all();
    }

    private function assertLastActivity(string $module, string $event, string $description): Activity
    {
        $activity = Activity::query()->orderByDesc('id')->firstOrFail();
        $this->assertSame([$module, $event, $description], [$activity->log_name, $activity->event, $activity->description]);

        return $activity;
    }

    public function test_a_normal_branch_searches_and_saves_only_its_own_jobs(): void
    {
        $this->portJob(20);

        $this->assertSame(['JOB-10'], $this->searchedJobs());
        $this->asChevron()->get(route('chevron.cnf.job-expenses.create'))->assertOk()->assertSee('No job found in this branch.');
        $this->asChevron()->post(route('chevron.cnf.job-expenses.store'), ['job_id' => 20] + $this->payload(500))
            ->assertSessionHasErrors(['job_id' => 'This job belongs to another branch. Only the main branch can use it.']);

        $this->assertSame(0, ChevronJobExpense::count());
    }

    public function test_the_main_branch_makes_an_expense_for_another_branchs_job_under_its_own_name(): void
    {
        $this->portJob(20);
        $this->office->update(['is_main' => true]);

        $this->assertSame(['JOB-10', 'JOB-20'], $this->searchedJobs());
        $this->assertSame(['JOB-20'], $this->searchedJobs($this->port));
        $this->asChevron()->get(route('chevron.cnf.job-expenses.create'))->assertOk()->assertDontSee('No job found in this branch.');
        // The job number saved is the job's own, whatever the browser sends.
        $this->asChevron()->post(route('chevron.cnf.job-expenses.store'), ['job_id' => 20] + $this->payload(500))
            ->assertSessionHasNoErrors();

        $expense = ChevronJobExpense::sole();
        $this->assertSame([20, 'JOB-20', $this->office->id], [(int) $expense->job_id, $expense->job_no, (int) $expense->branch_id]);
    }

    public function test_an_expense_keeps_another_branchs_job_but_cannot_move_to_one(): void
    {
        $this->portJob(20);
        $this->portJob(21);
        // Made while Head Office was the main branch. It is not main now.
        $expense = $this->expense(overrides: ['job_id' => 20]);
        $update = route('chevron.cnf.job-expenses.update', $expense->id);

        $this->asChevron()->put($update, ['job_id' => 20] + $this->payload(800))->assertSessionHas('success');
        $this->asChevron()->put($update, ['job_id' => 21] + $this->payload(900))->assertSessionHasErrors('job_id');

        $expense = $expense->fresh();
        $this->assertSame([20, 'JOB-20'], [(int) $expense->job_id, $expense->job_no]);
        $this->assertEquals(800, $expense->total_expense_amount);
    }

    private function portJob(int $id): void
    {
        DB::table('chevron_jobs')->insert(['id' => $id, 'job_no' => "JOB-{$id}", 'branch_id' => $this->port->id]);
    }

    /**
     * @return list<string>
     */
    private function searchedJobs(?ChevronBranch $branch = null): array
    {
        return $this->asChevron(branch: $branch)->getJson(route('chevron.cnf.job-expenses.search-jobs', ['q' => 'JOB']))
            ->assertOk()->json('*.text');
    }

    private function group(string $code): int
    {
        return AccAccount::where('code', $code)->firstOrFail()->id;
    }

    /** A "Job Expense" posting rule, used only by the Posting screen: Debit "Per branch (auto)", Credit cash. */
    private function postingRule(): void
    {
        foreach (['receiptable', 'non_receiptable'] as $component) {
            AccTransactionMapping::create([
                'source_type'      => 'chevron.job_expense', 'component' => $component, 'match_key' => '',
                'debit_account_id' => $this->group('010210'), 'debit_head_type' => 'branch', 'credit_account_id' => $this->acc['cash']->id,
            ]);
        }
    }

    public function test_the_view_and_edit_pages_have_the_header_bar_of_the_job_pages(): void
    {
        $expense = $this->expense();

        $this->asChevron()->get(route('chevron.cnf.job-expenses.show', $expense->id))->assertOk()
            ->assertSeeInOrder(['class="page-hdr"', 'Job Expense &mdash;', $expense->expense_no, 'Back'], false);
        $this->asChevron()->get(route('chevron.cnf.job-expenses.edit', $expense->id))->assertOk()
            ->assertSeeInOrder(['class="page-hdr"', 'Edit Job Expense &mdash;', $expense->expense_no, 'Change No', 'Back to List'], false)
            ->assertSee('name="number" value="'.$expense->expense_no.'"', false);
    }

    /**
     * A saved job expense of Head Office.
     *
     * @param  list<array{0: float|int, 1: float|int, 2: string}>  $items  claimed, approved, receiptable
     * @param  array<string, mixed>  $overrides
     */
    private function expense(array $items = [[3000, 3000, 'Yes'], [2000, 2000, 'No']], array $overrides = []): ChevronJobExpense
    {
        $approved = array_sum(array_column($items, 1));

        $id = DB::table('chevron_job_expenses')->insertGetId($overrides + [
            'expense_no'           => 'EXP000001', 'branch_id' => $this->office->id, 'job_id' => 10, 'employee_id' => 5,
            'date'                 => '2026-11-19', 'status' => $approved > 0 ? 'Approved' : 'Draft',
            'total_expense_amount' => array_sum(array_column($items, 0)), 'total_approved_amount' => $approved,
            'created_at'           => '2026-11-19 10:00:00', 'updated_at' => '2026-11-19 10:00:00',
        ]);

        foreach ($items as [$claimed, $approvedAmount, $receiptable]) {
            DB::table('chevron_job_expense_items')->insert([
                'job_expense_id'  => $id, 'expense_head_id' => 1, 'receiptable' => $receiptable,
                'expense_amount'  => $claimed, 'approved_amount' => $approvedAmount, 'expense_date' => '2026-11-19',
            ]);
        }

        return ChevronJobExpense::findOrFail($id);
    }

    /**
     * The expense form with one row of the amount, claimed and approved.
     *
     * @return array<string, mixed>
     */
    private function payload(int $amount): array
    {
        return [
            'job_id' => 10, 'employee_id' => 5, 'date' => '2026-11-19',
            'rows'   => [[
                'expense_head_id' => 1, 'receiptable' => 'Yes', 'expense_amount' => $amount,
                'approved_amount' => $amount, 'expense_date' => '2026-11-19',
            ]],
        ];
    }

    /**
     * @param  list<string>  $permissions
     */
    private function asChevron(array $permissions = self::PERMISSIONS, ?ChevronBranch $branch = null): static
    {
        return $this->actingAs($this->userWith($permissions))->withSession([
            'active_company_id'   => $this->chevron()->id,
            'active_company_slug' => 'chevron-lines',
            'active_company_name' => 'Chevron Lines',
            'active_company_type' => 'cnf',
            'active_branch_id'    => ($branch ?? $this->office)->id,
        ]);
    }

    /**
     * @param  list<string>  $permissions
     */
    private function previewVoucher(ChevronJobExpense $expense, array $permissions = self::PERMISSIONS): TestResponse
    {
        return $this->asChevron($permissions)->getJson(route('chevron.cnf.job-expenses.voucher.preview', $expense->id));
    }

    /**
     * @param  list<string>  $permissions
     */
    private function postVoucher(ChevronJobExpense $expense, array $permissions = self::PERMISSIONS, ?ChevronBranch $branch = null): TestResponse
    {
        return $this->asChevron($permissions, $branch)->postJson(route('chevron.cnf.job-expenses.voucher.store', $expense->id));
    }

    /**
     * @param  list<string>  $permissions
     * @param  array<string, mixed>  $query
     * @return list<array<string, mixed>>
     */
    private function listRows(array $permissions = self::PERMISSIONS, array $query = []): array
    {
        return $this->asChevron($permissions)
            ->get(route('chevron.cnf.job-expenses.index', $query + ['draw' => 1, 'start' => 0, 'length' => 50]), ['X-Requested-With' => 'XMLHttpRequest'])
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
        $names = ['voucher', 'expense_no', 'job_no', 'employee_name', 'total_expense_amount', 'status'];
        $columns = array_map(fn (string $name) => [
            'data'      => $name, 'name' => $name, 'searchable' => 'true',
            'orderable' => 'true', 'search' => ['value' => $filters[$name] ?? ''],
        ], $names);
        $order = $sort === null ? [] : ['order' => [['column' => array_search($sort, $names, true), 'dir' => $direction]]];

        return $this->asChevron()
            ->get(route('chevron.cnf.job-expenses.index', $query + $order + ['draw' => 1, 'start' => 0, 'length' => 50, 'columns' => $columns]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json();
    }

    /**
     * @return array<string, array{0: float, 1: float}> account code => debit, credit of the list voucher
     */
    private function postedAmounts(): array
    {
        return AccVoucher::posted()->where('source_type', ChevronJobExpense::WIP_SOURCE)->firstOrFail()
            ->lines()->with('account')->get()
            ->mapWithKeys(fn ($line) => [$line->account->code => [(float) $line->debit, (float) $line->credit]])
            ->all();
    }

    private function wipCode(): string
    {
        return AccPartyLedger::with('account')->where('party_type', 'job_cost')->where('role', 'wip')->firstOrFail()->account->code;
    }

    private function parkingCode(ChevronBranch $branch): string
    {
        return AccPartyLedger::with('account')->where('party_type', 'branch')->where('party_id', $branch->id)->firstOrFail()->account->code;
    }

    private function expenseTables(): void
    {
        Schema::create('chevron_expense_heads', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->decimal('amount', 15, 2)->default(0);
            $table->boolean('is_job')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('chevron_expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('is_job')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('employee_branch_access', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('employee_id');
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('branch_id');
            $table->timestamps();
        });
        Schema::create('chevron_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('job_no')->nullable();
            $table->string('party_name')->nullable();
            $table->string('status')->default('Active');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->timestamps();
        });
        Schema::create('chevron_job_expenses', function (Blueprint $table) {
            $table->id();
            $table->string('expense_no')->unique();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('job_id')->nullable();
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->string('be_no')->nullable();
            $table->string('invoice_no')->nullable();
            $table->decimal('invoice_value_usd', 15, 2)->nullable();
            $table->string('bl_no')->nullable();
            $table->date('date');
            $table->decimal('total_expense_amount', 15, 2)->default(0);
            $table->decimal('total_approved_amount', 15, 2)->default(0);
            $table->text('remarks')->nullable();
            $table->string('status')->default('Draft');
            $table->timestamps();
        });
        Schema::create('chevron_job_expense_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('job_expense_id');
            $table->unsignedBigInteger('expense_head_id')->nullable();
            $table->string('receiptable', 5)->default('No');
            $table->decimal('expense_amount', 15, 2)->default(0);
            $table->decimal('approved_amount', 15, 2)->default(0);
            $table->date('expense_date');
            $table->string('note')->nullable();
            $table->timestamps();
        });

        DB::table('chevron_expense_heads')->insert(['id' => 1, 'name' => 'Customs duty']);
        DB::table('employees')->insert(['id' => 5, 'code' => 'E5', 'name' => 'Lutfur Rahman']);
        // Head Office is the first branch created, so it gets id 1.
        DB::table('chevron_jobs')->insert(['id' => 10, 'job_no' => 'JOB-10', 'branch_id' => 1]);
        DB::table('employee_branch_access')->insert(['employee_id' => 5, 'company_id' => 2, 'branch_id' => 1]);
    }
}
