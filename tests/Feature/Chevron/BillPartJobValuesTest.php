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
 * A partial job's bill reads the details the part job lacks from its parent (context/plans/094, 131).
 */
class BillPartJobValuesTest extends AuditTestCase
{
    private const BRANCH = 6;

    private const PARENT_VALUES = [
        'goods_name'      => 'STEAM COIL',
        'pack_quantity'   => 1,
        'pack_unit'       => 'BOX',
        'gross_weight'    => 451,
        'lc_no'           => '3085250113739',
        'be_no'           => 'C-1329985',
        'be_date'         => '2026-11-10',
        'invoice_no'      => 'ESPL-22',
        'mbl_mawb_no'     => 'PARENT-MAWB',
        'invoice_value_1' => 10151,
        'currency_type'   => 'USD',
        'currency_rate'   => 123.55,
        'etb_date'        => '2026-11-12',

        'assessable_value'           => 1279398.12,
        'invoice_value_2'            => 1254189.55,
        'original_doc_received_date' => '2026-11-03',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createModelTables('', 'Accounting', 'Chevron');
        $this->addAuditColumns();
        Schema::table('chevron_customers', fn (Blueprint $table) => $table->decimal('advance_balance', 15, 2)->default(0));
        Schema::table('chevron_jobs', function (Blueprint $table) {
            $table->unsignedBigInteger('parent_job_id')->nullable();
            $table->unsignedSmallInteger('partial_seq')->nullable();
        });

        DB::table('companies')->insert(['id' => 1, 'name' => 'Chevron Lines', 'slug' => 'chevron-lines', 'type' => 'cnf']);
        DB::table('chevron_branches')->insert(['id' => self::BRANCH, 'name' => 'Chittagong', 'code' => 'CTG']);
        $this->signIn('karim', 1, 'chevron-lines', 'cnf', 'active_branch_id', self::BRANCH);
    }

    public function test_the_job_search_gives_a_blank_part_job_its_parents_values(): void
    {
        $found = $this->search($this->partJob($this->job(self::PARENT_VALUES)));

        $this->assertSame('JOB-1_PJ', $found['job_no']);
        $this->assertEquals(1279398.12, $found['assessable_value']);
        $this->assertEquals(1254189.55, $found['invoice_value_bdt']);
    }

    public function test_the_part_jobs_own_details_win_over_the_parents(): void
    {
        $part = $this->partJob($this->job(self::PARENT_VALUES), [
            'be_no'            => 'C-PART', 'pack_quantity' => 3, 'pack_unit' => 'CTN', 'bl_no' => 'PART-BL',
            'assessable_value' => 500, 'currency_type' => 'EUR', 'currency_rate' => 140,
        ]);

        $this->assertEquals(500, $this->search($part)['assessable_value']);

        $cells = $this->cells($this->printed($this->bill($part)));

        $this->assertSame('C-PART', $cells['B.E No']);
        $this->assertSame('3.00 CTN', $cells['Quantity']);
        $this->assertSame('PART-BL', $cells['MAWB. B.L No'], 'The part job has its own B/L No, so the parent gives no MAWB No.');
        $this->assertSame('140.00', $cells['EUR Rate']);
        $this->assertSame('STEAM COIL', $cells['Description of Goods']);
    }

    public function test_a_saved_blank_bill_of_a_part_job_prints_the_parents_details_and_stays_blank(): void
    {
        $bill = $this->bill($this->partJob($this->job(self::PARENT_VALUES)));
        $before = (array) DB::table('chevron_bills')->find($bill->id);

        $html = $this->printed($bill);
        $cells = $this->cells($html);

        $this->assertSame('STEAM COIL', $cells['Description of Goods']);
        $this->assertSame('1.00 BOX', $cells['Quantity']);
        $this->assertSame('451.00 KG', $cells['Weight']);
        $this->assertStringContainsString('<span class="bill-meta-value">3085250113739</span>', $html);
        $this->assertSame('C-1329985', $cells['B.E No']);
        $this->assertSame('10 Nov 2026', $cells['B.E Date']);
        $this->assertSame('ESPL-22', $cells['Invoice No']);
        $this->assertSame('PARENT-MAWB', $cells['MAWB. B.L No']);
        $this->assertSame('10,151.00', $cells['Invoice Value']);
        $this->assertSame('123.55', $cells['USD Rate']);
        $this->assertSame('12 Nov 2026', $cells['ETB Date']);
        $this->assertSame($before, (array) DB::table('chevron_bills')->find($bill->id));
    }

