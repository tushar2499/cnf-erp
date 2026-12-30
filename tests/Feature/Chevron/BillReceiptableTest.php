<?php

namespace Tests\Feature\Chevron;

use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronExpenseCategory;
use App\Models\Chevron\ChevronExpenseHead;
use App\Models\Chevron\ChevronJob;
use App\Services\Chevron\BillReceiptable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Audit\AuditTestCase;

/**
 * Receiptable or not, per bill item (context/plans/092): saved from the form, preselected by the rule of the
 * customer's bill format, and followed by the prints that have the two blocks.
 */
class BillReceiptableTest extends AuditTestCase
{
    private const BRANCH = 6;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createActivityLogTable();
        $this->createModelTables('', 'Accounting', 'Chevron');
        $this->addAuditColumns();
        Schema::table('chevron_customers', fn (Blueprint $table) => $table->decimal('advance_balance', 15, 2)->default(0));

        DB::table('companies')->insert(['id' => 1, 'name' => 'Chevron Lines', 'slug' => 'chevron-lines', 'type' => 'cnf']);
        DB::table('chevron_branches')->insert(['id' => self::BRANCH, 'name' => 'Chittagong', 'code' => 'CTG']);
        $this->signIn('karim', 1, 'chevron-lines', 'cnf', 'active_branch_id', self::BRANCH);
    }

    /**
     * @return array<string, array{0: ?string, 1: ?string, 2: ?string, 3: string}>
     */
    public static function rules(): array
    {
        return [
            'beximco agreement head'    => ['beximco', 'Documentation Charge', null, 'No'],
            'beximco any other head'    => ['beximco', 'Welfare Fund', null, 'Yes'],
            'everest word in the head'  => ['everest', 'SPECIAL HANDLING CHARGE', null, 'No'],
            'everest any other head'    => ['everest', 'PORT DUES', null, 'Yes'],
            'nuvista service charge'    => ['nuvista', 'CUSTOMS SERVICE CHARGE', null, 'No'],
            'nuvista no head'           => ['nuvista', null, null, 'Yes'],
            'bat receipt category'      => ['bat', 'ODD CHARGE', 'Port & Jetty', 'Yes'],
            'bat receipt head'          => ['bat', 'WHARFRENT CHARGE', null, 'Yes'],
            'bat agreement line'        => ['bat', 'LABOUR CHARGE', 'JETTY', 'No'],
            'bat vat line is never one' => ['bat', 'VAT ON SHIPPING', 'CUSTOMS', 'No'],
            'healthcare agreement line' => ['healthcare-group', 'ASSESSMENT EXPENSE', null, 'No'],
            'healthcare labour'         => ['healthcare-group', 'LABOUR CHARGE', null, 'No'],
            'healthcare receipt line'   => ['healthcare-group', 'PORT CHARGE NO:', null, 'Yes'],
            'dbl chassis permission'    => ['dbl-pharma', 'ON CHASSIS PERMISSION EXP', null, 'No'],
            'dbl receipt line'          => ['dbl-pharma', 'ON CHASSIS CONTAINER CHARGE NO:', null, 'Yes'],
            'nevian agreement line'     => ['nevian', 'DRUGS CLEARANCE CHARGE', null, 'No'],
            'nevian receipt line'       => ['nevian', 'NOC CHARGE', null, 'Yes'],
            'radiant agreement line'    => ['radiant', 'HYSTER LOADING CHARGE', null, 'No'],
            'radiant receipt line'      => ['radiant', 'WELFARE FUND (IMPORT)', null, 'Yes'],
            'format without the blocks' => ['general', 'Welfare Fund', 'CUSTOMS', 'No'],
            'no customer format'        => [null, 'Welfare Fund', null, 'No'],
        ];
    }

    #[DataProvider('rules')]
    public function test_the_rule_of_a_format(?string $format, ?string $head, ?string $category, string $expected): void
    {
        $this->assertSame($expected, BillReceiptable::fromRule($format, $head, $category));
    }

    public function test_the_form_gets_the_heads_and_categories_that_differ_from_the_default(): void
    {
        $documentation = $this->expenseHead('DOCUMENTATION CHARGE');
        $wharf = $this->expenseHead('WHARFRENT CHARGE', 'PORT');

        $rules = BillReceiptable::formRules(ChevronExpenseHead::all(), ChevronExpenseCategory::pluck('name', 'id'));

        $this->assertSame(
            ['default' => 'Yes', 'headIds' => [$documentation->id], 'exceptHeadIds' => [], 'categoryIds' => []],
            $rules['beximco'],
        );
        // The category is sent apart: a row is judged by the block it sits in, not by its head's own category
        $this->assertSame(
            ['default' => 'No', 'headIds' => [$wharf->id], 'exceptHeadIds' => [], 'categoryIds' => [$wharf->expense_category_id]],
            $rules['bat'],
        );
    }

    public function test_a_bill_keeps_the_value_chosen_on_each_item(): void
    {
        $this->post(route('chevron.cnf.bills.store'), $this->payload([
            ['expense_head_id' => $this->expenseHead('A')->id, 'amount' => 100, 'receiptable' => 'Yes'],
            ['expense_head_id' => $this->expenseHead('B')->id, 'amount' => 200, 'receiptable' => 'No'],
            ['expense_head_id' => $this->expenseHead('C')->id, 'amount' => 300],
        ]))->assertSessionHasNoErrors()->assertRedirect(route('chevron.cnf.bills.index'));

        $bill = ChevronBill::firstOrFail();
        $this->assertSame(['Yes', 'No', null], $bill->items()->orderBy('id')->pluck('receiptable')->all());
    }

    public function test_updating_changes_the_value_and_the_log_shows_it(): void
    {
        $headId = $this->expenseHead('LABOUR CHARGE')->id;
        $this->post(route('chevron.cnf.bills.store'), $this->payload([['expense_head_id' => $headId, 'amount' => 100, 'receiptable' => 'No']]));
        $bill = ChevronBill::firstOrFail();

        $this->put(route('chevron.cnf.bills.update', $bill->id), $this->payload([['expense_head_id' => $headId, 'amount' => 100, 'receiptable' => 'Yes']]))
            ->assertSessionHasNoErrors();

        $this->assertSame(['Yes'], $bill->items()->pluck('receiptable')->all());
        $this->assertStringContainsString('(Receiptable)', (string) DB::table('activity_log')->orderByDesc('id')->value('properties'));
    }

    public function test_any_other_value_is_rejected(): void
    {
        $this->post(route('chevron.cnf.bills.store'), $this->payload([['amount' => 100, 'receiptable' => 'Maybe']]))
            ->assertSessionHasErrors('rows.0.receiptable');

        $this->assertSame(0, ChevronBill::count());
    }

    public function test_an_item_saved_without_a_value_opens_with_what_it_prints_as(): void
    {
        $bill = $this->bill('beximco', [
            ['DOCUMENTATION CHARGE', 100, null],
            ['WELFARE FUND', 200, null],
            ['LABOUR CHARGE', 300, 'No'],
        ]);

        $response = $this->get(route('chevron.cnf.bills.edit', $bill->id))->assertOk();

        $this->assertSame(['No', 'Yes', 'No'], $response->viewData('existingRows')->pluck('receiptable')->all());
        $response->assertSee('name="rows[0][receiptable]"', false)->assertSee('var receiptRules', false);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function twoBlockFormats(): array
    {
        return ['beximco' => ['beximco'], 'everest' => ['everest'], 'nuvista' => ['nuvista']];
    }

    #[DataProvider('twoBlockFormats')]
    public function test_a_print_follows_the_saved_value_and_else_its_rule(string $code): void
    {
        $bill = $this->bill($code, [
            ['AGENCY COMMISSION', 111.11, null],
            ['WELFARE FUND', 222.22, null],
            ['LABOUR CHARGE', 333.33, 'No'],
            ['DOCUMENTATION CHARGE', 444.44, 'Yes'],
        ]);

        $html = $this->get(route('chevron.cnf.bills.print', $bill->id))->assertOk()->getContent();

        // The Receiptable block is first: welfare by the rule and documentation by its saved value
        $this->assertMatchesRegularExpression('/Receiptable Charge\..*222\.22.*444\.44.*Non Receiptable Charge\..*111\.11.*333\.33/s', $html);
    }

    public function test_the_british_american_tobacco_print_follows_the_saved_value(): void
    {
        $bill = $this->bill('bat', [
            ['WELFARE FUND', 111.11, 'No'],
            ['LABOUR CHARGE', 222.22, 'Yes'],
            ['WHARFRENT CHARGE', 333.33, null],
            ['STATIONERY', 444.44, null],
        ]);

        $html = $this->get(route('chevron.cnf.bills.print', $bill->id))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/Non Receiptable Charge \(AS per.*111\.11.*444\.44.*Receiptable Charge B\..*222\.22.*333\.33/s', $html);
    }

    private function expenseHead(string $name, ?string $category = null): ChevronExpenseHead
    {
        $categoryId = $category ? ChevronExpenseCategory::firstOrCreate(['name' => $category])->id : null;

        return ChevronExpenseHead::firstOrCreate(['name' => $name], ['expense_category_id' => $categoryId, 'is_active' => 1, 'is_bill' => 1]);
    }

    private function customer(?string $format): ChevronCustomer
    {
        return ChevronCustomer::create(['customer_id' => 'C'.(ChevronCustomer::count() + 1), 'name' => 'Example Co. Ltd', 'bill_format' => $format]);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function payload(array $rows): array
    {
        $job = ChevronJob::first() ?? ChevronJob::create([
            'job_no' => 'JOB-1', 'branch_id' => self::BRANCH, 'customer_id' => $this->customer(null)->id, 'party_name' => 'Example Co. Ltd',
        ]);

        return ['bill_type' => 'C&F', 'bill_date' => '2026-12-08', 'job_id' => $job->id, 'commission_on' => 'ASSESSABLE', 'rows' => $rows];
    }

    /**
     * A saved bill of a customer with this format.
     *
     * @param  list<array{0: string, 1: float, 2: ?string}>  $items  head, amount, receiptable
     */
    private function bill(string $format, array $items): ChevronBill
    {
        $bill = ChevronBill::create([
            'bill_no'     => '0001/EXA/CTG/2026', 'bill_serial' => 1, 'branch_id' => self::BRANCH, 'bill_type' => 'C&F', 'bill_date' => '2026-12-08',
            'customer_id' => $this->customer($format)->id, 'commission_on' => 'FIXED', 'commission_amount' => 0,
        ]);

        foreach ($items as [$head, $amount, $receiptable]) {
            $bill->items()->create(['expense_head_id' => $this->expenseHead($head)->id, 'amount' => $amount, 'receiptable' => $receiptable]);
        }

        return $bill;
    }
}
