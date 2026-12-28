<?php

namespace Tests\Feature\Chevron;

use App\Http\Controllers\Chevron\BillController;
use App\Http\Requests\Chevron\Bill\IndexBillRequest;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronCustomerBillRule;
use App\Models\Chevron\ChevronCustomerCommissionRule;
use App\Models\Chevron\ChevronCustomerHeadAmount;
use App\Models\Chevron\ChevronJob;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The bill page shows the rules of the selected job's customer (context/plans/024 and 025): the notes, the commission
 * rule of each case and the fixed charges. It only reads them.
 */
class BillCustomerRulesTest extends TestCase
{
    private const TABLES = [
        'chevron_customer_head_amounts', 'chevron_customer_commission_rules', 'chevron_customer_bill_rules',
        'chevron_jobs', 'chevron_expense_heads', 'chevron_customers',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createSchema();
    }

    protected function tearDown(): void
    {
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_the_route_is_registered_next_to_the_other_fixed_bill_routes(): void
    {
        $this->assertStringEndsWith('/bills/customer-rules', route('chevron.cnf.bills.customer-rules'));
    }

    public function test_a_job_with_a_customer_gets_that_customers_rules_in_order(): void
    {
        $acme = $this->makeCustomer('Acme');
        $this->makeRule($acme, 0, 'Transport', 'LCL', '1500 per M/T');
        $this->makeRule($acme, 1, null, null, "Send with the challan\nKeep the copy");
        $job = $this->makeJob($acme->id, 'Acme');

        $data = $this->customerRules(['job_id' => $job->id]);

        $this->assertSame($acme->id, $data['customer_id']);
        $this->assertSame('Acme', $data['customer_name']);
        $this->assertSame([
            ['charge' => 'Transport', 'applies_when' => 'LCL', 'instruction' => '1500 per M/T'],
            ['charge' => null, 'applies_when' => null, 'instruction' => "Send with the challan\nKeep the copy"],
        ], $data['rules']);
    }

    public function test_rules_follow_the_saved_order_not_the_order_they_were_created_in(): void
    {
        $acme = $this->makeCustomer('Acme');
        $this->makeRule($acme, 2, 'Third', null, 'c');
        $this->makeRule($acme, 0, 'First', null, 'a');
        $this->makeRule($acme, 1, 'Second', null, 'b');

        $data = $this->customerRules(['job_id' => $this->makeJob($acme->id, 'Acme')->id]);

        $this->assertSame(['First', 'Second', 'Third'], array_column($data['rules'], 'charge'));
    }

    public function test_another_customers_rules_are_never_returned(): void
    {
        $acme = $this->makeCustomer('Acme');
        $other = $this->makeCustomer('Other');
        $this->makeRule($acme, 0, 'Mine', null, 'a');
        $this->makeRule($other, 0, 'Not mine', null, 'b');

        $data = $this->customerRules(['job_id' => $this->makeJob($acme->id, 'Acme')->id]);

        $this->assertSame(['Mine'], array_column($data['rules'], 'charge'));
    }

    public function test_a_job_without_a_link_finds_its_customer_by_one_exact_party_name(): void
    {
        $acme = $this->makeCustomer('Acme');
        $this->makeRule($acme, 0, 'Transport', null, '1500');
        $job = $this->makeJob(null, 'Acme');

        $data = $this->customerRules(['job_id' => $job->id]);

        $this->assertSame($acme->id, $data['customer_id']);
        $this->assertSame(['Transport'], array_column($data['rules'], 'charge'));
    }

    public function test_an_ambiguous_or_unknown_party_name_gives_no_customer_and_no_rules(): void
    {
        $first = $this->makeCustomer('Acme');
        $this->makeCustomer('Acme');
        $this->makeRule($first, 0, 'Transport', null, '1500');

        $ambiguous = $this->customerRules(['job_id' => $this->makeJob(null, 'Acme', 'JOB-2')->id]);
        $unknown = $this->customerRules(['job_id' => $this->makeJob(null, 'Nobody', 'JOB-3')->id]);

        foreach ([$ambiguous, $unknown] as $data) {
            $this->assertNull($data['customer_id']);
            $this->assertNull($data['customer_name']);
            $this->assertSame([], $data['rules']);
        }
    }

    public function test_a_customer_without_rules_is_still_named(): void
    {
        $acme = $this->makeCustomer('Acme');

        $data = $this->customerRules(['job_id' => $this->makeJob($acme->id, 'Acme')->id]);

        $this->assertSame($acme->id, $data['customer_id']);
        $this->assertSame([], $data['rules']);
    }

    public function test_no_job_or_a_missing_job_gives_an_empty_answer(): void
    {
        $this->makeRule($this->makeCustomer('Acme'), 0, 'Transport', null, '1500');

        foreach ([[], ['job_id' => 999]] as $query) {
            $data = $this->customerRules($query);

            $this->assertNull($data['customer_id']);
            $this->assertSame([], $data['rules']);
            $this->assertSame([], $data['commission']);
            $this->assertSame([], $data['charges']);
        }
    }

    public function test_the_commission_rule_of_each_case_comes_in_words_in_the_order_the_customer_wrote_them(): void
    {
        $acme = $this->makeCustomer('Acme');
        $this->makeCommissionLine($acme, 0, 'Raw', 0.4);
        $this->makeCommissionLine($acme, 1, null, 0.25, 3000);
        $this->makeCommissionLine($acme, 2, ' Diagnostics ', null, null, 5000);
        $this->makeCommissionLine($this->makeCustomer('Other'), 0, null, 9);

        $data = $this->customerRules(['job_id' => $this->makeJob($acme->id, 'Acme')->id]);

        $this->assertSame([
            ['case' => 'Raw', 'text' => '0.40% of invoice value'],
            ['case' => null, 'text' => '0.25% of invoice value, minimum 3,000'],
            ['case' => 'Diagnostics', 'text' => 'Fixed 5,000'],
        ], $data['commission']);
    }

    public function test_the_fixed_charges_come_with_the_head_id_name_case_amount_and_note_and_never_another_customers(): void
    {
        $acme = $this->makeCustomer('Acme');
        DB::table('chevron_expense_heads')->insert([['id' => 1, 'name' => 'Customs Bill'], ['id' => 2, 'name' => 'Labour charge']]);
        $this->makeCharge($acme, 0, 1, 5000);
        $this->makeCharge($acme, 1, 2, 500, 'LCL', 'per container');
        $this->makeCharge($this->makeCustomer('Other'), 0, 1, 99999);

        $data = $this->customerRules(['job_id' => $this->makeJob($acme->id, 'Acme')->id]);

        $this->assertEquals([
            ['expense_head_id' => 1, 'head' => 'Customs Bill', 'case' => null, 'amount' => 5000.0, 'basis_text' => null, 'vat_rate' => null, 'note' => null],
            ['expense_head_id' => 2, 'head' => 'Labour charge', 'case' => 'LCL', 'amount' => 500.0, 'basis_text' => null, 'vat_rate' => null, 'note' => 'per container'],
        ], $data['charges']);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array{customer_id: ?int, customer_name: ?string, rules: list<array<string, ?string>>}
     */
    private function customerRules(array $query): array
    {
        return app(BillController::class)->customerRules(IndexBillRequest::create('/', 'GET', $query))->getData(true);
    }

    private function makeCustomer(string $name): ChevronCustomer
    {
        return ChevronCustomer::create(['customer_id' => 'C'.(ChevronCustomer::count() + 1), 'name' => $name]);
    }

    private function makeRule(ChevronCustomer $customer, int $order, ?string $charge, ?string $when, string $then): ChevronCustomerBillRule
    {
        return ChevronCustomerBillRule::create([
            'customer_id'  => $customer->id,
            'sort_order'   => $order,
            'charge'       => $charge,
            'applies_when' => $when,
            'instruction'  => $then,
        ]);
    }

    private function makeCommissionLine(ChevronCustomer $customer, int $order, ?string $case, ?float $rate, ?float $minimum = null, ?float $fixed = null): void
    {
        ChevronCustomerCommissionRule::create([
            'customer_id'  => $customer->id, 'sort_order' => $order, 'case_label' => $case, 'base' => 'INVOICE VALUE',
            'rate'         => $rate, 'fixed_amount' => $fixed, 'min_amount' => $minimum, 'is_sliced' => false,
        ]);
    }

    public function test_a_charge_per_container_says_its_rate_how_it_is_counted_and_its_vat(): void
    {
        $customer = $this->makeCustomer('Acme');
        ChevronCustomerHeadAmount::create([
            'customer_id'  => $customer->id, 'sort_order' => 0, 'expense_head_id' => 1, 'case_label' => 'FCL', 'amount' => 3304.35,
            'charge_basis' => 'container', 'free_containers' => 1, 'vat_rate' => 15,
        ]);

        $charge = $this->customerRules(['job_id' => $this->makeJob($customer->id, 'Acme')->id])['charges'][0];

        $this->assertEquals(3304.35, $charge['amount']);
        $this->assertSame('per container after 1', $charge['basis_text']);
        $this->assertEquals(15, $charge['vat_rate']);
    }

    private function makeCharge(ChevronCustomer $customer, int $order, int $headId, float $amount, ?string $case = null, ?string $note = null): void
    {
        ChevronCustomerHeadAmount::create([
            'customer_id' => $customer->id, 'sort_order' => $order, 'expense_head_id' => $headId,
            'case_label'  => $case, 'amount' => $amount, 'note' => $note,
        ]);
    }

    private function makeJob(?int $customerId, string $partyName, string $jobNo = 'JOB-1'): ChevronJob
    {
        return ChevronJob::create(['job_no' => $jobNo, 'party_name' => $partyName, 'customer_id' => $customerId, 'branch_id' => 5]);
    }

    private function createSchema(): void
    {
        Schema::create('chevron_customers', function (Blueprint $table) {
            $table->id();
            $table->string('prefix', 20)->nullable();
            $table->string('code', 20)->nullable();
            $table->string('customer_id')->nullable();
            $table->string('name')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('chevron_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('job_no')->nullable();
            $table->string('party_name')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->timestamps();
        });

        Schema::create('chevron_customer_bill_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('chevron_customers')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('charge', 150)->nullable();
            $table->string('applies_when', 255)->nullable();
            $table->string('instruction', 500);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('chevron_expense_heads', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });

        Schema::create('chevron_customer_commission_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('chevron_customers')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('case_label', 100)->nullable();
            $table->string('base', 20);
            $table->decimal('up_to', 15, 2)->nullable();
            $table->decimal('rate', 8, 2)->nullable();
            $table->decimal('fixed_amount', 15, 2)->nullable();
            $table->boolean('is_sliced')->default(false);
            $table->decimal('min_amount', 15, 2)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('chevron_customer_head_amounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('chevron_customers')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->unsignedBigInteger('expense_head_id');
            $table->string('case_label', 100)->nullable();
            $table->decimal('amount', 15, 2);
            $table->string('charge_basis', 12)->default('consignment');
            $table->unsignedSmallInteger('free_containers')->default(0);
            $table->decimal('vat_rate', 5, 2)->nullable();
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
    }
}
