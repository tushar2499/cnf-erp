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
 * The General bill print and the header check show the job's values. A bill keeps none of its own, so a value changed
 * on the job shows on the next print (context/plans/131).
 */
class BillGeneralPrintJobValuesTest extends AuditTestCase
{
    private const BRANCH = 6;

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

    private const PRINTED = [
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

    public function test_the_print_shows_the_values_of_the_job(): void
    {
        $cells = $this->cells($this->printed($this->bill($this->job(self::JOB_VALUES))));

        $this->assertEquals(self::PRINTED, array_intersect_key($cells, self::PRINTED));
        $this->assertSame('09 Feb 2026', $cells['ETB Date']);
    }

    public function test_a_value_changed_on_the_job_shows_on_the_next_print(): void
    {
        $job = $this->job();
        $bill = $this->bill($job);
        $this->assertSame('', $this->cells($this->printed($bill))['B.E No']);

        $job->update(self::JOB_VALUES);
        $cells = $this->cells($this->printed($bill));
        $this->assertEquals(self::PRINTED, array_intersect_key($cells, self::PRINTED));

        $job->update(['be_no' => 'C-999999', 'gross_weight' => 20]);
        $cells = $this->cells($this->printed($bill));
        $this->assertSame(['C-999999', '20.00 MT'], [$cells['B.E No'], $cells['Weight']]);
    }

    public function test_a_blank_or_zero_value_of_the_job_prints_blank(): void
    {
        $job = $this->job(['po_no' => '   ', 'gross_weight' => 0, 'invoice_value_1' => 0]);

        $cells = $this->cells($this->printed($this->bill($job)));

        foreach (['P/O No', 'Weight', 'Invoice Value'] as $label) {
            $this->assertSame('', $cells[$label], $label);
        }
    }

    public function test_a_value_the_job_lacks_stays_blank(): void
    {
        $cells = $this->cells($this->printed($this->bill($this->job())));

        foreach (array_keys(self::PRINTED) as $label) {
            $this->assertSame('', $cells[$label], $label);
        }
    }

    public function test_a_saved_weight_of_zero_prints_blank(): void
    {
        $job = $this->job(['gross_weight' => '0.000', 'gross_weight_unit' => 'KG']);

        $this->assertSame('', $this->cells($this->printed($this->bill($job)))['Weight']);
    }

    public function test_a_weight_without_a_unit_prints_in_kg(): void
    {
        $job = $this->job(['gross_weight' => 30]);

        $this->assertSame('30.00 KG', $this->cells($this->printed($this->bill($job)))['Weight']);
    }

    public function test_remarks_come_from_the_bill_and_never_from_the_job(): void
    {
        $job = $this->job(['remarks' => 'Job remark', 'be_date' => '2026-02-01', 'pack_quantity' => 9, 'pack_unit' => 'CTN']);

        $cells = $this->cells($this->printed($this->bill($job, ['remarks' => 'Bill remark'])));

        $this->assertSame('Bill remark', $cells['Remarks']);
        $this->assertSame('01 Feb 2026', $cells['B.E Date']);
        $this->assertSame('9.00 CTN', $cells['Quantity']);
    }

    public function test_description_of_goods_is_the_jobs_goods_name(): void
    {
        $job = $this->job(['goods_name' => 'Job goods']);
        $bill = $this->bill($job);

        $this->assertSame('Job goods', $this->cells($this->printed($bill))['Description of Goods']);
        $this->assertSame('Job goods', $this->headerFields($job, $bill)['goods_description']['value']);

        $job->update(['goods_name' => null]);

        $this->assertSame('', $this->cells($this->printed($bill))['Description of Goods']);
        $this->assertFalse($this->headerFields($job, $bill)['goods_description']['filled']);
    }

    public function test_a_customer_format_prints_the_jobs_values(): void
    {
        $html = $this->printed($this->bill($this->job(self::JOB_VALUES), [], 'bat'));

        $this->assertStringContainsString('JOB-PO', $html);
        $this->assertStringContainsString('JOB-BL', $html);
    }

    public function test_general_chosen_in_the_address_takes_the_job_values_for_any_customer(): void
    {
        $bill = $this->bill($this->job(self::JOB_VALUES), [], 'bat');

        $cells = $this->cells($this->printed($bill, 'general'));

        $this->assertEquals(self::PRINTED, array_intersect_key($cells, self::PRINTED));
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

    public function test_printing_changes_nothing_on_the_saved_bill_or_job(): void
    {
        $job = $this->job(self::JOB_VALUES);
        $bill = $this->bill($job);
        $saved = fn (): array => [(array) DB::table('chevron_bills')->find($bill->id), (array) DB::table('chevron_jobs')->find($job->id)];
        $before = $saved();

        $this->printed($bill);

        $this->assertSame($before, $saved());
    }

    public function test_the_header_check_shows_what_every_print_shows(): void
    {
        $job = $this->job(self::JOB_VALUES);
        $bill = $this->bill($job, [], 'bat');

        $fields = $this->headerFields($job, $bill);

        $this->assertSame('C-826105', $fields['be_no']['value']);
        $this->assertSame('JOB-PO', $fields['po_no']['value']);
        $this->assertTrue($fields['po_no']['filled']);

        $bill->customer->update(['bill_format' => null]);

        $this->assertSame($fields, $this->headerFields($job, $bill), 'General shows the same values.');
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
