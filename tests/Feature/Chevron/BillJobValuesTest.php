<?php

namespace Tests\Feature\Chevron;

use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronJob;
use App\Services\Chevron\BillFormats;
use App\Services\Chevron\BillHeaderFields;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Audit\AuditTestCase;

/**
 * A bill keeps no value of its job (context/plans/131). Every print, the view page, the list and the commission read the
 * job, so an edit of the job shows on its bills.
 */
class BillJobValuesTest extends AuditTestCase
{
    private const BRANCH = 6;

    private const BEFORE = [
        'goods_name'       => 'COTTON YARN', 'lc_no' => 'LC-1001', 'be_no' => 'C-1002', 'invoice_no' => 'INV-1003', 'bl_no' => 'BL-1004',
        'po_no'            => 'PO-1005', 'mate_code' => 'MATE-1006', 'pack_quantity' => 1007, 'gross_weight' => 1008, 'currency_rate' => 1009,
        'assessable_value' => 1010, 'invoice_value_1' => 1011, 'invoice_value_2' => 1012,
    ];

    private const AFTER = [
        'goods_name'       => 'WOOLLEN YARN', 'lc_no' => 'LC-2001', 'be_no' => 'C-2002', 'invoice_no' => 'INV-2003', 'bl_no' => 'BL-2004',
        'po_no'            => 'PO-2005', 'mate_code' => 'MATE-2006', 'pack_quantity' => 2007, 'gross_weight' => 2008, 'currency_rate' => 2009,
        'assessable_value' => 2010, 'invoice_value_1' => 2011, 'invoice_value_2' => 2012,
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
            // The other columns of the test tables are text, and the list sorts this one as a number
            $table->decimal('assessable_value', 15, 2)->nullable()->change();
        });

        DB::table('companies')->insert(['id' => 1, 'name' => 'Chevron Lines', 'slug' => 'chevron-lines', 'type' => 'cnf']);
        DB::table('chevron_branches')->insert(['id' => self::BRANCH, 'name' => 'Chittagong', 'code' => 'CTG']);
        $this->signIn('karim', 1, 'chevron-lines', 'cnf', 'active_branch_id', self::BRANCH);
    }

    public function test_a_bill_has_no_column_for_a_value_of_its_job(): void
    {
        $this->assertSame([], array_values(array_intersect(array_keys(ChevronBill::FROM_JOB), (new ChevronBill)->getFillable())));
        $this->assertNull((new ChevronBill)->be_no, 'A bill without a job has nothing to read.');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function prints(): array
    {
        $codes = array_keys(BillFormats::options());

        return array_combine($codes, array_map(fn (string $code) => [$code], $codes));
    }

    #[DataProvider('prints')]
    public function test_an_edit_of_the_job_shows_on_the_print(string $format): void
    {
        $job = $this->job(self::BEFORE);
        // Some prints show the invoice value in BDT only as the base of the commission
        $bill = $this->bill($job, ['commission_on' => 'INVOICE VALUE', 'commission_rate' => 1, 'commission_amount' => 10.12], $format);

        $this->assertPrints($format, $this->printed($bill), self::BEFORE, self::AFTER);

        $job->update(self::AFTER);

        $this->assertPrints($format, $this->printed($bill), self::AFTER, self::BEFORE);
    }

    public function test_an_edit_of_the_job_shows_on_the_view_page(): void
    {
        $job = $this->job(self::BEFORE);
        $bill = $this->bill($job);
        $page = fn () => $this->get(route('chevron.cnf.bills.show', $bill))->assertOk();
        $shown = fn (array $values): array => array_map($this->shown(...), array_values($values));

        $page()->assertSee($shown(self::BEFORE));

        $job->update(self::AFTER);

        $page()->assertSee($shown(self::AFTER))->assertDontSee($shown(self::BEFORE));
    }

    public function test_the_list_shows_searches_and_sorts_by_the_values_of_the_job(): void
    {
        $main = $this->job(['job_no' => 'JOB-1', 'be_no' => 'C-200', 'invoice_no' => 'INV-B', 'assessable_value' => 2000]);
        $this->bill($main, ['bill_no' => 'B-MAIN']);
        // Reads the B/E No and value of its main job, and has its own Invoice No
        $this->bill($this->partialOf($main, ['invoice_no' => 'INV-C']), ['bill_no' => 'B-PARTIAL']);
        $this->bill($this->job(['job_no' => 'JOB-2', 'be_no' => 'C-100', 'invoice_no' => 'INV-A', 'assessable_value' => 10000]), ['bill_no' => 'B-OTHER']);

        $this->assertEqualsCanonicalizing([
            ['B-MAIN', 'C-200', 'INV-B', '2,000.00'],
            ['B-PARTIAL', 'C-200', 'INV-C', '2,000.00'],
            ['B-OTHER', 'C-100', 'INV-A', '10,000.00'],
        ], array_map(fn (array $row) => [$row['bill_no'], $row['be_no'], $row['invoice_no'], $row['assessable_value']], $this->rows()));

        $this->assertEqualsCanonicalizing(['B-MAIN', 'B-PARTIAL'], $this->billNos(['be_no' => 'C-20']));
        $this->assertSame(['B-PARTIAL'], $this->billNos(['invoice_no' => 'INV-C']));
        $this->assertSame([], $this->billNos(['be_no' => 'C-999']));

        $this->assertSame(['B-OTHER', 'B-MAIN', 'B-PARTIAL'], $this->billNos([], 'invoice_no', 'asc'));
        $this->assertSame(['B-PARTIAL', 'B-MAIN', 'B-OTHER'], $this->billNos([], 'invoice_no', 'desc'));
        $this->assertSame('B-OTHER', $this->billNos([], 'be_no', 'asc')[0]);
        $this->assertSame('B-OTHER', $this->billNos([], 'assessable_value', 'desc')[0], 'Sorted as a number, not as text.');

        $main->update(['be_no' => 'C-050']);

        $this->assertSame('B-OTHER', $this->billNos([], 'be_no', 'desc')[0]);
        $this->assertEqualsCanonicalizing(['B-MAIN', 'B-PARTIAL'], $this->billNos(['be_no' => 'C-050']));
    }

    public function test_saving_takes_the_commission_base_from_the_job_and_ignores_posted_values(): void
    {
        $main = $this->job(['be_no' => 'C-1', 'assessable_value' => 100000, 'invoice_value_2' => 200000]);

        foreach (['the job' => $main, 'a partial job reads its main job' => $this->partialOf($main)] as $case => $job) {
            foreach (['ASSESSABLE' => 1000, 'INVOICE VALUE' => 2000] as $base => $commission) {
                ChevronBill::query()->delete();

                $this->post(route('chevron.cnf.bills.store'), $this->payload($job, ['commission_on' => $base]))
                    ->assertSessionHasNoErrors()->assertRedirect(route('chevron.cnf.bills.index'));

                $bill = ChevronBill::sole();
                $this->assertEquals($commission, $bill->commission_amount, "{$case}, {$base}");
                $this->assertEquals(500 + $commission, $bill->net_payable);
                $this->assertSame('C-1', $bill->be_no);
            }
        }
    }

    public function test_the_saved_commission_changes_only_when_the_bill_is_saved_again(): void
    {
        $job = $this->job(['assessable_value' => 100000]);
        $this->post(route('chevron.cnf.bills.store'), $this->payload($job))->assertSessionHasNoErrors();
        $bill = ChevronBill::sole();

        $job->update(['assessable_value' => 300000]);

        $this->assertEquals(1000, $bill->fresh()->commission_amount);
        $this->assertEquals(300000, $bill->fresh()->assessable_value);

        $this->put(route('chevron.cnf.bills.update', $bill), $this->payload($job))->assertSessionHasNoErrors();

        $this->assertEquals(3000, $bill->fresh()->commission_amount);
    }

    public function test_an_upload_fills_only_the_blank_fields_of_the_job(): void
    {
        $main = $this->job(['lc_no' => 'LC-1', 'be_no' => 'C-1']);

        $main->fillBlanksFromBill(['lc_no' => 'LC-9', 'goods_name' => ' YARN ', 'bl_no' => '0', 'be_date' => '2026-11-04', 'invoice_no' => null]);

        $main->refresh();
        $this->assertSame(['LC-1', 'YARN', null, null], [$main->lc_no, $main->goods_name, $main->bl_no, $main->invoice_no]);
        $this->assertSame('2026-11-04', $main->be_date->toDateString());

        $partial = $this->partialOf($main);
        $partial->fillBlanksFromBill(['lc_no' => 'lc-1', 'be_no' => 'C-2']);

        $partial->refresh();
        $this->assertSame([null, 'C-2'], [$partial->lc_no, $partial->be_no], 'A value of the main job is not repeated on the partial job.');
    }

    /**
     * @param  array<string, mixed>  $expected  the job's values now
     * @param  array<string, mixed>  $gone  the job's values that must not print
     */
    private function assertPrints(string $format, string $html, array $expected, array $gone): void
    {
        $printedBy = array_column(BillHeaderFields::fields(), 'printedBy', 'key');

        foreach (ChevronBill::FROM_JOB as $name => $column) {
            if (! isset($expected[$column])) {
                continue;
            }

            if (in_array($format, $printedBy[$name], true)) {
                $this->assertStringContainsString($this->shown($expected[$column]), $html, "The {$format} print shows {$name}.");
            }

            $this->assertStringNotContainsString($this->shown($gone[$column]), $html, "The {$format} print shows an old {$name}.");
        }
    }

    private function shown(string|int $value): string
    {
        return is_int($value) ? number_format($value, 2) : $value;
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
    private function partialOf(ChevronJob $main, array $attributes = []): ChevronJob
    {
        $partial = $this->job($attributes + ['job_no' => $main->job_no.'_PJ']);
        $partial->forceFill(['parent_job_id' => $main->id, 'partial_seq' => 1])->save();

        return $partial;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function bill(ChevronJob $job, array $attributes = [], ?string $format = null): ChevronBill
    {
        $customer = ChevronCustomer::firstOrCreate(['customer_id' => 'C1'], ['name' => 'Example Co. Ltd', 'bill_format' => $format]);

        return ChevronBill::create($attributes + [
            'bill_no'   => '0001/EXA/CTG/2026', 'bill_serial' => 1, 'branch_id' => self::BRANCH, 'bill_type' => 'C&F',
            'bill_date' => '2026-12-30', 'job_id' => $job->id, 'customer_id' => $customer->id,
            'sub_total' => 500, 'total_payable' => 500, 'net_payable' => 500, 'advance_amount' => 0, 'due_amount' => 500,
        ]);
    }

    /**
     * What the form sends, and values of the job that it does not send.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(ChevronJob $job, array $overrides = []): array
    {
        return $overrides + [
            'bill_type'     => 'C&F', 'bill_date' => '2026-12-30', 'job_id' => $job->id, 'sub_total' => 500,
            'commission_on' => 'ASSESSABLE', 'commission_rate' => 1,
            'be_no'         => 'POSTED', 'assessable_value' => 7, 'invoice_value_bdt' => 7,
        ];
    }

    private function printed(ChevronBill $bill): string
    {
        return $this->get(route('chevron.cnf.bills.print', $bill))->assertOk()->getContent();
    }

    /**
     * The rows of the bill list, asked for as the page does.
     *
     * @param  array<string, string>  $searches  by column
     * @return list<array<string, mixed>>
     */
    private function rows(array $searches = [], ?string $sortBy = null, string $direction = 'asc'): array
    {
        $names = ['bill_no', 'be_no', 'invoice_no', 'assessable_value'];
        $query = ['draw' => 1, 'start' => 0, 'length' => 100, 'columns' => array_map(fn (string $name) => [
            'data'   => $name, 'name' => $name, 'searchable' => 'true', 'orderable' => 'true',
            'search' => ['value' => $searches[$name] ?? '', 'regex' => 'false'],
        ], $names)];

        if ($sortBy) {
            $query['order'] = [['column' => array_search($sortBy, $names, true), 'dir' => $direction]];
        }

        return $this->get(route('chevron.cnf.bills.index', $query), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data');
    }

    /**
     * @param  array<string, string>  $searches
     * @return list<string>
     */
    private function billNos(array $searches = [], ?string $sortBy = null, string $direction = 'asc'): array
    {
        return array_column($this->rows($searches, $sortBy, $direction), 'bill_no');
    }
}
