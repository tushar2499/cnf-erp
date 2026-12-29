<?php

namespace Tests\Feature\Chevron;

use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronJob;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Audit\AuditTestCase;

/**
 * The General bill print shows the job's value where the job has one, else the value saved on the bill. The customer
 * formats keep printing the bill's saved values (context/plans/053).
 */
class BillGeneralPrintJobValuesTest extends AuditTestCase
{
    private const BRANCH = 6;

    private const BILL_VALUES = [
        'po_no'             => 'BILL-PO',
        'mate_code'         => 'BILL-MATE',
        'gross_weight'      => 5,
        'gross_weight_unit' => 'KG',
        'bl_no'             => 'BILL-BL',
        'bl_ref'            => 'BILL-MAWB',
        'be_no'             => 'BILL-BE',
        'delivery_date'     => '2026-01-05',
        'invoice_no'        => 'BILL-INV',
        'invoice_date'      => '2026-01-06',
        'invoice_value'     => 100,
        'invoice_value_bdt' => 11000,
    ];

    private const JOB_VALUES = [
        'po_no'             => 'JOB-PO',
        'mate_code'         => 'JOB-MATE',
        'gross_weight'      => 12.5,
        'gross_weight_unit' => 'MT',
        'bl_no'             => 'JOB-BL',
        'mbl_mawb_no'       => 'JOB-MAWB',
        'be_no'             => 'C-826105',
        'delivery_date'     => '2026-02-07',
        'invoice_no'        => 'JOB-INV',
        'invoice_date'      => '2026-02-08',
        'invoice_value_1'   => 2000,
        'invoice_value_2'   => 220000,
        'etb_date'          => '2026-02-09',
    ];

    private const PRINTED_FROM_BILL = [
        'P/O No'            => 'BILL-PO',
        'Mate Code'         => 'BILL-MATE',
        'Weight'            => '5.00 KG',
        'MAWB. B.L No'      => 'BILL-BL',
        'B.E No'            => 'BILL-BE',
        'Delivery Date'     => '05 Jan 2026',
        'Invoice No'        => 'BILL-INV',
        'Invoice Date'      => '06 Jan 2026',
        'Invoice Value'     => '100.00',
        'Invoice Value BDT' => '11,000.00',
    ];

