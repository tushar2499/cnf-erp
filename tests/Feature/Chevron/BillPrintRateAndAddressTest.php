<?php

namespace Tests\Feature\Chevron;

use App\Helpers\NumberHelper;
use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronJob;
use App\Models\Chevron\ChevronSupplier;
use App\Services\Chevron\BillFormats;
use App\Services\Chevron\BillHeaderFields;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Audit\AuditTestCase;

/**
 * The bill prints of context/plans/152: the whole currency rate, the Healthcare shipment reference and the job's
 * address on the Reckitt print.
 */
class BillPrintRateAndAddressTest extends AuditTestCase
{
    private const BRANCH = 6;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createModelTables('', 'Accounting', 'Chevron');
        $this->addAuditColumns();
        Schema::table('chevron_customers', fn (Blueprint $table) => $table->decimal('advance_balance', 15, 2)->default(0));
        // The app sets the parent link itself, so the model does not list it as fillable.
        Schema::table('chevron_jobs', fn (Blueprint $table) => $table->unsignedBigInteger('parent_job_id')->nullable());

        DB::table('companies')->insert(['id' => 1, 'name' => 'Chevron Lines', 'slug' => 'chevron-lines', 'type' => 'cnf']);
        DB::table('chevron_branches')->insert(['id' => self::BRANCH, 'name' => 'Chittagong', 'code' => 'CTG']);
        $this->signIn('karim', 1, 'chevron-lines', 'cnf', 'active_branch_id', self::BRANCH);
    }

    /**
     * @return array<string, array{0: mixed, 1: string}>
     */
    public static function rates(): array
    {
        return [
            'four decimals'          => ['124.1234', '124.1234'],
            'three decimals'         => ['124.1230', '124.123'],
            'two decimals'           => ['123.5500', '123.55'],
            'one decimal'            => ['124.5000', '124.50'],
            'none'                   => ['120.0000', '120.00'],
            'a zero inside is kept'  => ['100.0050', '100.005'],
            'thousands are grouped'  => ['1234.5000', '1,234.50'],
            'a number, not a string' => [119.75, '119.75'],
        ];
    }

    #[DataProvider('rates')]
    public function test_a_rate_is_written_with_every_decimal_and_at_least_two(mixed $rate, string $written): void
    {
        $this->assertSame($written, NumberHelper::rate($rate));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function printsWithARate(): array
    {
        $codes = ['general', 'dbl-pharma', 'everest', 'healthcare-group', 'nevian', 'renata', 'smc', 'syngenta'];

        return array_combine($codes, array_map(fn (string $code) => [$code], $codes));
    }

    #[DataProvider('printsWithARate')]
    public function test_every_print_with_a_rate_shows_all_of_it(string $code): void
    {
        $bill = $this->bill($code, $this->job(['currency_type' => 'USD', 'currency_rate' => '124.1234']));

        $this->assertStringContainsString('124.1234', $this->printed($bill, $code));
    }

    public function test_the_print_list_with_a_rate_is_the_one_of_the_header_fields(): void
    {
        $field = collect(BillHeaderFields::fields())->firstWhere('key', 'currency_rate');

        $this->assertEqualsCanonicalizing(array_keys(self::printsWithARate()), $field['printedBy']);
    }

    public function test_the_header_check_shows_the_whole_rate(): void
    {
        $rows = collect(BillHeaderFields::check($this->job(['currency_rate' => '124.1234']), null))->keyBy('key');

        $this->assertSame('124.1234', $rows['currency_rate']['value']);
    }

    public function test_healthcare_prints_the_whole_shipment_reference(): void
    {
        $job = $this->job([
            'supplier_id'       => ChevronSupplier::create(['name' => 'Delta Mills', 'address' => 'Dock Road'])->id,
            'goods_name'        => 'Raw Material', 'pack_quantity' => '12', 'pack_unit' => 'CTN',
            'bl_no'             => 'BL-1122', 'bl_date' => '2026-11-02',
            'gross_weight'      => '451', 'chargeable_weight' => '460.5', 'gross_weight_unit' => 'KGS',
            'be_no'             => 'BE-33', 'be_date' => '2026-11-03', 'invoice_no' => 'INV-44', 'invoice_date' => '2026-11-04',
            'lc_no'             => 'LC-55', 'currency_type' => 'USD', 'invoice_value_1' => '1000', 'currency_rate' => '124.1234',
            'assessable_value'  => '124123.4', 'arrived_date' => '2026-11-05', 'original_doc_received_date' => '2026-11-06',
            'etb_date'          => '2026-11-07', 'delivery_date' => '2026-11-08',
        ]);

        $text = $this->printed($this->bill('healthcare-group', $job), 'healthcare-group');

        $this->assertStringContainsString(
            'Shipment reference.'
            .' Supplier: Delta Mills Quantity: 12.00 CTN'
            .' Name of Item: Raw Material'
            .' BL No: BL-1122 Date: 02 Nov 2026'
            .' Gross Weight: 451.00 KGS Chargeable Weight: 460.50 KGS'
            .' Bill of entry No: BE-33 Date: 03 Nov 2026'
            .' Invoice Number: INV-44 Date: 04 Nov 2026'
            .' LC NO: LC-55'
            .' Invoice value: USD= 1,000.00 RATE: 124.1234 Assessable value in BDT: 124,123.40'
            .' Shpt arrived: 05 Nov 2026 Document received date: 06 Nov 2026'
            .' ETB: 07 Nov 2026 Delivery date: 08 Nov 2026',
            $text
        );
    }

    public function test_healthcare_leaves_a_value_the_job_lacks_blank(): void
    {
        $text = $this->printed($this->bill('healthcare-group', $this->job(['chargeable_weight' => '0'])), 'healthcare-group');

        $this->assertStringContainsString('Supplier: Quantity: Name of Item: BL No: Date: Gross Weight: Chargeable Weight: Bill of entry No:', $text);
    }

    public function test_healthcare_takes_the_supplier_and_chargeable_weight_of_the_main_job_on_a_partial_job(): void
    {
        $parent = $this->job([
            'supplier_id'       => ChevronSupplier::create(['name' => 'Omega Traders', 'address' => 'Dock Road'])->id,
            'chargeable_weight' => '88.25',
        ]);
        $partial = $this->job(['job_no' => 'JOB-1_PJ']);
        $partial->forceFill(['parent_job_id' => $parent->id])->save();

        $text = $this->printed($this->bill('healthcare-group', $partial), 'healthcare-group');

        $this->assertStringContainsString('Supplier: Omega Traders', $text);
        $this->assertStringContainsString('Chargeable Weight: 88.25 KG', $text);
    }

    public function test_reckitt_prints_the_address_of_the_job(): void
    {
        $customer = $this->customer('reckitt');
        $job = $this->job(['customer_id' => $customer->id, 'party_address' => 'Plant Road, Gazipur']);

        $text = $this->printed($this->bill('reckitt', $job, $customer), 'reckitt');

        $this->assertStringContainsString('Plant Road, Gazipur', $text);
        $this->assertStringNotContainsString('Head Office Road', $text);
        $this->assertStringContainsString('BIN:001035855-0505', $text);
    }

    public function test_reckitt_prints_the_customers_address_when_the_job_has_none(): void
    {
        $customer = $this->customer('reckitt');
        $job = $this->job(['customer_id' => $customer->id, 'party_address' => '  ']);

        $this->assertStringContainsString('Head Office Road', $this->printed($this->bill('reckitt', $job, $customer), 'reckitt'));
    }

    public function test_reckitt_prints_the_main_jobs_address_on_a_partial_job_without_one(): void
    {
        $customer = $this->customer('reckitt');
        $parent = $this->job(['customer_id' => $customer->id, 'party_address' => 'Main Job Road']);
        $partial = $this->job(['job_no' => 'JOB-1_PJ', 'customer_id' => $customer->id]);
        $partial->forceFill(['parent_job_id' => $parent->id])->save();

        $this->assertStringContainsString('Main Job Road', $this->printed($this->bill('reckitt', $partial, $customer), 'reckitt'));
    }

    public function test_reckitt_never_prints_the_address_of_another_partys_job(): void
    {
        $customer = $this->customer('reckitt');
        $job = $this->job(['customer_id' => $customer->id + 100, 'party_address' => 'Another Party Road']);

        $text = $this->printed($this->bill('reckitt', $job, $customer), 'reckitt');

        $this->assertStringContainsString('Head Office Road', $text);
        $this->assertStringNotContainsString('Another Party Road', $text);
    }

    public function test_another_print_keeps_the_customers_address(): void
    {
        $customer = $this->customer('reckitt');
        $bill = $this->bill('reckitt', $this->job(['customer_id' => $customer->id, 'party_address' => 'Plant Road']), $customer);

        foreach (array_diff(array_keys(BillFormats::options()), ['reckitt']) as $code) {
            $text = $this->printed($bill, $code);

            $this->assertStringContainsString('Head Office Road', $text, $code);
            $this->assertStringNotContainsString('Plant Road', $text, $code);
        }
    }

    public function test_the_header_check_shows_reckitt_the_job_address_and_points_at_the_job_form(): void
    {
        $customer = $this->customer('reckitt');
        $job = $this->job(['customer_id' => $customer->id, 'party_address' => 'Plant Road']);

        $address = collect(BillHeaderFields::check($job, null, $customer))->firstWhere('key', 'party_address');

        $this->assertSame(['Plant Road', null, 'Party Address'], [$address['value'], $address['customer_label'], $address['job_label']]);

        $other = collect(BillHeaderFields::check($job, null, $this->customer('renata')))->firstWhere('key', 'party_address');

        $this->assertSame('Address', $other['customer_label']);
    }

    /**
     * Beximco prints the supplier only when the job has one (context/plans/113), so a blank one is not reported there.
     */
    public function test_a_blank_supplier_is_reported_for_healthcare_and_not_for_beximco(): void
    {
        $job = $this->job([]);
        $supplier = fn (string $format): array => collect(BillHeaderFields::check($job, null, $this->customer($format)))->firstWhere('key', 'supplier');

        $this->assertContains('healthcare-group', $supplier('healthcare-group')['printed_by']);
        $this->assertNotContains('beximco', $supplier('beximco')['printed_by']);
    }

    private function customer(string $format): ChevronCustomer
    {
        return ChevronCustomer::create([
            'customer_id' => 'C'.(ChevronCustomer::count() + 1), 'name' => 'Example Co. Ltd '.(ChevronCustomer::count() + 1),
            'address'     => 'Head Office Road', 'bill_format' => $format,
        ]);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function job(array $values): ChevronJob
    {
        return ChevronJob::create($values + ['job_no' => 'JOB-1', 'branch_id' => self::BRANCH]);
    }

    private function bill(string $format, ChevronJob $job, ?ChevronCustomer $customer = null): ChevronBill
    {
        return ChevronBill::create([
            'bill_no'     => '0001/EXA/CTG/2026', 'bill_serial' => 1, 'branch_id' => self::BRANCH, 'bill_type' => 'C&F', 'bill_date' => '2026-12-08',
            'customer_id' => ($customer ?? $this->customer($format === 'general' ? 'renata' : $format))->id, 'job_id' => $job->id,
        ]);
    }

    /**
     * The words of the sheet of a print: no toolbar, head, styles or tags, single spaces.
     */
    private function printed(ChevronBill $bill, string $format): string
    {
        $html = $this->get(route('chevron.cnf.bills.print', ['bill' => $bill->id, 'format' => $format]))->assertOk()->getContent();
        $sheet = substr($html, (int) strpos($html, '<div class="on-pad">'));
        $sheet = (string) preg_replace('~<(script|style)\b.*?</\1>~s', ' ', $sheet);
        $text = html_entity_decode((string) preg_replace('/<[^>]+>/', ' ', $sheet), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
