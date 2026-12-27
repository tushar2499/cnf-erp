<?php

namespace Tests\Feature\Chevron;

use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronJob;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Audit\AuditTestCase;

/**
 * OPC/IV/BC/IC and HS Code are typed on the bill, and the prints that have their boxes fill them. Bill of Lading No
 * and the container count come from the job, so the bill form asks for neither (context/plans/051).
 */
class BillShipmentFieldsTest extends AuditTestCase
{
    private const BRANCH = 6;

    private const ENTRIES = [
        'opc_iv_bc_ic' => 'OPC-445566',
        'hs_code'      => '3004.90.99',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createModelTables('', 'Accounting', 'Chevron');
        $this->addAuditColumns();
        Schema::table('chevron_customers', fn (Blueprint $table) => $table->decimal('advance_balance', 15, 2)->default(0));

        DB::table('companies')->insert(['id' => 1, 'name' => 'Chevron Lines', 'slug' => 'chevron-lines', 'type' => 'cnf']);
        DB::table('chevron_branches')->insert(['id' => self::BRANCH, 'name' => 'Chittagong', 'code' => 'CTG']);
        $this->signIn('karim', 1, 'chevron-lines', 'cnf', 'active_branch_id', self::BRANCH);
    }

    public function test_the_bill_form_asks_for_opc_and_hs_code_only(): void
    {
        $html = $this->get(route('chevron.cnf.bills.create'))->assertOk()->getContent();

        foreach (array_keys(self::ENTRIES) as $name) {
            $this->assertSame(1, substr_count($html, 'name="'.$name.'"'), "{$name} must be sent once.");
            $this->assertMatchesRegularExpression('/<input type="text" name="'.$name.'"[^>]*placeholder="e\.g\. /', $html);
        }

        // B/L No stays a hidden copy of the job's. The container count is not part of the form at all.
        $this->assertSame(1, substr_count($html, 'name="bl_no"'));
        $this->assertStringContainsString('<input type="hidden" name="bl_no" id="blNo"', $html);
        $this->assertStringNotContainsString('name="no_of_container"', $html);
    }

    public function test_a_bill_saves_the_two_entries_and_the_edit_and_view_pages_show_them(): void
    {
        $job = $this->job();

        $this->post(route('chevron.cnf.bills.store'), self::ENTRIES + [
            'bill_type' => 'C&F', 'bill_date' => '2026-12-20', 'job_id' => $job->id, 'sub_total' => 500,
        ])->assertSessionHasNoErrors()->assertRedirect(route('chevron.cnf.bills.index'));

        $this->assertDatabaseHas('chevron_bills', self::ENTRIES);
        $bill = ChevronBill::firstOrFail();

        $edit = $this->get(route('chevron.cnf.bills.edit', $bill->id))->assertOk()->getContent();
        foreach (self::ENTRIES as $name => $value) {
            $this->assertMatchesRegularExpression('/name="'.$name.'"[^>]*value="'.preg_quote($value, '/').'"/', $edit);
        }

        $view = $this->get(route('chevron.cnf.bills.show', $bill->id))->assertOk();
        foreach (self::ENTRIES as $value) {
            $view->assertSee($value);
        }
    }

    public function test_the_job_search_gives_the_jobs_bl_no_to_the_bill_form(): void
    {
        $this->job(['bl_no' => 'MAEU778899']);

        $this->getJson(route('chevron.cnf.bills.search-jobs', ['q' => 'JOB']))
            ->assertOk()
            ->assertJsonPath('0.bl_no', 'MAEU778899');
    }

