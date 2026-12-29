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
 * The shipment box of the PADMA bill print shows the job's value where the job has one, else the value saved on the
 * bill (context/plans/098).
 */
class BillPadmaPrintJobValuesTest extends AuditTestCase
{
    private const BRANCH = 6;

    private const BILL_VALUES = [
        'po_no'             => 'BILL-PO',
        'mate_code'         => 'BILL-MATE',
        'quantity'          => 4,
        'quantity_unit'     => 'CTN',
        'gross_weight'      => 5,
        'gross_weight_unit' => 'KG',
        'bl_no'             => 'BILL-BL',
        'be_no'             => 'BILL-BE',
        'be_date'           => '2026-01-04',
        'invoice_no'        => 'BILL-INV',
        'invoice_date'      => '2026-01-06',
    ];

    private const JOB_VALUES = [
        'po_no'             => 'JOB-PO',
        'mate_code'         => 'JOB-MATE',
        'pack_quantity'     => 9,
        'pack_unit'         => 'PKG',
        'gross_weight'      => 12.5,
        'gross_weight_unit' => 'MT',
        'bl_no'             => 'JOB-BL',
        'mbl_mawb_no'       => 'JOB-MAWB',
        'hbi_hawb_no'       => 'JOB-HAWB',
        'be_no'             => 'C-826105',
        'be_date'           => '2026-02-04',
        'invoice_no'        => 'JOB-INV',
        'invoice_date'      => '2026-02-08',
    ];

    private const PRINTED_FROM_BILL = [
        'P/O No'       => 'BILL-PO',
        'Mate Code'    => 'BILL-MATE',
        'Quantity'     => '4.00 CTN',
        'Weight'       => '5.00 KG',
        'MAWB. B.L No' => 'BILL-BL',
        'B.E No'       => 'BILL-BE',
        'B.E Date'     => '04/01/2026',
        'Invoice No'   => 'BILL-INV',
        'Invoice Date' => '06/01/2026',
    ];

    private const PRINTED_FROM_JOB = [
        'P/O No'       => 'JOB-PO',
        'Mate Code'    => 'JOB-MATE',
        'Quantity'     => '9.00 PKG',
        'Weight'       => '12.50 MT',
        'MAWB. B.L No' => 'JOB-BL',
        'B.E No'       => 'C-826105',
        'B.E Date'     => '04/02/2026',
        'Invoice No'   => 'JOB-INV',
        'Invoice Date' => '08/02/2026',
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
        $cells = $this->cells($this->printed($this->bill($this->job(self::JOB_VALUES), self::BILL_VALUES)));

        $this->assertEquals(self::PRINTED_FROM_JOB, array_intersect_key($cells, self::PRINTED_FROM_JOB));
    }

    public function test_a_value_typed_on_the_job_prints_on_a_bill_saved_without_it(): void
    {
        $cells = $this->cells($this->printed($this->bill($this->job(self::JOB_VALUES))));

        $this->assertEquals(self::PRINTED_FROM_JOB, array_intersect_key($cells, self::PRINTED_FROM_JOB));
    }

    public function test_the_bills_value_prints_when_the_job_has_none(): void
    {
        $job = $this->job(['po_no' => '   ', 'pack_quantity' => 0, 'gross_weight' => 0]);

        $cells = $this->cells($this->printed($this->bill($job, self::BILL_VALUES)));

        $this->assertEquals(self::PRINTED_FROM_BILL, array_intersect_key($cells, self::PRINTED_FROM_BILL));
    }

    public function test_the_jobs_mawb_number_prints_before_the_bills_number(): void
    {
        $job = $this->job(['mbl_mawb_no' => 'JOB-MAWB', 'hbi_hawb_no' => 'JOB-HAWB']);

        $cells = $this->cells($this->printed($this->bill($job, self::BILL_VALUES)));

        $this->assertSame('JOB-MAWB', $cells['MAWB. B.L No']);
    }

    public function test_the_jobs_hawb_number_prints_only_when_there_is_no_other(): void
    {
        $job = $this->job(['hbi_hawb_no' => 'JOB-HAWB']);

        $this->assertSame('JOB-HAWB', $this->cells($this->printed($this->bill($job)))['MAWB. B.L No']);

        $job = $this->job(['job_no' => 'JOB-2', 'hbi_hawb_no' => 'JOB-HAWB']);
        $bill = $this->bill($job, ['bill_no' => '0002/EXA/CTG/2026', 'bill_serial' => 2, 'bl_ref' => 'BILL-MAWB']);

        $this->assertSame('BILL-MAWB', $this->cells($this->printed($bill))['MAWB. B.L No']);
    }

