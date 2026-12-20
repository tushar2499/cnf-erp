<?php

namespace Tests\Feature\Chevron;

use App\Models\Chevron\ChevronExpenseHead;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Feature\ActivityLog\ActivityLogTestCase;

class ExpenseHeadCustomsDutyTest extends ActivityLogTestCase
{
    private const MESSAGE = 'Another head is already marked as customs duty.';

    private int $categoryId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->schema();

        $this->categoryId = DB::table('chevron_expense_categories')->insertGetId(['name' => 'Customs', 'is_bill' => 1, 'is_job' => 0]);

        $this->actingAs($this->user('boss', super: true))->withSession([
            'active_company_id'   => 1,
            'active_company_slug' => 'chevron-lines',
            'active_company_type' => 'cnf',
            'active_branch_id'    => 5,
        ]);
    }

    public function test_a_head_can_be_marked_and_the_list_names_it(): void
    {
        $this->list()->assertJsonPath('customs_duty_head_id', null);

        $duty = $this->store('Customs <Duty>', ['is_customs_duty' => 1]);
        $other = $this->store('Wharfage');

        $this->assertSame($duty->id, ChevronExpenseHead::customsDutyId());

        $response = $this->list()->assertJsonPath('customs_duty_head_id', $duty->id);
        $rows = collect($response->json('data'))->keyBy('id');

        $this->assertStringStartsWith('Customs &lt;Duty&gt; <span', $rows[$duty->id]['name']);
        $this->assertStringContainsString('>Customs Duty</span>', $rows[$duty->id]['name']);
        $this->assertStringContainsString('data-is_customs_duty="1"', $rows[$duty->id]['action']);
        $this->assertSame('Wharfage', $rows[$other->id]['name']);
        $this->assertStringContainsString('data-is_customs_duty="0"', $rows[$other->id]['action']);
    }

    public function test_a_second_head_cannot_be_marked_on_create_or_edit(): void
    {
        $duty = $this->store('Customs Duty', ['is_customs_duty' => 1]);
        $other = $this->store('Wharfage');

        $this->postJson(route('chevron.settings.expense-heads.store'), $this->payload('Total Duty', ['is_customs_duty' => 1]))
            ->assertJsonValidationErrors(['is_customs_duty' => self::MESSAGE]);
        $this->putJson(route('chevron.settings.expense-heads.update', $other), $this->payload('Wharfage', ['is_customs_duty' => 1]))
            ->assertJsonValidationErrors(['is_customs_duty' => self::MESSAGE]);

        $this->assertSame(2, ChevronExpenseHead::count());
        $this->assertSame($duty->id, ChevronExpenseHead::customsDutyId());
        $this->assertFalse($other->fresh()->is_customs_duty);
    }

    public function test_editing_the_marked_head_keeps_the_mark_until_it_is_unticked(): void
    {
        $duty = $this->store('Customs Duty', ['is_customs_duty' => 1]);
        $url = route('chevron.settings.expense-heads.update', $duty);

        $this->putJson($url, $this->payload('Customs Duty & Tax'))->assertOk();
        $this->assertSame($duty->id, ChevronExpenseHead::customsDutyId());

        $this->putJson($url, $this->payload('Customs Duty & Tax', ['is_customs_duty' => 1]))->assertOk();
        $this->assertSame($duty->id, ChevronExpenseHead::customsDutyId());

        $this->putJson($url, $this->payload('Customs Duty & Tax', ['is_customs_duty' => 0]))->assertOk();
        $this->assertNull(ChevronExpenseHead::customsDutyId());

        $next = $this->store('Total Duty', ['is_customs_duty' => 1]);
        $this->assertSame($next->id, ChevronExpenseHead::customsDutyId());
    }

    public function test_only_one_head_is_less_e_payment_and_the_list_names_it(): void
    {
        $this->list()->assertJsonPath('less_e_payment_head_id', null);

        $head = $this->store('Less E-Payment', ['is_less_e_payment' => 1]);

        $this->postJson(route('chevron.settings.expense-heads.store'), $this->payload('Second', ['is_less_e_payment' => 1]))
            ->assertJsonValidationErrors(['is_less_e_payment' => 'Another head is already marked as less e-payment.']);
        // A request without the field keeps the mark
        $this->putJson(route('chevron.settings.expense-heads.update', $head), $this->payload('Less E Payment'))->assertOk();
        $this->assertSame($head->id, ChevronExpenseHead::lessEPayment()?->id);

        $response = $this->list()->assertJsonPath('less_e_payment_head_id', $head->id);
        $this->assertStringContainsString('>Less E-Payment</span>', $response->json('data.0.name'));
        $this->assertStringContainsString('data-is_less_e_payment="1"', $response->json('data.0.action'));
    }

    public function test_a_head_cannot_be_both_marks(): void
    {
        $message = 'A head cannot be both Customs Duty and Less E-Payment.';

        $this->postJson(route('chevron.settings.expense-heads.store'), $this->payload('Both', ['is_customs_duty' => 1, 'is_less_e_payment' => 1]))
            ->assertJsonValidationErrors(['is_less_e_payment' => $message]);

        $duty = $this->store('Customs Duty', ['is_customs_duty' => 1]);
        $this->putJson(route('chevron.settings.expense-heads.update', $duty), $this->payload('Customs Duty', ['is_less_e_payment' => 1]))
            ->assertJsonValidationErrors(['is_less_e_payment' => $message]);

        $this->assertNull(ChevronExpenseHead::lessEPayment());
    }

    public function test_deleting_the_marked_head_frees_the_mark(): void
    {
        $duty = $this->store('Customs Duty', ['is_customs_duty' => 1]);

        $this->deleteJson(route('chevron.settings.expense-heads.destroy', $duty))->assertOk();
        $this->assertNull(ChevronExpenseHead::customsDutyId());

        $next = $this->store('Total Duty', ['is_customs_duty' => 1]);
        $this->assertSame($next->id, ChevronExpenseHead::customsDutyId());
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function payload(string $name, array $extra = []): array
    {
        return ['name' => $name, 'expense_category_id' => $this->categoryId, 'type' => 'External'] + $extra;
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function store(string $name, array $extra = []): ChevronExpenseHead
    {
        $this->postJson(route('chevron.settings.expense-heads.store'), $this->payload($name, $extra))->assertOk();

        return ChevronExpenseHead::where('name', $name)->firstOrFail();
    }

    private function list(): TestResponse
    {
        return $this->getJson(
            route('chevron.settings.expense-heads.index', ['draw' => 1, 'start' => 0, 'length' => 10]),
            ['X-Requested-With' => 'XMLHttpRequest'],
        )->assertOk();
    }

    /**
     * The heads table as it was, then the real migration that adds the mark.
     */
    private function schema(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('chevron_expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('is_bill')->default(true);
            $table->boolean('is_job')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('chevron_expense_heads', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('expense_category_id');
            $table->boolean('is_bill')->default(true);
            $table->boolean('is_job')->default(false);
            $table->string('type');
            $table->decimal('amount', 15, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('chevron_expense_head_employees', function (Blueprint $table) {
            $table->unsignedBigInteger('expense_head_id');
            $table->unsignedBigInteger('employee_id');
        });

        (require database_path('migrations/2026_12_20_163701_add_is_customs_duty_to_chevron_expense_heads_table.php'))->up();
        (require database_path('migrations/2026_12_20_172459_add_is_less_e_payment_to_chevron_expense_heads_table.php'))->up();
    }
}
