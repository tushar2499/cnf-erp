<?php

namespace Tests\Feature\Chevron;

use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronCustomer;
use App\Services\Chevron\BillFormats;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\Audit\AuditTestCase;

/**
 * The bill print format on the customer form and the customer list (context/plans/035).
 */
class CustomerBillFormatTest extends AuditTestCase
{
    private string $format;

    private string $otherFormat;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createModelTables('', 'Accounting', 'Chevron');
        $this->addAuditColumns();
        Schema::table('chevron_customers', fn (Blueprint $table) => $table->decimal('advance_balance', 15, 2)->default(0));

        DB::table('companies')->insert(['id' => 1, 'name' => 'Chevron Lines', 'slug' => 'chevron-lines', 'type' => 'cnf']);
        $this->signIn('karim', 1, 'chevron-lines', 'cnf', 'active_branch_id', 6);

        [$this->format, $this->otherFormat] = array_slice(array_keys(BillFormats::assignable()), 0, 2) + [1 => array_key_first(BillFormats::assignable())];
    }

    public function test_a_new_customer_is_saved_with_the_chosen_format(): void
    {
        $this->store('Example Co. Ltd', 'ECL', ['bill_format' => $this->format])->assertOk();

        $this->assertSame($this->format, ChevronCustomer::sole()->bill_format);
    }

    public function test_a_customer_with_no_format_saves_none(): void
    {
        $this->store('Example Co. Ltd', 'ECL', ['bill_format' => ''])->assertOk();
        $this->store('Beta Trade', 'BT')->assertOk();

        $this->assertSame([null, null], ChevronCustomer::orderBy('id')->pluck('bill_format')->all());
    }

    public function test_an_unknown_format_is_refused(): void
    {
        $this->store('Example Co. Ltd', 'ECL', ['bill_format' => 'nonsense'])
            ->assertJsonValidationErrors(['bill_format' => 'Choose one of the bill formats in the list.']);
        $this->store('Example Co. Ltd', 'ECL', ['bill_format' => 'general'])->assertJsonValidationErrors(['bill_format']);
        $this->store('Example Co. Ltd', 'ECL', ['bill_format' => '../x'])->assertJsonValidationErrors(['bill_format']);

        $this->assertSame(0, ChevronCustomer::count());
    }

    public function test_an_update_changes_and_clears_the_format(): void
    {
        $customer = ChevronCustomer::create(['customer_id' => 'C1', 'name' => 'Example Co. Ltd', 'bill_format' => $this->format]);

        $this->update($customer, ['bill_format' => $this->otherFormat])->assertOk();
        $this->assertSame($this->otherFormat, $customer->fresh()->bill_format);

        $this->update($customer, ['bill_format' => ''])->assertOk();
        $this->assertNull($customer->fresh()->bill_format);
    }

    public function test_an_update_that_does_not_mention_the_format_keeps_it(): void
    {
        $customer = ChevronCustomer::create(['customer_id' => 'C1', 'name' => 'Example Co. Ltd', 'bill_format' => $this->format]);

        $this->update($customer)->assertOk();

        $this->assertSame($this->format, $customer->fresh()->bill_format);
    }

    public function test_the_format_comes_back_with_the_customer_for_the_edit_form(): void
    {
        $customer = ChevronCustomer::create(['customer_id' => 'C1', 'name' => 'Example Co. Ltd', 'bill_format' => $this->format]);

        $this->getJson(route('chevron.stakeholders.customers.show', $customer))->assertOk()->assertJsonPath('bill_format', $this->format);
    }

    public function test_the_update_log_records_a_changed_format(): void
    {
        $customer = ChevronCustomer::create(['customer_id' => 'C1', 'name' => 'Example Co. Ltd']);

        $this->update($customer, ['bill_format' => $this->format])->assertOk();

        $properties = Activity::query()->orderByDesc('id')->firstOrFail()->properties->toArray();
        $this->assertSame($this->format, $properties['attributes']['bill_format'] ?? null);
    }

    public function test_the_round_amount_setting_is_off_until_chosen_and_an_update_without_it_keeps_it(): void
    {
        $this->store('Example Co. Ltd', 'ECL')->assertOk();
        $customer = ChevronCustomer::sole();
        $this->assertNull($customer->round_bill_types);

        $this->update($customer, ['round_bill_types' => ['Transport']])->assertOk();
        $this->assertSame(['Transport'], $customer->fresh()->round_bill_types);

        $this->update($customer)->assertOk();
        $this->assertSame(['Transport'], $customer->fresh()->round_bill_types);

        $this->update($customer, ['round_bill_types' => ['Transport', 'C&F']])->assertOk();
        $this->assertSame(['C&F', 'Transport'], $customer->fresh()->round_bill_types);

        $this->update($customer, ['round_bill_types' => ChevronBill::billTypes()])->assertOk();
        $this->assertSame(ChevronBill::billTypes(), $customer->fresh()->round_bill_types);

        $this->update($customer, ['round_bill_types' => ['Import']])->assertJsonValidationErrors('round_bill_types.0');
        $this->assertSame(ChevronBill::billTypes(), $customer->fresh()->round_bill_types);

        // What the form sends when nothing is ticked
        $this->update($customer, ['round_bill_types' => ''])->assertOk();
        $this->assertNull($customer->fresh()->round_bill_types);
    }

    public function test_the_customer_page_has_a_checkbox_for_every_bill_type(): void
    {
        $page = $this->get(route('chevron.stakeholders.customers.index'))->assertSee('Round bill amount for')->assertSee('id="cusRoundAll"', false);

        foreach (ChevronBill::billTypes() as $type) {
            $page->assertSee('value="'.e($type).'">', false);
        }
    }

    public function test_the_customer_page_has_the_format_select_and_the_list_column(): void
    {
        $html = $this->get(route('chevron.stakeholders.customers.index'))
            ->assertOk()
            ->assertSee('<label class="form-label" for="cusBillFormat">Bill print format</label>', false)
            ->assertSee('<th>Bill Format</th>', false)
            ->assertSee("name: 'bill_format_name'", false)
            ->assertSee('<option value="">General (default)</option>', false)
            ->assertSee("$('#customerModal').on('shown.bs.modal', initBillFormat);", false)
            ->assertSee("$('#cusBillFormat').val(r.bill_format || '').trigger('change');", false)
            ->getContent();

        $this->assertStringContainsString("const \$format = \$('#cusBillFormat');", $html);
        $this->assertStringContainsString("dropdownParent: \$('#customerModal .modal-dialog')", $html);

        foreach (BillFormats::assignable() as $code => $name) {
            $this->assertStringContainsString('<option value="'.$code.'">'.e($name).'</option>', $html);
        }
    }

    public function test_the_list_shows_the_format_name_or_general(): void
    {
        ChevronCustomer::create(['customer_id' => 'C1', 'name' => 'Example Co. Ltd', 'bill_format' => $this->format]);
        ChevronCustomer::create(['customer_id' => 'C2', 'name' => 'Beta Trade']);

        $rows = collect($this->list()->assertOk()->json('data'))->keyBy('name');

        $this->assertSame(e(BillFormats::name($this->format)), $rows['Example Co. Ltd']['bill_format_name']);
        $this->assertStringContainsString('General', $rows['Beta Trade']['bill_format_name']);
    }

    public function test_the_list_can_be_searched_by_format_name_and_by_general(): void
    {
        ChevronCustomer::create(['customer_id' => 'C1', 'name' => 'Example Co. Ltd', 'bill_format' => $this->format]);
        ChevronCustomer::create(['customer_id' => 'C2', 'name' => 'Beta Trade']);

        $names = fn (string $search) => collect($this->list($search)->assertOk()->json('data'))->pluck('name')->sort()->values()->all();

        $this->assertSame(['Example Co. Ltd'], $names(BillFormats::name($this->format)));
        $this->assertSame(['Beta Trade'], $names('General'));
        $this->assertSame([], $names('no such format'));
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function store(string $name, string $code, array $extra = []): TestResponse
    {
        return $this->postJson(route('chevron.stakeholders.customers.store'), $extra + ['id_prefix' => 'CUS-', 'name' => $name, 'prefix' => $code]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function update(ChevronCustomer $customer, array $extra = []): TestResponse
    {
        return $this->putJson(route('chevron.stakeholders.customers.update', $customer), $extra + ['name' => $customer->name, 'prefix' => 'KEEP'.$customer->id]);
    }

    private function list(string $search = ''): TestResponse
    {
        return $this->getJson(route('chevron.stakeholders.customers.index', [
            'draw'    => 1, 'start' => 0, 'length' => 50,
            'columns' => [['data' => 'bill_format_name', 'name' => 'bill_format_name', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => $search, 'regex' => 'false']]],
        ]), ['X-Requested-With' => 'XMLHttpRequest']);
    }
}
