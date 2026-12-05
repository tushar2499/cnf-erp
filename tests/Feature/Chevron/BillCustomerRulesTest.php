<?php

namespace Tests\Feature\Chevron;

use App\Http\Controllers\Chevron\BillController;
use App\Http\Requests\Chevron\Bill\IndexBillRequest;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronCustomerBillRule;
use App\Models\Chevron\ChevronJob;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The bill page shows the rules of the selected job's customer (context/plans/024). It only reads them.
 */
class BillCustomerRulesTest extends TestCase
{
    private const TABLES = ['chevron_customer_bill_rules', 'chevron_jobs', 'chevron_customers'];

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
        }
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

    private function makeJob(?int $customerId, string $partyName, string $jobNo = 'JOB-1'): ChevronJob
    {
        return ChevronJob::create(['job_no' => $jobNo, 'party_name' => $partyName, 'customer_id' => $customerId, 'branch_id' => 5]);
    }

    private function createSchema(): void
    {
        Schema::create('chevron_customers', function (Blueprint $table) {
            $table->id();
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
    }
}