    public function test_another_format_does_not_print_the_hawb_number(): void
    {
        $bill = $this->bill($this->job(['hbi_hawb_no' => 'JOB-HAWB']), [], 'bat');

        $this->assertStringNotContainsString('JOB-HAWB', $this->printed($bill));
    }

    public function test_the_jobs_lc_and_lca_numbers_print_on_a_bill_saved_without_them(): void
    {
        $job = $this->job(['lc_no' => 'JOB-LC', 'lca_no' => 'JOB-LCA']);

        $this->assertSame('JOB-LC / JOB-LCA', $this->lcNo($this->printed($this->bill($job))));
    }

    public function test_the_bills_lc_and_lca_numbers_print_when_the_job_has_none(): void
    {
        $bill = $this->bill($this->job(), ['lc_no' => 'BILL-LC', 'lc_ref' => 'BILL-LCA']);

        $this->assertSame('BILL-LC / BILL-LCA', $this->lcNo($this->printed($bill)));
    }

    public function test_the_header_check_shows_what_the_print_shows(): void
    {
        $job = $this->job(['po_no' => 'JOB-PO', 'hbi_hawb_no' => 'JOB-HAWB']);
        $bill = $this->bill($job);

        foreach ([$this->headerFields($job, $bill), $this->headerFields($job)] as $fields) {
            $this->assertSame('JOB-PO', $fields['po_no']['value']);
            $this->assertSame('JOB-HAWB', $fields['bl_no']['value']);
        }
    }

    public function test_printing_changes_nothing_on_the_saved_bill(): void
    {
        $bill = $this->bill($this->job(self::JOB_VALUES), self::BILL_VALUES);
        $before = (array) DB::table('chevron_bills')->find($bill->id);

        $this->printed($bill);

        $this->assertSame($before, (array) DB::table('chevron_bills')->find($bill->id));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function job(array $attributes = []): ChevronJob
    {
        return ChevronJob::create($attributes + ['job_no' => 'JOB-1', 'branch_id' => self::BRANCH, 'party_name' => 'Padma Ltd']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function bill(ChevronJob $job, array $attributes = [], string $format = 'padma'): ChevronBill
    {
        $customer = ChevronCustomer::firstOrCreate(['customer_id' => 'C1'], ['name' => 'Padma Ltd', 'bill_format' => $format]);

        return ChevronBill::create($attributes + [
            'bill_no'   => '0001/PAD/CTG/2026', 'bill_serial' => 1, 'branch_id' => self::BRANCH, 'bill_type' => 'C&F',
            'bill_date' => '2026-12-20', 'job_id' => $job->id, 'customer_id' => $customer->id,
            'sub_total' => 500, 'total_payable' => 500, 'net_payable' => 500, 'advance_amount' => 0, 'due_amount' => 500,
        ]);
    }

    private function printed(ChevronBill $bill): string
    {
        return $this->get(route('chevron.cnf.bills.print', ['bill' => $bill->id]))->assertOk()->getContent();
    }

    /**
     * The LC No of the PADMA bill head.
     */
    private function lcNo(string $html): string
    {
        preg_match('#<span>LC No:</span>(.*?)</div>#s', $html, $match);

        return trim($match[1]);
    }

    /**
     * The shipment box of the PADMA print.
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

        foreach ($xpath->query('//tbody[@class="info"]//td[@class="label"]') as $label) {
            $cells[rtrim($label->textContent, ' :')] = trim($xpath->query('following-sibling::td[1]', $label)->item(0)->textContent);
        }

        return $cells;
    }

    /**
     * @return array<string, array<string, mixed>> the header check of the bill form, by field key
     */
    private function headerFields(ChevronJob $job, ?ChevronBill $bill = null): array
    {
        $query = array_filter(['job_id' => $job->id, 'bill_id' => $bill?->id, 'customer_id' => $bill ? null : ChevronCustomer::value('id')]);
        $response = $this->getJson(route('chevron.cnf.bills.job-header', $query))->assertOk();

        return collect($response->json('fields'))->keyBy('key')->all();
    }
}