    public function test_an_entry_over_255_characters_is_rejected(): void
    {
        $job = $this->job();
        $long = array_fill_keys(array_keys(self::ENTRIES), str_repeat('A', 256));

        $this->post(route('chevron.cnf.bills.store'), $long + [
            'bill_type' => 'C&F', 'bill_date' => '2026-12-20', 'job_id' => $job->id, 'sub_total' => 500,
        ])->assertSessionHasErrors(array_keys(self::ENTRIES));

        $this->assertSame(0, ChevronBill::count());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function formatsWithTheBoxes(): array
    {
        return ['beximco' => ['beximco'], 'nuvista' => ['nuvista']];
    }

    #[DataProvider('formatsWithTheBoxes')]
    public function test_the_opc_and_hs_code_boxes_are_filled(string $format): void
    {
        $html = $this->printed($this->bill($this->job(), self::ENTRIES), $format);

        $this->assertStringContainsString('>OPC-445566</td>', $html);
        $this->assertStringContainsString('>3004.90.99</td>', $html);
    }

    public function test_general_prints_neither_entry(): void
    {
        $html = $this->printed($this->bill($this->job(), self::ENTRIES), 'general');

        $this->assertStringContainsString('0001/EXA/CTG/2026', $html);
        $this->assertStringNotContainsString('OPC-445566', $html);
        $this->assertStringNotContainsString('3004.90.99', $html);
        $this->assertStringNotContainsString('HS Code', $html);
    }

    /**
     * The format, then whether its sheet has a container count box, then whether it has the OPC/IV/BC/IC and
     * HS Code boxes. Every sheet has a B/L No box.
     *
     * @return array<string, array{0: string, 1: bool, 2: bool}>
     */
    public static function everyPrintFormat(): array
    {
        return [
            'general'          => ['general', false, false],
            'aristopharma'     => ['aristopharma', false, false],
            'bat'              => ['bat', true, false],
            'beximco'          => ['beximco', true, true],
            'dbl-pharma'       => ['dbl-pharma', false, false],
            'dhaka-ice-cream'  => ['dhaka-ice-cream', false, false],
            'everest'          => ['everest', false, false],
            'healthcare-group' => ['healthcare-group', false, false],
            'nevian'           => ['nevian', false, false],
            'nuvista'          => ['nuvista', true, true],
            'padma'            => ['padma', false, false],
            'radiant'          => ['radiant', false, false],
            'reckitt'          => ['reckitt', false, false],
            'renata'           => ['renata', false, false],
            'smc'              => ['smc', false, false],
            'syngenta'         => ['syngenta', true, false],
        ];
    }

    #[DataProvider('everyPrintFormat')]
    public function test_each_print_shows_the_values_it_has_boxes_for(string $format, bool $hasContainerBox, bool $hasEntryBoxes): void
    {
        $job = $this->job(['no_of_container' => '4217']);

        $html = $this->printed($this->bill($job, self::ENTRIES + ['bl_no' => 'MAEU778899']), $format);

        $this->assertStringContainsString('MAEU778899', $html);
        $this->assertSame($hasContainerBox, str_contains($html, '4217'), 'Container count');
        $this->assertSame($hasEntryBoxes, str_contains($html, 'OPC-445566'), 'OPC/IV/BC/IC');
        $this->assertSame($hasEntryBoxes, str_contains($html, '3004.90.99'), 'HS Code');
    }

    public function test_the_header_check_says_where_each_missing_entry_is_filled(): void
    {
        $job = $this->job();

        $fields = collect($this->getJson(route('chevron.cnf.bills.job-header', ['job_id' => $job->id]))->assertOk()->json('fields'))
            ->keyBy('key');

        $this->assertSame('B/L No', $fields['bl_no']['job_label']);
        $this->assertNull($fields['bl_no']['form_label']);
        $this->assertSame('No of Container', $fields['no_of_container']['job_label']);
        $this->assertSame('job', $fields['no_of_container']['source']);
        $this->assertSame('OPC/IV/BC/IC', $fields['opc_iv_bc_ic']['form_label']);
        $this->assertSame('HS Code', $fields['hs_code']['form_label']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function job(array $attributes = []): ChevronJob
    {
        return ChevronJob::create($attributes + ['job_no' => 'JOB-1', 'branch_id' => self::BRANCH, 'party_name' => 'Example Co. Ltd']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function bill(ChevronJob $job, array $attributes = []): ChevronBill
    {
        $customer = ChevronCustomer::create(['customer_id' => 'C1', 'name' => 'Example Co. Ltd']);

        return ChevronBill::create($attributes + [
            'bill_no'   => '0001/EXA/CTG/2026', 'bill_serial' => 1, 'branch_id' => self::BRANCH, 'bill_type' => 'C&F',
            'bill_date' => '2026-12-20', 'job_id' => $job->id, 'customer_id' => $customer->id,
            'sub_total' => 500, 'total_payable' => 500, 'net_payable' => 500, 'advance_amount' => 0, 'due_amount' => 500,
        ]);
    }

    private function printed(ChevronBill $bill, string $format): string
    {
        return $this->get(route('chevron.cnf.bills.print', ['bill' => $bill->id, 'format' => $format]))->assertOk()->getContent();
    }
}
