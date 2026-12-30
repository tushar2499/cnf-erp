<?php

namespace Tests\Feature\NasFreights;

use App\Models\NasFreights\NasFreightsCustomerBill;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Tests\CreatesTransportReceiptAllocations;
use Tests\TestCase;

class CustomerBillReportAmountTest extends TestCase
{
    use CreatesTransportReceiptAllocations;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createActivityLogTable();
        $this->createCompaniesTable();

        $this->createSchema();
        $this->actingAs($this->superUser());
    }

    private function createSchema(): void
    {
        $this->createTransportReceiptAllocationTable();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->nullable()->unique();
            $table->string('email')->nullable()->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_super')->default(false);
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->unsignedBigInteger('role_id')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('nas_freights_branches', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('code')->nullable();
            $table->string('address')->nullable();
            $table->string('phone')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('nas_freights_customers', function (Blueprint $table) {
            $table->id();
            $table->string('business_type')->nullable();
            $table->string('name')->nullable();
            $table->string('mushak_customer_name')->nullable();
            $table->string('address')->nullable();
            $table->text('mushak_address')->nullable();
            $table->string('tin_bin_nid')->nullable();
            $table->timestamps();
        });

        Schema::create('nas_freights_bookings', function (Blueprint $table) {
            $table->id();
            $table->string('job_no')->nullable();
            $table->string('lc_no')->nullable();
            $table->string('invoice_no')->nullable();
            $table->date('delivery_date')->nullable();
            $table->timestamps();
        });

        Schema::create('nas_freights_booking_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('booking_id');
            $table->string('cover_van_no')->nullable();
            $table->string('challan_no')->nullable();
            $table->string('capacity')->nullable();
            $table->string('location_from')->nullable();
            $table->string('location_to')->nullable();
            $table->string('status', 20)->default('Active');
            $table->string('status_reason', 500)->nullable();
            $table->unsignedBigInteger('status_changed_by')->nullable();
            $table->timestamp('status_changed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('nas_freights_vehicles', function (Blueprint $table) {
            $table->id();
            $table->string('vehicle_number')->nullable();
            $table->string('vehicle_type')->nullable();
            $table->timestamps();
        });

        Schema::create('nas_freights_customer_bills', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('bill_no')->unique();
            $table->date('from_date')->nullable();
            $table->date('to_date')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('customer_name')->nullable();
            $table->text('customer_address')->nullable();
            $table->date('bill_date')->nullable();
            $table->string('delivery_no')->nullable();
            $table->string('challan_no', 50)->nullable();
            $table->string('delivery_type')->nullable();
            $table->decimal('tds_percent', 8, 2)->default(0);
            $table->decimal('tds_amount', 15, 2)->default(0);
            $table->decimal('ait_percent', 8, 2)->default(0);
            $table->decimal('ait_amount', 15, 2)->default(0);
            $table->decimal('vat_percent', 8, 2)->default(0);
            $table->decimal('vat_amount', 15, 2)->default(0);
            $table->boolean('vat_on_ait')->default(false);
            $table->string('bill_type')->nullable();
            $table->string('bill_by')->nullable();
            $table->string('print_format', 30)->default('general');
            $table->text('note')->nullable();
            $table->decimal('sub_total', 15, 2)->default(0);
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->string('status')->default('Draft');
            $table->string('entry_by')->nullable();
            $table->timestamps();
        });

        Schema::create('nas_freights_customer_bill_items', function (Blueprint $table) {
            $table->text('note')->nullable();
            $table->id();
            $table->unsignedBigInteger('bill_id');
            $table->unsignedBigInteger('booking_id')->nullable();
            $table->unsignedBigInteger('booking_item_id')->nullable();
            $table->date('booking_date')->nullable();
            $table->date('delivery_date')->nullable();
            $table->string('item_code')->nullable();
            $table->string('item_name')->nullable();
            $table->string('location')->nullable();
            $table->decimal('b_qty', 15, 2)->default(0);
            $table->decimal('d_qty', 15, 2)->default(0);
            $table->decimal('due_qty', 15, 2)->default(0);
            $table->decimal('demurrage_day', 15, 2)->default(0);
            $table->decimal('demurrage_amount', 15, 2)->default(0);
            $table->decimal('price', 15, 2)->default(0);
            $table->decimal('disc_percent', 8, 2)->default(0);
            $table->decimal('discount', 15, 2)->default(0);
            $table->decimal('ait_percent', 8, 2)->default(0);
            $table->decimal('ait_amount', 15, 2)->default(0);
            $table->decimal('vat_amount', 15, 2)->default(0);
            $table->decimal('tds_amount', 15, 2)->default(0);
            $table->decimal('line_amount', 15, 2)->default(0);
            $table->timestamps();
        });
    }

    private function superUser(): User
    {
        $user = User::create([
            'name'      => 'Super User',
            'username'  => 'super',
            'email'     => 'super@example.com',
            'password'  => bcrypt('secret'),
            'is_active' => true,
        ]);
        $user->forceFill(['is_super' => true])->save();

        return $user;
    }

    private function withFreightSession(): static
    {
        return $this->withSession([
            'active_company_id'        => 1,
            'active_company_slug'      => 'nas-freights',
            'active_company_name'      => 'NAS Freights',
            'active_company_type'      => 'freight',
            'nas_freights_branch_id'   => 1,
            'nas_freights_branch_name' => 'Corporate',
            'nas_freights_branch_code' => 'COR',
        ]);
    }

    /**
     * Store a bill through the bill form, so rows are saved exactly as users save them
     *
     * @param  array<string, mixed>  $rates
     * @param  array<string, mixed>  $row
     */
    private function storeFormBill(array $rates, array $row = []): NasFreightsCustomerBill
    {
        $this->withFreightSession()->postJson(route('nas-freights.customer-bills.store'), array_merge([
            'from_date'     => '2026-10-01',
            'to_date'       => '2026-10-31',
            'bill_date'     => '2026-10-31',
            'delivery_type' => 'LOCAL',
            'bill_type'     => 'TRUCK',
            'items'         => json_encode([array_merge([
                'booking_id'       => '',
                'booking_item_id'  => '',
                'booking_date'     => '2026-10-01',
                'delivery_date'    => '2026-10-05',
                'item_code'        => 'VAN1',
                'item_name'        => 'VAN1',
                'location'         => 'Dhaka - Ctg',
                'b_qty'            => 1,
                'd_qty'            => 1,
                'due_qty'          => 0,
                'price'            => 10200,
                'demurrage_day'    => 0,
                'demurrage_amount' => 0,
            ], $row)]),
        ], $rates))->assertOk();

        return NasFreightsCustomerBill::latest('id')->firstOrFail();
    }

    /**
     * Save a bill through the bill edit form, keeping its single row
     *
     * @param  array<string, mixed>  $fields
     */
    private function updateFormBill(NasFreightsCustomerBill $bill, array $fields): void
    {
        $this->withFreightSession()->putJson(route('nas-freights.customer-bills.update', $bill->id), array_merge([
            'from_date'     => '2026-10-01',
            'to_date'       => '2026-10-31',
            'bill_date'     => '2026-10-31',
            'delivery_type' => 'LOCAL',
            'bill_type'     => 'TRUCK',
            'items'         => json_encode([[
                'booking_id' => '', 'booking_item_id' => '', 'booking_date' => '2026-10-01', 'delivery_date' => '2026-10-05',
                'item_code'  => 'VAN1', 'item_name' => 'VAN1', 'location' => 'Dhaka - Ctg',
                'b_qty'      => 1, 'd_qty' => 1, 'due_qty' => 0, 'price' => 10200, 'demurrage_day' => 0, 'demurrage_amount' => 0,
            ]]),
        ], $fields))->assertOk();
    }

    /**
     * A bill from before per-row VAT, or an imported one: `sub_total` excludes VAT and rows hold none
     */
    private function makeOlderBill(float $subTotal = 1000, float $vatAmount = 150, ?float $totalAmount = null): NasFreightsCustomerBill
    {
        $bill = NasFreightsCustomerBill::create([
            'bill_no'      => 'OLD-'.(NasFreightsCustomerBill::count() + 1),
            'branch_id'    => 1,
            'bill_date'    => '2026-10-31',
            'vat_percent'  => $vatAmount > 0 ? 15 : 0,
            'vat_amount'   => $vatAmount,
            'sub_total'    => $subTotal,
            'total_amount' => $totalAmount ?? $subTotal + $vatAmount,
        ]);

        DB::table('nas_freights_customer_bill_items')->insert([
            'bill_id'     => $bill->id,
            'item_code'   => 'VAN1',
            'b_qty'       => 1,
            'd_qty'       => 1,
            'price'       => $subTotal,
            'line_amount' => $subTotal,
        ]);

        return $bill;
    }

    private function report(string $route): TestResponse
    {
        return $this->withFreightSession()
            ->get(route('nas-freights.reports.'.$route, ['from_date' => '2026-10-01', 'to_date' => '2026-10-31']))
            ->assertOk();
    }

    private function sheetFrom(TestResponse $response): Worksheet
    {
        $path = tempnam(sys_get_temp_dir(), 'report').'.xlsx';
        file_put_contents($path, $response->streamedContent());
        $sheet = IOFactory::load($path)->getActiveSheet();
        unlink($path);

        return $sheet;
    }

    /**
     * Render the PDF report's Blade view with the same data the screen report uses
     */
    private function pdfHtml(string $report): string
    {
        $screen = $this->report($report);
        $data = ['bills' => $screen->viewData('bills'), 'customer' => null, 'company' => null];

        if ($report === 'bill-details') {
            $data['items'] = $screen->viewData('items');
        }

        return view('nas-freights.reports.'.$report.'-pdf', $data)->render();
    }

    /**
     * @param  array<int, string>  $values
     */
    private function assertRowValues(array $values, string $html): void
    {
        $text = preg_replace('/\s+/', ' ', strip_tags(str_replace('</td>', ' </td>', $html)));

        $this->assertStringContainsString(implode(' ', $values), $text);
    }

    public function test_net_amount_excludes_row_vat_on_a_form_bill(): void
    {
        $bill = $this->storeFormBill(['vat_percent' => 15]);

        $this->assertEquals(11730, $bill->sub_total);
        $this->assertSame(10200.0, $bill->net_amount);
        $this->assertSame(0.0, $bill->demurrage_total);
    }

    public function test_net_amount_keeps_sub_total_on_an_older_bill(): void
    {
        $this->assertSame(1000.0, $this->makeOlderBill()->net_amount);
    }

    public function test_party_bill_summary_shows_net_without_vat_on_screen_print_and_pdf(): void
    {
        $this->storeFormBill(['vat_percent' => 15]);

        // Net, Dem, TDS %, TDS, VAT %, VAT, Total
        $row = ['10,200.00', '0.00', '0.00', '0.00', '15.00', '1,530.00', '11,730.00'];
        $totals = ['Total (1 bills)', '10,200.00', '0.00', '0.00', '1,530.00', '11,730.00'];

        foreach ([$this->report('party-bill-summary')->getContent(), $this->report('party-bill-summary.print')->getContent(), $this->pdfHtml('party-bill-summary')] as $html) {
            $this->assertStringContainsString('Dem. Amt', $html);
            $this->assertRowValues($row, $html);
            $this->assertRowValues($totals, $html);
        }

        $this->report('party-bill-summary.pdf')->assertHeader('content-type', 'application/pdf');
    }

    public function test_party_bill_summary_columns_add_up_with_ait_tds_and_demurrage(): void
    {
        // base 180, AIT 9, VAT 18, TDS 3.60, demurrage 50, total 260.60
        $this->storeFormBill(
            ['ait_percent' => 5, 'vat_percent' => 10, 'tds_percent' => 2],
            ['d_qty' => 2, 'price' => 100, 'disc_percent' => 10, 'demurrage_day' => 1, 'demurrage_amount' => 50],
        );

        $bill = $this->report('party-bill-summary')->viewData('bills')->first();

        $this->assertSame(189.0, $bill->net_amount);
        $this->assertSame(50.0, $bill->demurrage_total);
        $this->assertEqualsWithDelta(
            (float) $bill->total_amount,
            $bill->net_amount + $bill->demurrage_total + (float) $bill->tds_amount + (float) $bill->vat_amount,
            0.001,
        );
    }

    public function test_party_bill_summary_excel_matches_the_screen_and_writes_zeros(): void
    {
        $this->storeFormBill(['vat_percent' => 15]);
        $this->makeOlderBill();

        $sheet = $this->sheetFrom($this->report('party-bill-summary.excel'));

        // Row 4 = headers, 5 = form bill, 6 = older bill, 7 = totals
        $this->assertSame(['Net Amount', 'Dem. Amt', 'TDS %', 'TDS Amt', 'Vat %', 'Vat Amt', 'Total Amt', 'Remarks'], $sheet->rangeToArray('G4:N4')[0]);
        $this->assertEquals(10200, $sheet->getCell('G5')->getValue());
        $this->assertSame(0.0, (float) $sheet->getCell('H5')->getValue());
        $this->assertNotNull($sheet->getCell('H5')->getValue());
        $this->assertNotNull($sheet->getCell('J5')->getValue());
        $this->assertEquals(1530, $sheet->getCell('L5')->getValue());
        $this->assertEquals(11730, $sheet->getCell('M5')->getValue());
        $this->assertEquals(1000, $sheet->getCell('G6')->getValue());
        $this->assertEquals(11200, $sheet->getCell('G7')->getValue());
        $this->assertEquals(0, $sheet->getCell('H7')->getValue());
        $this->assertEquals(1680, $sheet->getCell('L7')->getValue());
        $this->assertEquals(12880, $sheet->getCell('M7')->getValue());
    }

    public function test_party_bill_summary_amount_in_words_survives_float_sums(): void
    {
        // 0.70 + 0.20 + 0.10 adds up to 0.9999999999999999 as floats
        foreach ([0.70, 0.20, 0.10] as $amount) {
            $this->makeOlderBill($amount, 0);
        }

        $this->report('party-bill-summary.print')
            ->assertSee('BDT One Taka Only')
            ->assertDontSee('Hundred Paisa');
    }

    public function test_bill_details_counts_vat_once_on_form_and_older_bills(): void
    {
        $this->storeFormBill(['vat_percent' => 15]);
        $this->makeOlderBill();

        // Net, Dem, VAT %, VAT, Total
        $formRow = ['10,200.00', '0.00', '15.00', '1,530.00', '11,730.00'];
        $olderRow = ['1,000.00', '0.00', '15.00', '150.00', '1,150.00'];
        $totals = ['Total (2 items)', '11,200.00', '0.00', '1,680.00', '12,880.00'];

        foreach ([$this->report('bill-details')->getContent(), $this->report('bill-details.print')->getContent(), $this->pdfHtml('bill-details')] as $html) {
            $this->assertRowValues($formRow, $html);
            $this->assertRowValues($olderRow, $html);
            $this->assertRowValues($totals, $html);
        }

        $sheet = $this->sheetFrom($this->report('bill-details.excel'));

        $this->assertEquals(10200, $sheet->getCell('I5')->getValue());
        $this->assertNotNull($sheet->getCell('J5')->getValue());
        $this->assertEquals(1530, $sheet->getCell('L5')->getValue());
        $this->assertEquals(11730, $sheet->getCell('M5')->getValue());
        $this->assertEquals(1000, $sheet->getCell('I6')->getValue());
        $this->assertEquals(150, $sheet->getCell('L6')->getValue());
        $this->assertEquals(12880, $sheet->getCell('M7')->getValue());
    }

    public function test_mushak_counts_vat_once_on_a_form_bill(): void
    {
        $this->mushak($this->storeFormBill(['vat_percent' => 15]))
            ->assertSeeInOrder(['10,200.00', '15%', '1,530.00', '11,730.00'])
            ->assertDontSee('13,260.00')
            ->assertDontSee('Tk.');
    }

    public function test_mushak_adds_vat_to_an_older_bill(): void
    {
        $this->mushak($this->makeOlderBill())
            ->assertSeeInOrder(['1,000.00', '15%', '150.00', '1,150.00']);
    }

    public function test_mushak_follows_the_workbook_layout(): void
    {
        $bill = $this->storeFormBill(['vat_percent' => 15]);
        $this->travelTo(Carbon::parse('2026-11-01 09:15'));

        $this->mushak($bill)
            ->assertSeeInOrder([
                'গণপ্রজাতন্ত্রী বাংলাদেশ সরকার, জাতীয় রাজস্ব বোর্ড, ঢাকা।', 'প্রথম কপি',
                'কর চালানপত্র', 'মূসক-৬.৩',
                'NAS Freights and Logistics Ltd.', '007485303-0203',
                '(১)', '(৬)', '(১১)',
                'VAT on Transport<br>Bill No:<br>'.$bill->bill_no.'<br>DT:31.10.2026',
                'সর্বমোট', 'Pinto Ranjan Das.', 'Deputy Manager',
            ], false)
            ->assertSee('data-field="challan-no"></td>', false)
            ->assertSee('data-field="issue-date">31.10.2026</td>', false)
            ->assertSee('data-field="issue-time">04:00 PM</td>', false);
    }

    public function test_mushak_prints_the_challan_no_typed_on_the_bill_form(): void
    {
        $bill = $this->storeFormBill(['challan_no' => 'CH-0012345']);

        $this->assertSame('CH-0012345', $bill->challan_no);

        $this->mushak($bill)->assertSee('data-field="challan-no">CH-0012345</td>', false);
    }

    public function test_mushak_leaves_the_challan_cell_blank_without_a_challan_no(): void
    {
        $bill = $this->storeFormBill(['challan_no' => '']);

        $this->assertNull($bill->challan_no);

        $this->mushak($bill)->assertSee('data-field="challan-no"></td>', false);
    }

    public function test_challan_no_is_escaped_on_the_mushak(): void
    {
        $bill = $this->storeFormBill(['challan_no' => '<b>1</b>']);

        $this->mushak($bill)
            ->assertSee('data-field="challan-no">&lt;b&gt;1&lt;/b&gt;</td>', false)
            ->assertDontSee('<b>1</b>', false);
    }

    public function test_challan_no_stays_off_the_other_prints(): void
    {
        $bill = $this->storeFormBill(['challan_no' => 'CH-0012345']);

        $this->withFreightSession()
            ->get(route('nas-freights.customer-bills.print', $bill->id))
            ->assertOk()
            ->assertDontSee('CH-0012345');
    }

    public function test_update_changes_and_clears_the_challan_no(): void
    {
        $bill = $this->storeFormBill(['challan_no' => 'CH-1']);

        $this->updateFormBill($bill, ['challan_no' => 'CH-2']);
        $this->assertSame('CH-2', $bill->refresh()->challan_no);

        $this->updateFormBill($bill, ['challan_no' => '']);
        $this->assertNull($bill->refresh()->challan_no);
    }

    public function test_challan_no_is_limited_to_fifty_characters(): void
    {
        $this->withFreightSession()
            ->postJson(route('nas-freights.customer-bills.store'), [
                'from_date'     => '2026-10-01',
                'to_date'       => '2026-10-31',
                'bill_date'     => '2026-10-31',
                'delivery_type' => 'LOCAL',
                'bill_type'     => 'TRUCK',
                'challan_no'    => str_repeat('1', 51),
                'items'         => json_encode([['item_code' => 'VAN1', 'd_qty' => 1, 'price' => 100]]),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('challan_no');

        $this->assertSame(0, NasFreightsCustomerBill::count());
    }

    public function test_bill_form_pages_offer_a_challan_no_field(): void
    {
        $bill = $this->storeFormBill(['challan_no' => 'CH-0012345']);

        $this->withFreightSession()
            ->get(route('nas-freights.customer-bills.create'))
            ->assertOk()
            ->assertSee('name="challan_no"', false)
            ->assertDontSee('Auto Entry');

        $this->withFreightSession()
            ->get(route('nas-freights.customer-bills.edit', $bill->id))
            ->assertOk()
            ->assertSee('name="challan_no"', false)
            ->assertSee('value="CH-0012345"', false);
    }

    public function test_bill_form_item_table_locks_booking_fields_and_shows_column_totals(): void
    {
        $bill = $this->storeFormBill([]);
        $pages = [
            route('nas-freights.customer-bills.create'),
            route('nas-freights.customer-bills.edit', $bill->id),
        ];

        foreach ($pages as $page) {
            $html = $this->withFreightSession()->get($page)->assertOk()->getContent();

            foreach (['bdate', 'icode', 'iname', 'loc', 'price'] as $field) {
                $this->assertMatchesRegularExpression('/row-'.$field.'[^>]* readonly /', $html);
            }

            foreach (['ddate', 'demday', 'demamt', 'discpct'] as $field) {
                $this->assertDoesNotMatchRegularExpression('/row-'.$field.'[^>]* readonly/', $html);
            }

            foreach (['Price', 'DemDay', 'DemAmt', 'Disc', 'Ait', 'Vat', 'Tds', 'Line'] as $total) {
                $this->assertStringContainsString('id="tot'.$total.'"', $html);
            }
        }
    }

    public function test_bill_item_note_is_saved_and_loaded_back_on_edit(): void
    {
        $bill = $this->storeFormBill([], ['note' => '  Waited "2 days" at port  ']);

        $this->assertSame('Waited "2 days" at port', $bill->items()->value('note'));

        $this->withFreightSession()
            ->get(route('nas-freights.customer-bills.edit', $bill->id))
            ->assertOk()
            ->assertSee('Waited \u00222 days\u0022 at port', false);

        $this->assertNull($this->storeFormBill([], ['note' => ''])->items()->value('note'));
    }

    public function test_mushak_names_the_destination_only_when_all_rows_share_it(): void
    {
        $bill = $this->makeOlderBill();
        $bill->items()->update(['location' => 'Chittagong Port - Mirpur Site']);

        $this->mushak($bill)->assertSee('data-field="destination">Mirpur Site</td>', false);

        $bill->items()->create(['item_code' => 'VAN2', 'location' => 'Dhaka - Mirpur Site']);

        $this->mushak($bill)->assertSee('data-field="destination">Mirpur Site</td>', false);

        $bill->items()->create(['item_code' => 'VAN3', 'location' => 'Dhaka - Bhaluka Site']);

        $this->mushak($bill)->assertSee('data-field="destination"></td>', false);
    }

    public function test_mushak_prints_the_vehicle_type_without_the_van_number(): void
    {
        $this->mushak($this->storeFormBill(['bill_type' => 'SE COVERED VAN']))
            ->assertSee('>SE Covered Van</td>', false)
            ->assertDontSee('VAN1');

        // Imported bills have no bill type
        $this->mushak($this->makeOlderBill())->assertSee('>Cover Van</td>', false);
    }

    public function test_mushak_keeps_the_decimals_of_the_vat_rate(): void
    {
        $this->mushak($this->storeFormBill(['vat_percent' => 7.5]))->assertSee('7.5%');
        $this->mushak($this->storeFormBill(['vat_percent' => 10]))->assertSee('10%');
    }

    public function test_mushak_prints_the_customer_mushak_address_when_set(): void
    {
        $bill = $this->makeOlderBill();
        $customerId = DB::table('nas_freights_customers')->insertGetId([
            'name'           => 'Acme Ltd',
            'address'        => 'Gulshan Office',
            'mushak_address' => 'Mushak Registered Address, Dhaka',
        ]);
        $bill->forceFill(['customer_id' => $customerId, 'customer_address' => 'Bill Address'])->save();

        $this->mushak($bill)
            ->assertSee('Mushak Registered Address, Dhaka')
            ->assertDontSee('Bill Address');
    }

    public function test_mushak_falls_back_to_the_bill_address_when_customer_mushak_address_is_null(): void
    {
        $bill = $this->makeOlderBill();
        $customerId = DB::table('nas_freights_customers')->insertGetId([
            'name'           => 'Acme Ltd',
            'mushak_address' => null,
        ]);
        $bill->forceFill(['customer_id' => $customerId, 'customer_address' => 'Bill Address'])->save();

        $this->mushak($bill)->assertSee('Bill Address');
    }

    public function test_mushak_issue_time_is_fixed_whatever_the_print_time(): void
    {
        $bill = $this->makeOlderBill();

        foreach (['2026-11-01 00:05', '2026-11-01 09:15', '2026-11-01 16:00', '2026-11-01 23:59'] as $printedAt) {
            $this->travelTo(Carbon::parse($printedAt));

            $this->mushak($bill)->assertSee('data-field="issue-time">04:00 PM</td>', false);
        }
    }

    public function test_mushak_aligns_the_issue_time_label_like_the_other_labels(): void
    {
        $this->mushak($this->makeOlderBill())
            ->assertSee('<td colspan="2" class="label">ইস্যুর তারিখ</td>', false)
            ->assertSee('<td colspan="2" class="label">ইস্যুর সময়</td>', false)
            ->assertDontSee('class="label right"', false);
    }

    public function test_mushak_falls_back_to_the_customer_address_when_there_is_no_mushak_address(): void
    {
        foreach ([null, '', '   '] as $mushakAddress) {
            $bill = $this->makeOlderBill();
            $customerId = DB::table('nas_freights_customers')->insertGetId([
                'name'           => 'Acme Ltd',
                'address'        => 'Gulshan Office',
                'mushak_address' => $mushakAddress,
            ]);
            $bill->forceFill(['customer_id' => $customerId, 'customer_address' => 'Bill Address'])->save();

            $this->mushak($bill)
                ->assertSee('Gulshan Office')
                ->assertDontSee('Bill Address');
        }
    }

    public function test_mushak_uses_the_bill_address_when_the_customer_has_no_address_at_all(): void
    {
        $bill = $this->makeOlderBill();
        $customerId = DB::table('nas_freights_customers')->insertGetId(['name' => 'Acme Ltd', 'address' => '  ']);
        $bill->forceFill(['customer_id' => $customerId, 'customer_address' => 'Bill Address'])->save();

        $this->mushak($bill)->assertSee('Bill Address');
    }

    public function test_mushak_uses_the_bill_address_when_no_customer_is_linked(): void
    {
        $bill = $this->makeOlderBill();
        $bill->forceFill(['customer_id' => null, 'customer_address' => 'Bill Address'])->save();

        $this->mushak($bill)->assertSee('Bill Address');
    }

    public function test_mushak_keeps_address_line_breaks_and_escapes_markup(): void
    {
        $bill = $this->makeOlderBill();
        $customerId = DB::table('nas_freights_customers')->insertGetId([
            'name'           => 'Acme Ltd',
            'mushak_address' => "House 1\nRoad <b>2</b>",
        ]);
        $bill->forceFill(['customer_id' => $customerId])->save();

        $this->mushak($bill)
            ->assertSee('House 1<br />', false)
            ->assertSee('Road &lt;b&gt;2&lt;/b&gt;', false);
    }

    public function test_mushak_prints_the_customer_mushak_name_when_set(): void
    {
        $bill = $this->makeOlderBill();
        $customerId = DB::table('nas_freights_customers')->insertGetId([
            'name'                 => 'Acme Ltd',
            'mushak_customer_name' => 'Acme Industries Limited',
        ]);
        $bill->forceFill(['customer_id' => $customerId, 'customer_name' => 'Bill Name'])->save();

        $this->mushak($bill)->assertSee('data-field="buyer-name">Acme Industries Limited</td>', false);
    }

    public function test_mushak_falls_back_to_the_customer_name_when_there_is_no_mushak_name(): void
    {
        foreach ([null, '', '   '] as $mushakName) {
            $bill = $this->makeOlderBill();
            $customerId = DB::table('nas_freights_customers')->insertGetId([
                'name'                 => 'Acme Ltd',
                'mushak_customer_name' => $mushakName,
            ]);
            $bill->forceFill(['customer_id' => $customerId, 'customer_name' => 'Bill Name'])->save();

            $this->mushak($bill)->assertSee('data-field="buyer-name">Acme Ltd</td>', false);
        }
    }

    public function test_mushak_uses_the_bill_name_when_no_customer_is_linked(): void
    {
        $bill = $this->makeOlderBill();
        $bill->forceFill(['customer_id' => null, 'customer_name' => 'Bill Name'])->save();

        $this->mushak($bill)->assertSee('data-field="buyer-name">Bill Name</td>', false);
    }

    public function test_mushak_escapes_markup_in_the_mushak_name(): void
    {
        $bill = $this->makeOlderBill();
        $customerId = DB::table('nas_freights_customers')->insertGetId([
            'name'                 => 'Acme Ltd',
            'mushak_customer_name' => 'Acme <b>Ltd</b>',
        ]);
        $bill->forceFill(['customer_id' => $customerId])->save();

        $this->mushak($bill)->assertSee('data-field="buyer-name">Acme &lt;b&gt;Ltd&lt;/b&gt;</td>', false);
    }

    private function mushak(NasFreightsCustomerBill $bill): TestResponse
    {
        return $this->withFreightSession()
            ->get(route('nas-freights.customer-bills.mushak', $bill->id))
            ->assertOk();
    }
}