    public function test_a_value_changed_on_the_parent_shows_on_the_part_jobs_bill(): void
    {
        $parent = $this->job(self::PARENT_VALUES);
        $bill = $this->bill($this->partJob($parent));
        $this->assertSame('C-1329985', $this->cells($this->printed($bill))['B.E No']);

        $parent->update(['be_no' => 'C-777777', 'pack_quantity' => 4, 'pack_unit' => 'CTN']);
        $cells = $this->cells($this->printed($bill));

        $this->assertSame('C-777777', $cells['B.E No']);
        $this->assertSame('4.00 CTN', $cells['Quantity']);
    }

    public function test_a_customer_format_fills_the_blanks_but_keeps_the_part_jobs_own_bl_number(): void
    {
        $bill = $this->bill($this->partJob($this->job(self::PARENT_VALUES), ['bl_no' => '177116048691']), [], 'renata');

        $html = $this->printed($bill);

        $this->assertStringContainsString('C-1329985', $html);
        $this->assertStringContainsString('STEAM COIL', $html);
        $this->assertStringContainsString('177116048691', $html);
        $this->assertStringNotContainsString('PARENT-MAWB', $html);
    }

    public function test_the_header_check_shows_what_the_part_jobs_bill_prints(): void
    {
        $part = $this->partJob($this->job(self::PARENT_VALUES));
        $bill = $this->bill($part, [], 'nevian');

        foreach ([['job_id' => $part->id], ['job_id' => $part->id, 'bill_id' => $bill->id]] as $query) {
            $fields = collect($this->getJson(route('chevron.cnf.bills.job-header', $query))->assertOk()->json('fields'))->keyBy('key');

            $this->assertSame('C-1329985', $fields['be_no']['value']);
            $this->assertSame('12 Nov 2026', $fields['etb_date']['value']);
            $this->assertSame('03 Nov 2026', $fields['original_doc_received_date']['value']);
        }
    }

    public function test_a_job_without_a_parent_reads_nothing_from_another_job(): void
    {
        $this->job(self::PARENT_VALUES);
        $unlinked = $this->job([], 'JOB-1_PJ1');

        $cells = $this->cells($this->printed($this->bill($unlinked)));

        $this->assertNull($this->search($unlinked)['assessable_value']);
        $this->assertSame('', $cells['B.E No']);
        $this->assertSame('', $cells['Description of Goods']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function job(array $attributes = [], string $jobNo = 'JOB-1'): ChevronJob
    {
        return ChevronJob::create($attributes + ['job_no' => $jobNo, 'branch_id' => self::BRANCH, 'party_name' => 'Example Co. Ltd']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function partJob(ChevronJob $parent, array $attributes = []): ChevronJob
    {
        $part = $this->job($attributes, $parent->job_no.'_PJ');
        $part->forceFill(['parent_job_id' => $parent->id, 'partial_seq' => 1])->save();

        return $part;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function bill(ChevronJob $job, array $attributes = [], ?string $format = null): ChevronBill
    {
        $customer = ChevronCustomer::create(['customer_id' => 'C1', 'name' => 'Example Co. Ltd', 'bill_format' => $format]);

        return ChevronBill::create($attributes + [
            'bill_no'   => '0001/EXA/CTG/2026', 'bill_serial' => 1, 'branch_id' => self::BRANCH, 'bill_type' => 'Transport',
            'bill_date' => '2026-12-27', 'job_id' => $job->id, 'customer_id' => $customer->id,
            'sub_total' => 500, 'total_payable' => 500, 'net_payable' => 500, 'advance_amount' => 0, 'due_amount' => 500,
        ]);
    }

    /**
     * @return array<string, mixed> the job as the bill form's job search gives it
     */
    private function search(ChevronJob $job): array
    {
        $found = $this->getJson(route('chevron.cnf.bills.search-jobs', ['q' => $job->job_no]))->assertOk()->json();

        return collect($found)->firstWhere('id', $job->id);
    }

    private function printed(ChevronBill $bill): string
    {
        return $this->get(route('chevron.cnf.bills.print', $bill->id))->assertOk()->getContent();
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
}
