<?php

namespace Tests\Feature\Chevron;

use App\Models\Accounting\AccFund;
use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronJob;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\Audit\AuditTestCase;

/**
 * The bank account a bill names, and the BAT print that shows it (context/plans/142).
 */
class BillBankAccountTest extends AuditTestCase
{
    private const BRANCH = 6;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createModelTables('', 'Accounting', 'Chevron');
        $this->addAuditColumns();
        Schema::table('chevron_customers', fn (Blueprint $table) => $table->decimal('advance_balance', 15, 2)->default(0));

        DB::table('companies')->insert([
            ['id' => 1, 'name' => 'Chevron Lines', 'slug' => 'chevron-lines', 'type' => 'cnf'],
            ['id' => 2, 'name' => 'NAS Freights', 'slug' => 'nas-freights', 'type' => 'freight'],
        ]);
        DB::table('chevron_branches')->insert(['id' => self::BRANCH, 'name' => 'Chittagong', 'code' => 'CTG']);
        $this->signIn('karim', 1, 'chevron-lines', 'cnf', 'active_branch_id', self::BRANCH);
    }

    public function test_a_chosen_account_is_saved_logged_and_can_be_cleared(): void
    {
        $account = $this->account();
        $job = $this->job();

        $this->post(route('chevron.cnf.bills.store'), $this->input($job, ['bank_fund_id' => $account->id]))->assertSessionHasNoErrors();

        $bill = ChevronBill::firstOrFail();
        $this->assertSame($account->id, $bill->bank_fund_id);
        $this->assertStringContainsString('City Bank PLC, Gulshan', (string) json_encode(Activity::query()->orderByDesc('id')->firstOrFail()->toArray()));

        $this->put(route('chevron.cnf.bills.update', $bill->id), $this->input($job, ['bank_fund_id' => '']))->assertSessionHasNoErrors();
        $this->assertNull($bill->refresh()->bank_fund_id);
    }

    public function test_the_account_is_optional(): void
    {
        $this->post(route('chevron.cnf.bills.store'), $this->input($this->job()))->assertSessionHasNoErrors();

        $this->assertNull(ChevronBill::firstOrFail()->bank_fund_id);
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function refusedAccounts(): array
    {
        return [
            'another company' => [['company_id' => 2]],
            'a cash account'  => [['fund_type' => 'Cash']],
            'an inactive one' => [['is_active' => false]],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('refusedAccounts')]
    public function test_an_account_the_bill_may_not_name_is_neither_offered_nor_saved(array $overrides): void
    {
        $account = $this->account($overrides);

        $this->assertStringNotContainsString($account->account_no, $this->get(route('chevron.cnf.bills.create'))->assertOk()->getContent());

        $this->post(route('chevron.cnf.bills.store'), $this->input($this->job(), ['bank_fund_id' => $account->id]))
            ->assertSessionHasErrors('bank_fund_id');
        $this->assertSame(0, ChevronBill::count());
    }

    public function test_the_form_offers_an_account_without_a_bank_name_under_a_clean_label(): void
    {
        $this->account(['bank_name' => null, 'branch_name' => 'TGLR', 'account_no' => '1301-1', 'account_name' => 'Chevron MTB']);

        $this->get(route('chevron.cnf.bills.create'))->assertOk()->assertSee('>TGLR — 1301-1 (Chevron MTB)</option>', false);
    }

    public function test_a_saved_account_that_is_now_inactive_stays_on_its_bill(): void
    {
        $account = $this->account();
        $job = $this->job();
        $bill = $this->bill(['job_id' => $job->id, 'bank_fund_id' => $account->id]);
        AccFund::withoutEvents(fn () => $account->update(['is_active' => false]));

        $this->get(route('chevron.cnf.bills.edit', $bill->id))->assertOk()
            ->assertSee('<option value="'.$account->id.'" selected>', false);

        $this->put(route('chevron.cnf.bills.update', $bill->id), $this->input($job, ['bank_fund_id' => $account->id]))->assertSessionHasNoErrors();
        $this->assertSame($account->id, $bill->refresh()->bank_fund_id);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function billTypes(): array
    {
        return ['C & F' => ['C&F'], 'Transport' => ['Transport']];
    }

    #[DataProvider('billTypes')]
    public function test_bat_prints_the_chosen_account(string $type): void
    {
        $bill = $this->bill(['bill_type' => $type, 'bank_fund_id' => $this->account()->id]);

        $html = $this->get(route('chevron.cnf.bills.print', $bill->id))->assertOk()->getContent();

        foreach ([
            'Bank Name: City Bank PLC', 'Branch Name: Gulshan', 'A/C Name: Chevron Lines Operating',
            'Routing No: 225261732', 'A/C No: 1255-079316-001',
        ] as $line) {
            $this->assertStringContainsString($line, $html);
        }
        $this->assertStringNotContainsString('Mercantile', $html);
        $this->assertStringNotContainsString('140260939', $html);
        // Under the totals, in place of the document bank and dates
        $this->assertGreaterThan(strpos($html, 'BALANCE TK.'), strpos($html, 'Bank Name: City Bank PLC'));
        foreach (['Standard Chartered', 'Original Document Received On', 'Arrived On', 'Shipment Cleared On', 'Delivery On'] as $removed) {
            $this->assertStringNotContainsString($removed, $html);
        }
    }

    #[DataProvider('billTypes')]
    public function test_bat_without_an_account_prints_no_bank_line(string $type): void
    {
        $html = $this->get(route('chevron.cnf.bills.print', $this->bill(['bill_type' => $type])->id))->assertOk()->getContent();

        foreach (['Bank Name: ', 'Branch Name:', 'A/C Name:', 'Routing No:', 'A/C No:', 'Mercantile', '140260939'] as $line) {
            $this->assertStringNotContainsString($line, $html);
        }
        $this->assertStringContainsString('Vendor Code: 11883081', $html);
        $this->assertStringContainsString('PO No:', $html);
    }

    public function test_a_value_the_account_does_not_have_prints_no_label(): void
    {
        $bill = $this->bill(['bank_fund_id' => $this->account(['bank_name' => null, 'routing_number' => null])->id]);

        $html = $this->get(route('chevron.cnf.bills.print', $bill->id))->assertOk()->getContent();

        $this->assertStringNotContainsString('Bank Name: ', $html);
        $this->assertStringNotContainsString('Routing No:', $html);
        $this->assertStringContainsString('<td colspan="10">Branch Name: Gulshan</td>', $html);
        $this->assertStringContainsString('<td colspan="10">A/C No: 1255-079316-001</td>', $html);
    }

    public function test_another_format_prints_no_account(): void
    {
        $bill = $this->bill(['bank_fund_id' => $this->account()->id]);

        $html = $this->get(route('chevron.cnf.bills.print', ['bill' => $bill->id, 'format' => 'general']))->assertOk()->getContent();

        $this->assertStringNotContainsString('1255-079316-001', $html);
    }

    public function test_the_format_guide_says_where_the_bat_bank_lines_are_typed(): void
    {
        $html = $this->get(route('chevron.cnf.bills.format-guide', ['format' => 'bat']))->assertOk()->getContent();

        $this->assertStringContainsString('Sample Bank PLC', $html);
        $this->assertStringContainsString('Bank Account', $html);
        $this->assertStringNotContainsString('Sample Bank PLC', $this->get(route('chevron.cnf.bills.format-guide', ['format' => 'renata']))->getContent());
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function account(array $overrides = []): AccFund
    {
        return AccFund::withoutEvents(fn () => AccFund::create($overrides + [
            'company_id'  => 1, 'fund_type' => AccFund::TYPE_BANK, 'account_name' => 'Chevron Lines Operating', 'account_no' => '1255-079316-001',
            'bank_name'   => 'City Bank PLC', 'branch_name' => 'Gulshan', 'routing_number' => '225261732', 'is_active' => true,
        ]));
    }

    private function job(): ChevronJob
    {
        return ChevronJob::create(['job_no' => 'JOB-1', 'branch_id' => self::BRANCH, 'party_name' => 'Example Co. Ltd']);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function input(ChevronJob $job, array $extra = []): array
    {
        return $extra + ['bill_type' => 'C&F', 'bill_date' => '2026-12-30', 'job_id' => $job->id, 'sub_total' => 500];
    }

    /**
     * A saved bill of a BAT customer.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function bill(array $overrides = []): ChevronBill
    {
        $customer = ChevronCustomer::create(['customer_id' => 'C1', 'name' => 'BAT', 'bill_format' => 'bat']);

        return ChevronBill::create($overrides + [
            'bill_no'       => '0001/BAT/CTG/2026', 'bill_serial' => 1, 'branch_id' => self::BRANCH, 'bill_type' => 'C&F', 'bill_date' => '2026-12-30',
            'customer_id'   => $customer->id, 'sub_total' => 500, 'total_payable' => 500, 'net_payable' => 500, 'due_amount' => 500,
        ]);
    }
}