    private const PRINTED_FROM_JOB = [
        'P/O No'            => 'JOB-PO',
        'Mate Code'         => 'JOB-MATE',
        'Weight'            => '12.50 MT',
        'MAWB. B.L No'      => 'JOB-BL',
        'B.E No'            => 'C-826105',
        'Delivery Date'     => '07 Feb 2026',
        'Invoice No'        => 'JOB-INV',
        'Invoice Date'      => '08 Feb 2026',
        'Invoice Value'     => '2,000.00',
        'Invoice Value BDT' => '220,000.00',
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

    public function test_the_job_value_prints_in_place_of_the_bills_saved_one(): void
    {
        $bill = $this->bill($this->job(self::JOB_VALUES), self::BILL_VALUES);

        $cells = $this->cells($this->printed($bill));

        $this->assertEquals(self::PRINTED_FROM_JOB, array_intersect_key($cells, self::PRINTED_FROM_JOB));
        $this->assertSame('09 Feb 2026', $cells['ETB Date']);
    }

    public function test_a_value_typed_on_the_job_prints_on_a_bill_saved_without_it(): void
    {
        $bill = $this->bill($this->job(self::JOB_VALUES));

        $cells = $this->cells($this->printed($bill));

        $this->assertEquals(self::PRINTED_FROM_JOB, array_intersect_key($cells, self::PRINTED_FROM_JOB));
    }

    public function test_the_bills_value_prints_when_the_job_has_none(): void
    {
        $job = $this->job(['po_no' => '   ', 'gross_weight' => 0, 'invoice_value_1' => 0]);

        $cells = $this->cells($this->printed($this->bill($job, self::BILL_VALUES)));

        $this->assertEquals(self::PRINTED_FROM_BILL, array_intersect_key($cells, self::PRINTED_FROM_BILL));
    }

    public function test_a_value_neither_has_stays_blank(): void
    {
        $cells = $this->cells($this->printed($this->bill($this->job())));

        foreach (array_keys(self::PRINTED_FROM_JOB) as $label) {
            $this->assertSame('', $cells[$label], $label);
        }
    }

    public function test_a_saved_weight_of_zero_prints_blank(): void
    {
        $cells = $this->cells($this->printed($this->bill($this->job(), ['gross_weight' => '0.000', 'gross_weight_unit' => 'KG'])));

        $this->assertSame('', $cells['Weight']);
    }

    public function test_a_weight_taken_from_the_job_does_not_keep_the_bills_unit(): void
    {
        $job = $this->job(['gross_weight' => 30]);

        $cells = $this->cells($this->printed($this->bill($job, ['gross_weight' => 5, 'gross_weight_unit' => 'MT'])));

        $this->assertSame('30.00 KG', $cells['Weight']);
    }

    public function test_remarks_and_the_values_not_asked_for_come_from_the_bill(): void
    {
        $job = $this->job(['remarks' => 'Job remark', 'be_date' => '2026-02-01', 'pack_quantity' => 9]);

        $cells = $this->cells($this->printed($this->bill($job, [
            'remarks'  => 'Bill remark', 'be_date' => '2026-01-01',
            'quantity' => 4, 'quantity_unit'       => 'CTN',
        ])));

        $this->assertSame('Bill remark', $cells['Remarks']);
        $this->assertSame('01 Jan 2026', $cells['B.E Date']);
        $this->assertSame('4.00 CTN', $cells['Quantity']);
    }

    public function test_description_of_goods_is_the_jobs_goods_name_else_the_bills_text(): void
    {
        $job = $this->job(['goods_name' => 'Job goods']);
        $bill = $this->bill($job, ['goods_description' => 'Bill goods']);

        $this->assertSame('Job goods', $this->cells($this->printed($bill))['Description of Goods']);
        $this->assertSame('Job goods', $this->headerFields($job, $bill)['goods_description']['value']);

        $job->update(['goods_name' => null]);

        $this->assertSame('Bill goods', $this->cells($this->printed($bill))['Description of Goods']);
        $this->assertSame('Bill goods', $bill->fresh()->goods_description);
    }

    public function test_a_customer_format_prints_the_bills_saved_values(): void
    {
        $bill = $this->bill($this->job(self::JOB_VALUES), self::BILL_VALUES, 'bat');

        $html = $this->printed($bill);

        $this->assertStringContainsString('BILL-PO', $html);
        $this->assertStringContainsString('BILL-BL', $html);
        $this->assertStringNotContainsString('JOB-PO', $html);
        $this->assertStringNotContainsString('JOB-BL', $html);
    }

    public function test_general_chosen_in_the_address_takes_the_job_values_for_any_customer(): void
    {
        $bill = $this->bill($this->job(self::JOB_VALUES), self::BILL_VALUES, 'bat');

        $cells = $this->cells($this->printed($bill, 'general'));

        $this->assertEquals(self::PRINTED_FROM_JOB, array_intersect_key($cells, self::PRINTED_FROM_JOB));
    }

    public function test_general_prints_the_original_doc_received_date_and_never_the_copy_date(): void
    {
        $job = $this->job(['copy_doc_received_date' => '2026-11-02', 'original_doc_received_date' => '2026-11-05']);
        $bill = $this->bill($job);

        $this->assertSame('05 Nov 2026', $this->cells($this->printed($bill))['Origin. Doc. Rec Date']);
        $this->assertSame('05 Nov 2026', $this->headerFields($job, $bill)['original_doc_received_date']['value']);

        $job->update(['original_doc_received_date' => null]);

        $this->assertSame('', $this->cells($this->printed($bill))['Origin. Doc. Rec Date']);
        $this->assertFalse($this->headerFields($job, $bill)['original_doc_received_date']['filled']);
    }

    public function test_printing_changes_nothing_on_the_saved_bill(): void
    {
        $bill = $this->bill($this->job(self::JOB_VALUES), self::BILL_VALUES);
        $before = (array) DB::table('chevron_bills')->find($bill->id);

        $this->printed($bill);

        $this->assertSame($before, (array) DB::table('chevron_bills')->find($bill->id));
    }

    public function test_the_header_check_shows_what_the_general_print_shows(): void
    {
        $job = $this->job(self::JOB_VALUES);
        $bill = $this->bill($job, ['be_no' => 'BILL-BE']);

        $fields = $this->headerFields($job, $bill);

        $this->assertSame('C-826105', $fields['be_no']['value']);
        $this->assertSame('JOB-PO', $fields['po_no']['value']);
        $this->assertTrue($fields['po_no']['filled']);
    }

    public function test_the_header_check_of_a_customer_format_shows_the_bills_saved_values(): void
    {
        $job = $this->job(self::JOB_VALUES);
        $bill = $this->bill($job, ['be_no' => 'BILL-BE'], 'bat');

        $fields = $this->headerFields($job, $bill);

        $this->assertSame('BILL-BE', $fields['be_no']['value']);
        $this->assertFalse($fields['po_no']['filled']);
        $this->assertTrue($fields['po_no']['job_filled']);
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
    private function bill(ChevronJob $job, array $attributes = [], ?string $format = null): ChevronBill
    {
        $customer = ChevronCustomer::create(['customer_id' => 'C1', 'name' => 'Example Co. Ltd', 'bill_format' => $format]);

        return ChevronBill::create($attributes + [
            'bill_no'   => '0001/EXA/CTG/2026', 'bill_serial' => 1, 'branch_id' => self::BRANCH, 'bill_type' => 'C&F',
            'bill_date' => '2026-12-20', 'job_id' => $job->id, 'customer_id' => $customer->id,
            'sub_total' => 500, 'total_payable' => 500, 'net_payable' => 500, 'advance_amount' => 0, 'due_amount' => 500,
        ]);
    }

    private function printed(ChevronBill $bill, ?string $format = null): string
    {
        return $this->get(route('chevron.cnf.bills.print', array_filter(['bill' => $bill->id, 'format' => $format])))
            ->assertOk()->getContent();
    }

    /**
     * The information table of the General print.
     *
     * @return array<string, string> the printed value by its label
     */
    private function cells(string $html): array
    {
        $previous = libxml_use_internal_errors(true);
        $dom = new DOMDocument;
        $dom->loadHTML($html);
        libxml_use_internal_errors($previous);

        $xpath = new DOMXPath($dom);
        $cells = [];

        foreach ($xpath->query('//table[@class="info-table"]//td[@class="lbl"]') as $label) {
            $cells[trim($label->textContent)] = trim($xpath->query('following-sibling::td[1]', $label)->item(0)->textContent);
        }

        return $cells;
    }

    /**
     * @return array<string, array<string, mixed>> the header check of the bill form, by field key
     */
    private function headerFields(ChevronJob $job, ChevronBill $bill): array
    {
        $response = $this->getJson(route('chevron.cnf.bills.job-header', ['job_id' => $job->id, 'bill_id' => $bill->id]))->assertOk();

        return collect($response->json('fields'))->keyBy('key')->all();
    }
}
