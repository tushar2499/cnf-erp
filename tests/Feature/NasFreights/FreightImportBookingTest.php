<?php

namespace Tests\Feature\NasFreights;

use App\Models\NasFreights\NasFreightsFreightBooking;
use App\Models\NasFreights\NasFreightsFreightBookingExpense;
use App\Models\NasFreights\NasFreightsPaymentRef;
use App\Models\NasFreights\NasFreightsRfq;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;
use Tests\CreatesFundsTable;
use Tests\CreatesImportReceiptAllocations;
use Tests\CreatesLookupsTable;
use Tests\TestCase;

class FreightImportBookingTest extends TestCase
{
    use CreatesFundsTable;
    use CreatesImportReceiptAllocations;
    use CreatesLookupsTable;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createActivityLogTable();

        DB::connection()->getPdo()->sqliteCreateFunction(
            'REGEXP',
            fn ($pattern, $value) => (int) preg_match('/'.$pattern.'/', (string) $value),
            2
        );

        $this->createSchema();
        $this->createImportReceiptAllocationTable();
        $this->seedUserAndCompany();
        $this->createFundsTable();
    }

    private function createSchema(): void
    {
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
            $table->string('name');
            $table->string('code', 20)->nullable();
            $table->string('address')->nullable();
            $table->string('phone', 30)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('nas_freights_customers', function (Blueprint $table) {
            $table->id();
            $table->string('business_type')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('customer_id')->unique();
            $table->string('name');
            $table->string('address')->nullable();
            $table->string('status')->default('Active');
            foreach ([
                'id_prefix', 'customer_group', 'owner_name', 'mushak_customer_name', 'mushak_address', 'phone', 'fax', 'mobile', 'email', 'sales_person',
                'customer_account', 'vat_id', 'identity_type', 'tin_bin_nid', 'contact_person_details', 'country', 'division',
                'district', 'city', 'region', 'customer_id_reference', 'postal_code', 'pay_type', 'portal_password', 'taxscope',
                'discount', 'commission', 'credit_limit', 'limit_days', 'security_deposit', 'maturity_days', 'prefix',
                'created_by', 'updated_by',
            ] as $column) {
                $table->string($column)->nullable();
            }
            $table->timestamps();
        });

        Schema::create('nas_freights_employees', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('name');
            $table->string('code')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('nas_freights_overseas_agents', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('agent_code')->nullable();
            $table->string('country')->nullable();
            $table->string('city')->nullable();
            $table->boolean('is_active')->default(true);
            foreach (['address', 'contact_person', 'designation', 'email', 'phone', 'mobile', 'payment_terms', 'remarks', 'created_by', 'updated_by'] as $column) {
                $table->string($column)->nullable();
            }
            $table->timestamps();
        });

        Schema::create('nas_freights_shipping_carriers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('carrier_code')->nullable();
            $table->string('scac_code')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('created_by')->nullable();
            $table->string('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('nas_freights_container_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        (require database_path('migrations/2026_12_23_120001_create_nas_freights_cargo_service_types_table.php'))->up();

        Schema::create('nas_freights_package_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('nas_freights_rfqs', function (Blueprint $table) {
            $table->id();
            $table->string('rfq_no')->unique();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->date('rfq_date');
            $table->date('valid_until')->nullable();
            $table->string('type');
            $table->string('service_type')->nullable();
            $table->string('incoterms')->nullable();
            $table->string('currency')->nullable();
            $table->string('pol')->nullable();
            $table->string('pod')->nullable();
            $table->string('place_of_receipt')->nullable();
            $table->string('place_of_delivery')->nullable();
            $table->text('commodity_description')->nullable();
            $table->text('remarks')->nullable();
            $table->string('status')->default('Draft');
            $table->string('lost_reason')->nullable();
            $table->unsignedBigInteger('converted_freight_booking_id')->nullable();
            $table->unsignedBigInteger('salesperson_id')->nullable();
            $table->unsignedBigInteger('overseas_agent_id')->nullable();
            $table->unsignedBigInteger('shipping_carrier_id')->nullable();
            $table->string('cargo_service_type')->nullable();
            $table->date('etd')->nullable();
            $table->date('eta')->nullable();
            $table->string('rfq_tender_no')->nullable();
            $table->string('lc_tt_cad_no')->nullable();
            $table->string('customer_invoice_no')->nullable();
            $table->date('customer_invoice_date')->nullable();
            $table->string('agent_invoice_no')->nullable();
            $table->string('country_of_origin')->nullable();
            $table->json('hs_codes')->nullable();
            $table->string('vessel_name')->nullable();
            $table->string('voyage_no')->nullable();
            $table->string('move_type')->nullable();
            $table->string('flight_no')->nullable();
            $table->date('flight_date')->nullable();
            $table->string('bl_no')->nullable();
            $table->string('mbl_mawb_no')->nullable();
            $table->date('mbl_mawb_date')->nullable();
            $table->string('hbl_hawb_no')->nullable();
            $table->date('hbl_hawb_date')->nullable();
            $table->string('consignment_note_no')->nullable();
            $table->date('consignment_note_date')->nullable();
            $table->string('igm_no')->nullable();
            $table->string('delivery_order_no')->nullable();
            $table->decimal('exchange_rate', 15, 6)->nullable();
            $table->decimal('buy_amount', 16, 3)->nullable();
            $table->decimal('buy_bdt_amount', 16, 3)->nullable();
            $table->decimal('sell_amount', 16, 3)->nullable();
            $table->decimal('sell_bdt_amount', 16, 3)->nullable();
            $table->decimal('commission_amount', 16, 3)->nullable();
            $table->decimal('commission_exchange_rate', 15, 6)->nullable();
            $table->decimal('commission_bdt_amount', 16, 3)->nullable();
            $table->decimal('do_charge_bdt', 16, 3)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('nas_freights_rfq_other_costs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('rfq_id');
            $table->string('description');
            $table->decimal('amount_bdt', 16, 3);
            $table->timestamps();
        });

        Schema::create('nas_freights_rfq_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('rfq_id');
            $table->string('item_type');
            $table->string('container_size')->nullable();
            $table->string('package_type')->nullable();
            $table->string('hs_code')->nullable();
            $table->string('commodity')->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('gross_weight', 10, 3)->nullable();
            $table->string('weight_unit')->default('KG');
            $table->decimal('volume_cbm', 10, 3)->nullable();
            $table->decimal('cargo_value', 14, 2)->nullable();
            $table->string('country_of_origin')->nullable();
            $table->boolean('is_dangerous_goods')->default(false);
            $table->string('special_handling')->nullable();
            $table->decimal('net_weight', 10, 3)->nullable();
            $table->decimal('chargeable_weight', 10, 3)->nullable();
            $table->unsignedInteger('package_qty')->nullable();
            $table->string('vehicle_size', 100)->nullable();
            $table->string('container_no')->nullable();
            $table->string('seal_no')->nullable();
            $table->timestamps();
        });

        Schema::create('nas_freights_freight_bookings', function (Blueprint $table) {
            $table->id();
            $table->string('freight_booking_no')->unique();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('rfq_id')->nullable();
            $table->string('rfq_no')->nullable();
            $table->string('job_source', 10)->default('cfr');
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('customer_invoice_no')->nullable();
            $table->date('customer_invoice_date')->nullable();
            $table->string('agent_invoice_no')->nullable();
            $table->unsignedBigInteger('salesperson_id')->nullable();
            $table->unsignedBigInteger('overseas_agent_id')->nullable();
            $table->unsignedBigInteger('shipping_carrier_id')->nullable();
            $table->date('booking_date');
            $table->string('service_type');
            $table->string('cargo_service_type')->nullable();
            $table->string('move_type')->nullable();
            $table->string('consignment_note_no')->nullable();
            $table->date('consignment_note_date')->nullable();
            $table->string('country_of_origin')->nullable();
            $table->decimal('commission_amount', 16, 3)->nullable();
            $table->decimal('commission_exchange_rate', 15, 6)->nullable();
            $table->decimal('commission_bdt_amount', 16, 3)->nullable();
            $table->decimal('do_charge_bdt', 16, 3)->nullable();
            $table->string('incoterms')->nullable();
            $table->string('currency')->default('BDT');
            $table->string('pol')->nullable();
            $table->string('pod')->nullable();
            $table->string('place_of_receipt')->nullable();
            $table->string('place_of_delivery')->nullable();
            $table->text('commodity_description')->nullable();
            $table->json('hs_codes')->nullable();
            $table->string('vessel_name')->nullable();
            $table->string('voyage_no')->nullable();
            $table->string('flight_no')->nullable();
            $table->date('flight_date')->nullable();
            $table->string('bl_no')->nullable();
            $table->string('mbl_mawb_no')->nullable();
            $table->date('mbl_mawb_date')->nullable();
            $table->string('hbl_hawb_no')->nullable();
            $table->date('hbl_hawb_date')->nullable();
            $table->string('lc_no')->nullable();
            $table->string('cad_no')->nullable();
            $table->string('tt_no')->nullable();
            $table->string('lc_tt_cad_no')->nullable();
            $table->string('rfq_tender_no')->nullable();
            $table->string('igm_no')->nullable();
            $table->string('delivery_order_no')->nullable();
            $table->date('etd')->nullable();
            $table->date('eta')->nullable();
            $table->decimal('exchange_rate', 15, 6)->nullable();
            $table->decimal('buy_amount', 16, 3)->nullable();
            $table->decimal('buy_bdt_amount', 16, 3)->nullable();
            $table->decimal('sell_amount', 16, 3)->nullable();
            $table->decimal('sell_bdt_amount', 16, 3)->nullable();
            $table->string('status')->default('Draft');
            $table->text('remarks')->nullable();
            $table->timestamps();
        });

        Schema::create('nas_freights_freight_booking_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('freight_booking_id');
            $table->string('item_type');
            $table->string('container_size')->nullable();
            $table->string('container_no')->nullable();
            $table->string('seal_no')->nullable();
            $table->string('package_type')->nullable();
            $table->unsignedInteger('package_qty')->nullable();
            $table->string('vehicle_size')->nullable();
            $table->string('hs_code')->nullable();
            $table->string('commodity')->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('net_weight', 10, 3)->nullable();
            $table->decimal('gross_weight', 10, 3)->nullable();
            $table->decimal('chargeable_weight', 10, 3)->nullable();
            $table->string('weight_unit')->default('KG');
            $table->decimal('volume_cbm', 10, 3)->nullable();
            $table->string('country_of_origin')->nullable();
            $table->boolean('is_dangerous_goods')->default(false);
            $table->string('special_handling')->nullable();
            $table->timestamps();
        });

        Schema::create('nas_freights_freight_booking_other_costs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('freight_booking_id');
            $table->string('description');
            $table->decimal('amount_bdt', 16, 3);
            $table->timestamps();
        });

        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        foreach (['2026_11_12_111641_create_nas_freights_banks_table', '2026_12_23_150001_create_nas_freights_freight_import_booking_bills_table', '2026_12_28_222658_create_nas_freights_payment_refs_table', '2026_12_29_130113_create_nas_freights_rfq_rates_table'] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }

        // Named by their end: the date in front is the day they were made.
        foreach (['add_freight_booking_id_to_nas_freights_rfq_rates_table', 'add_partial_job_columns_to_nas_freights_freight_bookings_table'] as $migration) {
            (require glob(database_path("migrations/*_{$migration}.php"))[0])->up();
        }

        Schema::create('nas_freights_freight_booking_expenses', function (Blueprint $table) {
            $table->id();
            $table->string('expense_no')->nullable();
            $table->string('booking_type')->nullable();
            $table->unsignedBigInteger('booking_id')->nullable();
            $table->string('booking_no')->nullable();
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->string('invoice_no')->nullable();
            $table->decimal('invoice_value_usd', 14, 2)->nullable();
            $table->string('bl_no')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->date('date')->nullable();
            $table->decimal('total_expense_amount', 14, 2)->default(0);
            $table->decimal('total_approved_amount', 14, 2)->default(0);
            $table->text('remarks')->nullable();
            $table->string('status')->nullable();
            $table->unsignedBigInteger('entry_by')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('nas_freights_freight_booking_expense_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('freight_booking_expense_id');
            $table->unsignedBigInteger('expense_head_id')->nullable();
            $table->string('receiptable')->nullable();
            $table->decimal('expense_amount', 14, 2)->default(0);
            $table->decimal('approved_amount', 14, 2)->default(0);
            $table->date('expense_date')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::create('nas_freights_expense_heads', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type')->nullable();
            $table->unsignedBigInteger('expense_category_id')->nullable();
            $table->decimal('amount', 14, 2)->nullable();
            $table->string('status')->default('Active');
            $table->timestamps();
        });
    }

    private function seedUserAndCompany(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('type')->default('cnf');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $user = User::create([
            'name'      => 'Super User',
            'username'  => 'super',
            'email'     => 'super@example.com',
            'password'  => bcrypt('secret'),
            'is_active' => true,
        ]);
        $user->forceFill(['is_super' => true])->save();

        $this->actingAs($user);
    }

    private function sessionWithBranch(): array
    {
        return [
            'active_company_id'        => 1,
            'active_company_slug'      => 'nas-freights',
            'active_company_name'      => 'NAS Freights',
            'active_company_type'      => 'freight',
            'nas_freights_branch_id'   => 1,
            'nas_freights_branch_name' => 'Corporate',
            'nas_freights_branch_code' => 'COR',
        ];
    }

    public function test_store_creates_import_booking_with_container_tracking(): void
    {
        $this->withSession($this->sessionWithBranch());

        $response = $this->post(route('nas-freights.freight-import-bookings.store'), [
            'booking_date'      => '2026-08-29',
            'service_type'      => 'Sea',
            'customer_id'       => $this->createCustomer(),
            'pol'               => 'Singapore',
            'pod'               => 'Chittagong',
            'bl_no'             => 'SING-123',
            'etd'               => '2026-08-20',
            'eta'               => '2026-09-05',
            'status'            => 'In-Transit',
            'items'             => [[
                'item_type'      => 'container',
                'container_size' => '40HC',
                'container_no'   => 'MSCU1234567',
                'seal_no'        => 'SL889900',
                'hs_code'        => '848190',
                'commodity'      => 'VALVES',
                'quantity'       => 1,
                'gross_weight'   => 12500.5,
                'weight_unit'    => 'KG',
            ]],
        ]);

        $response->assertRedirect(route('nas-freights.freight-import-bookings.index'));

        $booking = NasFreightsFreightBooking::first();
        $this->assertNotNull($booking);
        $this->assertStringStartsWith('NASIMP', $booking->freight_booking_no);
        $this->assertNull($booking->bl_no);
        $this->assertSame(1, $booking->branch_id);
        $this->assertSame(1, $booking->items()->count());
        $this->assertSame('MSCU1234567', $booking->items()->first()->container_no);
        $this->assertSame('SL889900', $booking->items()->first()->seal_no);
    }

    public function test_freight_booking_numbers_increment(): void
    {
        $this->travelTo('2026-12-28');

        $first = $this->createBooking();
        $second = $this->createBooking();

        $this->assertSame('NASIMP260001', $first->freight_booking_no);
        $this->assertSame('NASIMP260002', $second->freight_booking_no);
    }

    public function test_freight_booking_serial_restarts_each_year_and_ignores_old_numbers(): void
    {
        $this->travelTo('2026-01-01');
        $this->createBooking(['freight_booking_no' => 'FIB-0005']);
        $this->createBooking(['freight_booking_no' => 'NASIMP250007']);

        $this->assertSame('NASIMP260001', NasFreightsFreightBooking::generateFreightBookingNo());
    }

    public function test_freight_booking_serial_grows_past_9999(): void
    {
        $this->travelTo('2026-12-28');
        $this->createBooking(['freight_booking_no' => 'NASIMP269999']);

        $this->assertSame('NASIMP2610000', $this->createBooking()->freight_booking_no);
        $this->assertSame('NASIMP2610001', $this->createBooking()->freight_booking_no);
    }

    public function test_update_modifies_import_booking_and_rewrites_items(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = NasFreightsFreightBooking::create([
            'freight_booking_no' => NasFreightsFreightBooking::generateFreightBookingNo(),
            'branch_id'          => 1,
            'booking_date'       => now()->toDateString(),
            'service_type'       => 'Sea',
            'bl_no'              => 'OLD-BL',
        ]);

        $this->put(route('nas-freights.freight-import-bookings.update', $booking->id), [
            'customer_id'  => $this->createCustomer(),
            'booking_date' => '2026-08-29',
            'service_type' => 'Sea',
            'bl_no'        => 'NEW-BL',
            'items'        => [[
                'item_type'    => 'package',
                'package_type' => 'Carton',
                'quantity'     => 5,
            ]],
        ])->assertRedirect();

        $this->assertSame('OLD-BL', $booking->fresh()->bl_no);
        $this->assertSame(1, $booking->items()->count());
        $this->assertSame('Carton', $booking->items()->first()->package_type);
        $this->assertSame(5, $booking->items()->first()->quantity);
    }

    public function test_export_rfq_cannot_convert_to_import_booking(): void
    {
        $this->withSession($this->sessionWithBranch());

        $rfq = NasFreightsRfq::create([
            'rfq_no'       => 'RFQ000001',
            'branch_id'    => 1,
            'rfq_date'     => now()->toDateString(),
            'type'         => 'export',
            'service_type' => 'FCL',
            'status'       => 'Win',
        ]);

        $this->get(route('nas-freights.rfqs.booking-jobs.create', $rfq->id))
            ->assertRedirect(route('nas-freights.rfqs.show', $rfq->id))
            ->assertSessionHas('error');
        $this->post(route('nas-freights.rfqs.booking-jobs.store', $rfq->id), $this->payload())
            ->assertRedirect(route('nas-freights.rfqs.show', $rfq->id))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('nas_freights_freight_bookings', 0);
        $this->assertNull($rfq->fresh()->converted_freight_booking_id);
    }

    public function test_import_rfq_converts_to_freight_import_booking(): void
    {
        $this->withSession($this->sessionWithBranch());

        $rfq = NasFreightsRfq::create([
            'rfq_no'       => 'RFQ000002',
            'branch_id'    => 1,
            'rfq_date'     => now()->toDateString(),
            'type'         => 'import',
            'service_type' => 'FCL',
            'currency'     => 'BDT',
            'pol'          => 'Shanghai',
            'pod'          => 'Chittagong',
            'status'       => 'Win',
        ]);

        $rfq->items()->create([
            'item_type'      => 'container',
            'container_size' => '40HC',
            'commodity'      => 'MACHINERY',
            'quantity'       => 1,
            'gross_weight'   => 8000,
            'weight_unit'    => 'KG',
        ]);

        $this->confirmRfqJob($rfq, ['customer_id' => $this->createCustomer()])
            ->assertRedirect(route('nas-freights.rfqs.show', $rfq->id))
            ->assertSessionHas('success');

        $booking = NasFreightsFreightBooking::first();
        $this->assertNotNull($booking);
        $this->assertStringStartsWith('NASIMP', $booking->freight_booking_no);
        $this->assertSame('RFQ000002', $booking->rfq_no);
        $this->assertSame('Sea', $booking->service_type);
        $this->assertSame('FCL', $booking->cargo_service_type);
        $this->assertSame('1.000000', $booking->exchange_rate);
        $this->assertSame('40HC', $booking->items()->first()->container_size);
        $this->assertSame(1, $booking->rfq_id);
        $this->assertSame('rfq', $booking->job_source);
    }

    public function test_import_rfq_view_is_full_width_with_a_status_bar_and_no_record_info(): void
    {
        $this->withSession($this->sessionWithBranch());

        $rfq = NasFreightsRfq::create([
            'rfq_no'       => 'RFQ000010',
            'branch_id'    => 1,
            'rfq_date'     => now()->toDateString(),
            'type'         => 'import',
            'service_type' => 'FCL',
            'currency'     => 'BDT',
            'status'       => 'Win',
        ]);

        $this->get(route('nas-freights.rfqs.show', $rfq->id))
            ->assertOk()
            ->assertSeeInOrder(['Set Status', 'Update Status', 'Booking Jobs', 'Create Booking Job', 'RFQ Information', 'Booking Information'])
            ->assertDontSee('Record Info')
            ->assertDontSee('col-lg-8', false)
            ->assertDontSee('col-lg-4', false);
    }

    public function test_rfq_view_shows_why_a_lose_status_was_rejected(): void
    {
        $this->withSession($this->sessionWithBranch());

        $rfq = NasFreightsRfq::create([
            'rfq_no'       => 'RFQ000011',
            'branch_id'    => 1,
            'rfq_date'     => now()->toDateString(),
            'type'         => 'export',
            'service_type' => 'FCL',
            'status'       => 'Pending',
        ]);

        $html = $this->from(route('nas-freights.rfqs.show', $rfq->id))
            ->followingRedirects()
            ->patch(route('nas-freights.rfqs.update-status', $rfq->id), ['status' => 'Lose'])
            ->assertOk()
            ->assertSee('The lost reason field is required when status is Lose.')
            ->assertDontSee('Booking Jobs')
            ->getContent();

        $this->assertMatchesRegularExpression('/value="Lose"\s+checked/', $html);
        $this->assertStringContainsString('<div id="lostReasonWrap" style="">', $html);
        $this->assertSame('Pending', $rfq->fresh()->status);
    }

    public function test_import_job_view_is_full_width_and_keeps_status_and_notes(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking(['status' => 'Confirmed', 'remarks' => 'Handle with care']);

        $this->get(route('nas-freights.freight-import-bookings.show', $booking->id))
            ->assertOk()
            ->assertSee('status-pill status-Confirmed', false)
            ->assertSeeInOrder(['Common Details', 'Sea Details', 'Notes', 'Handle with care', 'Financial Summary'])
            ->assertDontSee('Record Info')
            ->assertDontSee('col-lg-8', false)
            ->assertDontSee('col-lg-4', false);
    }

    private function createCustomer(): int
    {
        return DB::table('nas_freights_customers')->where('customer_id', 'CUS-0001')->value('id')
            ?? DB::table('nas_freights_customers')->insertGetId([
                'customer_id' => 'CUS-0001',
                'name'        => 'ABC Imports',
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);
    }

    private function createBooking(array $attributes = []): NasFreightsFreightBooking
    {
        $refs = Arr::pull($attributes, 'payment_refs', []);

        $booking = NasFreightsFreightBooking::create(array_merge([
            'freight_booking_no' => NasFreightsFreightBooking::generateFreightBookingNo(),
            'branch_id'          => 1,
            'booking_date'       => now()->toDateString(),
            'service_type'       => 'Sea',
            'lc_tt_cad_no'       => NasFreightsPaymentRef::joined($refs),
        ], $attributes));
        $booking->paymentRefs()->createMany($refs);

        return $booking;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'customer_id'  => $this->createCustomer(),
            'booking_date' => '2026-10-06',
            'service_type' => 'Sea',
        ], $overrides);
    }

    public function test_store_saves_multiple_hs_codes_trimmed_and_deduplicated(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload([
            'hs_codes' => ['  6109.10 ', '', '6109.10', '4203.21'],
        ]))->assertRedirect(route('nas-freights.freight-import-bookings.index'));

        $this->assertSame(['6109.10', '4203.21'], NasFreightsFreightBooking::first()->hs_codes);
    }

    public function test_store_saves_null_hs_codes_when_all_inputs_blank(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload([
            'hs_codes' => ['', '  '],
        ]))->assertRedirect();

        $this->assertNull(NasFreightsFreightBooking::first()->hs_codes);
    }

    public function test_store_ignores_item_level_hs_code_and_commodity(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload([
            'items' => [[
                'item_type' => 'container',
                'hs_code'   => '848190',
                'commodity' => 'VALVES',
                'quantity'  => 1,
            ]],
        ]))->assertRedirect();

        $item = NasFreightsFreightBooking::first()->items()->first();
        $this->assertNull($item->hs_code);
        $this->assertNull($item->commodity);
    }

    public function test_store_rejects_invalid_hs_codes_and_package_qty(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload([
            'hs_codes' => [str_repeat('9', 51)],
        ]))->assertSessionHasErrors('hs_codes.0');

        foreach (['0', '-5', 'abc', '1.5'] as $bad) {
            $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload([
                'items' => [['item_type' => 'container', 'package_qty' => $bad]],
            ]))->assertSessionHasErrors('items.0.package_qty');
        }

        $this->assertDatabaseCount('nas_freights_freight_bookings', 0);
    }

    public function test_update_rewrites_and_clears_hs_codes(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking(['hs_codes' => ['1111.11']]);

        $this->put(route('nas-freights.freight-import-bookings.update', $booking->id), $this->payload([
            'hs_codes' => ['2222.22', '3333.33'],
        ]))->assertRedirect();
        $this->assertSame(['2222.22', '3333.33'], $booking->fresh()->hs_codes);

        $this->put(route('nas-freights.freight-import-bookings.update', $booking->id), $this->payload())
            ->assertRedirect();
        $this->assertNull($booking->fresh()->hs_codes);
    }

    public function test_store_ignores_removed_place_igm_and_do_inputs(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload([
            'place_of_receipt'  => 'Shanghai',
            'place_of_delivery' => 'Dhaka',
            'igm_no'            => '2026-001234',
            'delivery_order_no' => 'DO-8899',
        ]))->assertRedirect();

        $booking = NasFreightsFreightBooking::first();
        $this->assertNull($booking->place_of_receipt);
        $this->assertNull($booking->place_of_delivery);
        $this->assertNull($booking->igm_no);
        $this->assertNull($booking->delivery_order_no);
    }

    public function test_update_keeps_existing_place_igm_and_do_values(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking([
            'place_of_receipt'  => 'Shanghai',
            'place_of_delivery' => 'Dhaka',
            'igm_no'            => 'OLD-IGM',
            'delivery_order_no' => 'OLD-DO',
        ]);

        $this->put(route('nas-freights.freight-import-bookings.update', $booking->id), $this->payload([
            'pol' => 'Singapore',
        ]))->assertRedirect();

        $booking->refresh();
        $this->assertSame('Singapore', $booking->pol);
        $this->assertSame('Shanghai', $booking->place_of_receipt);
        $this->assertSame('Dhaka', $booking->place_of_delivery);
        $this->assertSame('OLD-IGM', $booking->igm_no);
        $this->assertSame('OLD-DO', $booking->delivery_order_no);
    }

    public function test_edit_page_has_no_place_igm_or_do_inputs(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking(['igm_no' => 'OLD-IGM']);

        $this->get(route('nas-freights.freight-import-bookings.edit', $booking->id))
            ->assertOk()
            ->assertDontSee('name="place_of_receipt"', false)
            ->assertDontSee('name="place_of_delivery"', false)
            ->assertDontSee('name="igm_no"', false)
            ->assertDontSee('name="delivery_order_no"', false)
            ->assertSee('name="pol"', false)
            ->assertDontSee('name="bl_no"', false);
    }

    /**
     * @return array<string, string>
     */
    private function documentRefs(string $suffix = '1'): array
    {
        return [
            'flight_no'     => 'BG-147-'.$suffix,
            'flight_date'   => '2026-10-01',
            'mbl_mawb_no'   => 'MAWB-'.$suffix,
            'mbl_mawb_date' => '2026-10-02',
            'hbl_hawb_no'   => 'HAWB-'.$suffix,
            'hbl_hawb_date' => '2026-10-03',
            'payment_refs'  => [['type' => 'LC', 'ref_no' => 'LC-'.$suffix]],
            'rfq_tender_no' => 'TND-'.$suffix,
        ];
    }

    public function test_store_saves_flight_and_document_reference_fields(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload(['service_type' => 'Air'] + $this->documentRefs()))
            ->assertRedirect(route('nas-freights.freight-import-bookings.index'));

        $booking = NasFreightsFreightBooking::first();
        $this->assertSame('BG-147-1', $booking->flight_no);
        $this->assertSame('2026-10-01', $booking->flight_date->format('Y-m-d'));
        $this->assertSame('MAWB-1', $booking->mbl_mawb_no);
        $this->assertSame('2026-10-02', $booking->mbl_mawb_date->format('Y-m-d'));
        $this->assertSame('HAWB-1', $booking->hbl_hawb_no);
        $this->assertSame('2026-10-03', $booking->hbl_hawb_date->format('Y-m-d'));
        $this->assertSame('LC: LC-1', $booking->lc_tt_cad_no);
        $this->assertSame('TND-1', $booking->rfq_tender_no);
    }

    public function test_store_saves_null_for_blank_flight_and_document_reference_fields(): void
    {
        $this->withSession($this->sessionWithBranch());

        $blank = array_fill_keys(array_keys($this->documentRefs()), '');
        $blank['payment_refs'] = [['type' => '', 'ref_no' => '']];

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload(['service_type' => 'Air'] + $blank))
            ->assertRedirect();

        $booking = NasFreightsFreightBooking::first();
        foreach (array_keys(Arr::except($blank, 'payment_refs')) as $column) {
            $this->assertNull($booking->{$column}, $column.' should be null');
        }
        $this->assertNull($booking->lc_tt_cad_no);
        $this->assertSame(0, $booking->paymentRefs()->count());
    }

    public function test_store_rejects_invalid_flight_and_document_reference_fields(): void
    {
        $this->withSession($this->sessionWithBranch());

        $invalid = [];
        foreach (['flight_date', 'mbl_mawb_date', 'hbl_hawb_date'] as $dateField) {
            $invalid[$dateField] = 'not-a-date';
        }
        foreach (['flight_no', 'mbl_mawb_no', 'hbl_hawb_no', 'rfq_tender_no'] as $textField) {
            $invalid[$textField] = str_repeat('X', 256);
        }
        $refs = ['payment_refs' => [['type' => 'LC', 'ref_no' => str_repeat('X', 256)]]];

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload($invalid + $refs))
            ->assertSessionHasErrors([...array_keys($invalid), 'payment_refs.0.ref_no']);

        $this->assertDatabaseCount('nas_freights_freight_bookings', 0);
    }

    public function test_update_rewrites_and_clears_flight_and_document_reference_fields(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking(['service_type' => 'Air'] + $this->documentRefs('old'));

        $this->put(route('nas-freights.freight-import-bookings.update', $booking->id), $this->payload(['service_type' => 'Air'] + $this->documentRefs('new')))
            ->assertRedirect();

        $booking->refresh();
        $this->assertSame('BG-147-new', $booking->flight_no);
        $this->assertSame('TND-new', $booking->rfq_tender_no);
        $this->assertSame('HAWB-new', $booking->hbl_hawb_no);

        $this->put(route('nas-freights.freight-import-bookings.update', $booking->id), $this->payload(['service_type' => 'Air']))
            ->assertRedirect();

        $booking->refresh();
        foreach (array_keys(Arr::except($this->documentRefs(), 'payment_refs')) as $column) {
            $this->assertNull($booking->{$column}, $column.' should be cleared');
        }
        $this->assertNull($booking->lc_tt_cad_no);
        $this->assertSame(0, $booking->paymentRefs()->count());
    }

    public function test_several_lc_tt_cad_numbers_are_saved_replaced_and_deleted_with_the_job(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload(['payment_refs' => [
            ['type' => 'LC', 'ref_no' => '111'],
            ['type' => '', 'ref_no' => ''],
            ['type' => 'CAD', 'ref_no' => '222'],
        ]]))->assertSessionHasNoErrors();
        $booking = NasFreightsFreightBooking::firstOrFail();

        $this->assertSame('LC: 111, CAD: 222', $booking->lc_tt_cad_no);
        $this->assertSame(['LC', 'CAD'], $booking->paymentRefs()->pluck('type')->all());

        $this->put(route('nas-freights.freight-import-bookings.update', $booking->id), $this->payload([
            'payment_refs' => [['type' => 'TT', 'ref_no' => '333']],
        ]))->assertSessionHasNoErrors();

        $this->assertSame('TT: 333', $booking->refresh()->lc_tt_cad_no);
        $this->assertSame(['333'], $booking->paymentRefs()->pluck('ref_no')->all());

        $booking->delete();

        $this->assertDatabaseCount('nas_freights_payment_refs', 0);
    }

    public function test_an_lc_tt_cad_row_needs_both_a_known_type_and_a_number(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload(['payment_refs' => [
            ['type' => '', 'ref_no' => '111'],
            ['type' => 'LC', 'ref_no' => ''],
            ['type' => 'DD', 'ref_no' => '222'],
        ]]))->assertSessionHasErrors(['payment_refs.0.type', 'payment_refs.1.ref_no', 'payment_refs.2.type']);

        $this->assertDatabaseCount('nas_freights_freight_bookings', 0);
    }

    public function test_edit_page_renders_flight_and_document_reference_inputs(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking(['service_type' => 'Air'] + $this->documentRefs());

        $response = $this->get(route('nas-freights.freight-import-bookings.edit', $booking->id))->assertOk();

        foreach (Arr::except($this->documentRefs(), 'payment_refs') as $column => $value) {
            $response->assertSee('name="'.$column.'"', false)
                ->assertSee('value="'.$value.'"', false);
        }
        $response->assertSee('var existingPaymentRefs = [{"type":"LC","ref_no":"LC-1"}]', false);

        $response->assertSee('MAWB No')
            ->assertSee('HAWB No')
            ->assertSee('Tender No');
    }

    public function test_create_page_groups_related_booking_fields_into_sections(): void
    {
        $this->withSession($this->sessionWithBranch());

        $response = $this->get(route('nas-freights.freight-import-bookings.create'))->assertOk();

        $response->assertSeeInOrder([
            'aria-label="Job &amp; Parties"', 'name="booking_date"', 'name="status"', 'name="incoterms"',
            'name="customer_id"', 'name="salesperson_id"', 'name="overseas_agent_id"',
            'aria-label="Routing &amp; Schedule"', 'name="pol"', 'name="pod"', 'name="etd"', 'name="eta"',
            'aria-label="Documents &amp; References"', 'name="rfq_tender_no"', 'id="paymentRefList"',
            'aria-label="Commercial &amp; Payment"', 'name="customer_invoice_no"', 'name="customer_invoice_date"',
            'name="agent_invoice_no"', 'name="country_of_origin"',
            'aria-label="Cargo Description"', 'name="commodity_description"', 'id="hsCodeList"', 'name="remarks"',
            'name="service_type"', 'data-pane="Sea"', 'data-pane="Air"', 'data-pane="Road"',
            'name="currency"', 'name="exchange_rate"', 'name="buy_amount"', 'name="sell_amount"',
            'name="commission_amount"', 'name="do_charge_bdt"', 'name="other_costs[0][description]"',
        ], false);

        $labelledInputs = [
            'fbBookingDate', 'fbStatus', 'customerSelect', 'salespersonSelect',
            'overseasAgentSelect', 'fbPol', 'fbPod', 'fbEtd', 'fbEta', 'fbIncoterms', 'fbCountryOfOrigin', 'fbRemarks',
            'fbSea_shipping_carrier_id', 'fbAir_mbl_mawb_no', 'fbRoad_consignment_note_no',
            'fbCurrency', 'fbExchangeRate', 'fbBuyAmount', 'fbSellAmount', 'fbCommissionAmount', 'fbDoCharge',
        ];

        foreach ($labelledInputs as $id) {
            $response->assertSee('for="'.$id.'"', false)
                ->assertSee('id="'.$id.'"', false);
        }

        $response->assertDontSee('From RFQ')
            ->assertDontSee('<legend', false);
    }

    public function test_edit_page_shows_source_rfq_next_to_rfq_tender_no(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking(['rfq_no' => 'RFQ-SRC-1', 'rfq_tender_no' => 'TND-9']);

        $this->get(route('nas-freights.freight-import-bookings.edit', $booking->id))
            ->assertOk()
            ->assertSeeInOrder([
                'aria-label="Documents &amp; References"', 'name="rfq_tender_no"', 'for="fbFromRfq"', 'value="RFQ-SRC-1"',
                'aria-label="Commercial &amp; Payment"',
            ], false);
    }

    public function test_show_page_lists_flight_and_document_references_only_when_they_apply(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking(['service_type' => 'Air'] + $this->documentRefs());
        $this->get(route('nas-freights.freight-import-bookings.show', $booking->id))
            ->assertOk()
            ->assertSee('Air Details')
            ->assertSee('Flight No')
            ->assertSee('BG-147-1')
            ->assertSee('01 Oct 2026')
            ->assertSee('MAWB-1')
            ->assertSee('HAWB-1')
            ->assertSee('LC / TT / CAD / PI / PO No')
            ->assertSee('LC-1')
            ->assertSee('TND-1');

        $empty = $this->createBooking();
        $this->get(route('nas-freights.freight-import-bookings.show', $empty->id))
            ->assertOk()
            ->assertSee('Sea Details')
            ->assertSee('MBL No')
            ->assertDontSee('Flight No')
            ->assertDontSee('Consignment Note');
    }

    /**
     * @return array<string, mixed>
     */
    private function weightRow(): array
    {
        return [
            'item_type'         => 'container',
            'quantity'          => 1,
            'net_weight'        => 900.5,
            'gross_weight'      => 1000.25,
            'chargeable_weight' => 1200,
            'weight_unit'       => 'KG',
        ];
    }

    public function test_non_air_booking_saves_net_and_gross_weight_and_drops_chargeable(): void
    {
        $this->withSession($this->sessionWithBranch());

        foreach (['Sea', 'Road'] as $mode) {
            NasFreightsFreightBooking::query()->delete();

            $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload([
                'service_type' => $mode,
                'items'        => [$this->weightRow()],
            ]))->assertRedirect();

            $item = NasFreightsFreightBooking::first()->items()->first();
            $this->assertEquals(900.5, $item->net_weight, $mode);
            $this->assertEquals(1000.25, $item->gross_weight, $mode);
            $this->assertNull($item->chargeable_weight, $mode);
        }
    }

    public function test_air_booking_saves_all_three_weights_as_package_rows(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload([
            'service_type' => 'Air',
            'items'        => [$this->weightRow()],
        ]))->assertRedirect();

        $item = NasFreightsFreightBooking::first()->items()->first();
        $this->assertSame('package', $item->item_type);
        $this->assertEquals(900.5, $item->net_weight);
        $this->assertEquals(1000.25, $item->gross_weight);
        $this->assertEquals(1200, $item->chargeable_weight);
    }

    public function test_switching_mode_on_update_drops_the_weight_that_no_longer_applies(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking(['service_type' => 'Air']);
        $booking->items()->create(['item_type' => 'container', 'gross_weight' => 500, 'chargeable_weight' => 700]);

        $this->put(route('nas-freights.freight-import-bookings.update', $booking->id), $this->payload([
            'service_type' => 'Sea',
            'items'        => [$this->weightRow()],
        ]))->assertRedirect();

        $item = $booking->items()->first();
        $this->assertEquals(900.5, $item->net_weight);
        $this->assertNull($item->chargeable_weight);

        $this->put(route('nas-freights.freight-import-bookings.update', $booking->id), $this->payload([
            'service_type' => 'Air',
            'items'        => [$this->weightRow()],
        ]))->assertRedirect();

        $item = $booking->items()->first();
        $this->assertEquals(900.5, $item->net_weight);
        $this->assertEquals(1200, $item->chargeable_weight);
    }

    public function test_blank_weights_are_saved_as_null(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload([
            'items' => [['item_type' => 'package', 'net_weight' => '', 'gross_weight' => '', 'chargeable_weight' => '']],
        ]))->assertRedirect();

        $item = NasFreightsFreightBooking::first()->items()->first();
        $this->assertNull($item->net_weight);
        $this->assertNull($item->gross_weight);
        $this->assertNull($item->chargeable_weight);
    }

    public function test_store_rejects_invalid_weights(): void
    {
        $this->withSession($this->sessionWithBranch());

        foreach (['net_weight', 'gross_weight', 'chargeable_weight'] as $field) {
            foreach (['-1', 'abc', '10000000'] as $bad) {
                $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload([
                    'items' => [['item_type' => 'container', $field => $bad]],
                ]))->assertSessionHasErrors('items.0.'.$field);
            }
        }

        $this->assertDatabaseCount('nas_freights_freight_bookings', 0);
    }

    public function test_edit_page_renders_weight_columns_and_prefills_values(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking(['service_type' => 'Air']);
        $booking->items()->create(['item_type' => 'container', 'gross_weight' => 1000, 'chargeable_weight' => 1200]);

        $this->get(route('nas-freights.freight-import-bookings.edit', $booking->id))
            ->assertOk()
            ->assertSee('id="fbModeAir"', false)
            ->assertSee('name="items[0][net_weight]"', false)
            ->assertSee('name="items[0][gross_weight]"', false)
            ->assertSee('name="items[0][chargeable_weight]"', false)
            ->assertSee('Net Weight')
            ->assertSee('Gross Weight')
            ->assertSee('Chargeable Weight')
            ->assertSee('"chargeable_weight":', false);
    }

    public function test_edit_page_cargo_table_is_responsive_and_labelled(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $booking->items()->create(['item_type' => 'container', 'gross_weight' => 1000]);

        $response = $this->get(route('nas-freights.freight-import-bookings.edit', $booking->id))->assertOk();

        $response->assertSee('class="cargo-scroll"', false)
            ->assertSee('@container cargo', false)
            ->assertDontSee('min-width:1520px', false)
            ->assertDontSee('style="font-size:.72rem;"', false);

        foreach (['Item Type', 'Qty', 'Container Size', 'Pkg Qty', 'Pkg Unit', 'Container No', 'Seal No', 'Vehicle Size', 'Package Unit', 'PKGS / PCS', 'Net Weight', 'Gross Weight', 'Chargeable Weight', 'Wt Unit', 'CBM', 'Cargo Type', 'Special Handling'] as $label) {
            $response->assertSee('data-label="'.$label.'"', false);
        }

        foreach (['Item type', 'Quantity', 'Container size', 'Package type', 'Package unit', 'Container number', 'Seal number', 'Truck, trailer or vehicle size', 'Net weight', 'Gross weight', 'Chargeable weight', 'Volume in CBM', 'Cargo type', 'Special handling', 'Remove cargo row'] as $ariaLabel) {
            $response->assertSee('aria-label="'.$ariaLabel.'"', false);
        }
    }

    public function test_show_page_columns_follow_shipment_mode(): void
    {
        $this->withSession($this->sessionWithBranch());

        $air = $this->createBooking(['service_type' => 'Air']);
        $air->items()->create(['item_type' => 'container', 'gross_weight' => 1000, 'chargeable_weight' => 1234.5]);

        $this->get(route('nas-freights.freight-import-bookings.show', $air->id))
            ->assertOk()
            ->assertSee('Chargeable Weight')
            ->assertSee('Net Weight')
            ->assertDontSee('Seal No')
            ->assertSee('1,234.50 KG');

        $sea = $this->createBooking();
        $sea->items()->create(['item_type' => 'container', 'net_weight' => 888, 'gross_weight' => 1000]);

        $this->get(route('nas-freights.freight-import-bookings.show', $sea->id))
            ->assertOk()
            ->assertSee('Net Weight')
            ->assertDontSee('Chargeable Weight')
            ->assertSee('888.00 KG');
    }

    public function test_store_saves_customer_invoice_no_and_date(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload([
            'customer_invoice_no'   => 'INV-2026-0001',
            'customer_invoice_date' => '2026-10-01',
            'agent_invoice_no'      => 'AGT-2026-0009',
        ]))->assertRedirect(route('nas-freights.freight-import-bookings.index'));

        $booking = NasFreightsFreightBooking::first();
        $this->assertSame('INV-2026-0001', $booking->customer_invoice_no);
        $this->assertSame('AGT-2026-0009', $booking->agent_invoice_no);
        $this->assertSame('2026-10-01', $booking->customer_invoice_date->format('Y-m-d'));
    }

    public function test_store_saves_null_customer_invoice_when_blank(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload([
            'customer_invoice_no'   => '',
            'customer_invoice_date' => '',
            'agent_invoice_no'      => '',
        ]))->assertRedirect();

        $booking = NasFreightsFreightBooking::first();
        $this->assertNull($booking->agent_invoice_no);
        $this->assertNull($booking->customer_invoice_no);
        $this->assertNull($booking->customer_invoice_date);
    }

    public function test_store_rejects_invalid_customer_invoice_date_and_long_no(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload([
            'customer_invoice_no'   => str_repeat('A', 256),
            'customer_invoice_date' => 'not-a-date',
            'agent_invoice_no'      => str_repeat('B', 256),
        ]))->assertSessionHasErrors(['customer_invoice_no', 'customer_invoice_date', 'agent_invoice_no']);

        $this->assertDatabaseCount('nas_freights_freight_bookings', 0);
    }

    public function test_update_rewrites_and_clears_customer_invoice(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking([
            'customer_invoice_no'   => 'OLD-INV',
            'customer_invoice_date' => '2026-09-01',
            'agent_invoice_no'      => 'OLD-AGT',
        ]);

        $this->put(route('nas-freights.freight-import-bookings.update', $booking->id), $this->payload([
            'customer_invoice_no'   => 'NEW-INV',
            'customer_invoice_date' => '2026-10-02',
            'agent_invoice_no'      => 'NEW-AGT',
        ]))->assertRedirect();

        $booking->refresh();
        $this->assertSame('NEW-INV', $booking->customer_invoice_no);
        $this->assertSame('NEW-AGT', $booking->agent_invoice_no);
        $this->assertSame('2026-10-02', $booking->customer_invoice_date->format('Y-m-d'));

        $this->put(route('nas-freights.freight-import-bookings.update', $booking->id), $this->payload())
            ->assertRedirect();

        $booking->refresh();
        $this->assertNull($booking->customer_invoice_no);
        $this->assertNull($booking->customer_invoice_date);
        $this->assertNull($booking->agent_invoice_no);
    }

    public function test_edit_and_show_pages_render_customer_invoice(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking([
            'customer_invoice_no'   => 'INV-7788',
            'customer_invoice_date' => '2026-10-01',
            'agent_invoice_no'      => 'AGT-5566',
        ]);

        $this->get(route('nas-freights.freight-import-bookings.edit', $booking->id))
            ->assertOk()
            ->assertSee('name="customer_invoice_no"', false)
            ->assertSee('value="INV-7788"', false)
            ->assertSee('name="customer_invoice_date"', false)
            ->assertSee('value="2026-10-01"', false)
            ->assertSee('name="agent_invoice_no"', false)
            ->assertSee('value="AGT-5566"', false);

        $this->get(route('nas-freights.freight-import-bookings.show', $booking->id))
            ->assertOk()
            ->assertSee('Customer Invoice No')
            ->assertSee('INV-7788')
            ->assertSee('Customer Invoice Date')
            ->assertSee('01 Oct 2026')
            ->assertSee('Agent Invoice No')
            ->assertSee('AGT-5566');
    }

    public function test_store_saves_package_qty_and_unit_for_container_rows(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload([
            'items' => [[
                'item_type'      => 'container',
                'container_size' => '40HC',
                'package_qty'    => 500,
                'package_unit'   => 'Carton',
                'quantity'       => 1,
            ]],
        ]))->assertRedirect();

        $item = NasFreightsFreightBooking::first()->items()->first();
        $this->assertSame('40HC', $item->container_size);
        $this->assertSame(500, $item->package_qty);
        $this->assertSame('Carton', $item->package_type);
    }

    public function test_store_ignores_package_qty_for_package_rows_and_keeps_package_type(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload([
            'items' => [[
                'item_type'    => 'package',
                'package_type' => 'Pallet',
                'package_qty'  => 999,
                'package_unit' => 'Carton',
                'quantity'     => 3,
            ]],
        ]))->assertRedirect();

        $item = NasFreightsFreightBooking::first()->items()->first();
        $this->assertNull($item->package_qty);
        $this->assertSame('Pallet', $item->package_type);
    }

    public function test_store_allows_container_row_without_package_qty(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload([
            'items' => [[
                'item_type'    => 'container',
                'package_qty'  => '',
                'package_unit' => '',
            ]],
        ]))->assertRedirect();

        $item = NasFreightsFreightBooking::first()->items()->first();
        $this->assertNull($item->package_qty);
        $this->assertNull($item->package_type);
    }

    public function test_edit_page_shows_hs_codes_and_package_columns_without_item_hs_code_or_commodity(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking(['hs_codes' => ['6109.10', '4203.21']]);
        $booking->items()->create([
            'item_type'      => 'container',
            'container_size' => '40HC',
            'package_qty'    => 500,
            'package_type'   => 'Carton',
            'hs_code'        => 'LEGACY-HS',
            'commodity'      => 'LEGACY-COMMODITY',
        ]);

        $this->get(route('nas-freights.freight-import-bookings.edit', $booking->id))
            ->assertOk()
            ->assertSee('name="hs_codes[]"', false)
            ->assertSee('["6109.10","4203.21"]', false)
            ->assertSee('name="items[0][package_qty]"', false)
            ->assertSee('name="items[0][package_unit]"', false)
            ->assertSee('"package_qty":500', false)
            ->assertSee('"package_unit":"Carton"', false)
            ->assertDontSee('name="items[0][hs_code]"', false)
            ->assertDontSee('name="items[0][commodity]"', false)
            ->assertDontSee('LEGACY-HS')
            ->assertDontSee('LEGACY-COMMODITY');
    }

    public function test_show_page_lists_hs_codes_and_package_columns(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking(['hs_codes' => ['6109.10', '4203.21']]);
        $booking->items()->create([
            'item_type'      => 'container',
            'container_size' => '40HC',
            'package_qty'    => 500,
            'package_type'   => 'Carton',
        ]);

        $this->get(route('nas-freights.freight-import-bookings.show', $booking->id))
            ->assertOk()
            ->assertSee('6109.10')
            ->assertSee('4203.21')
            ->assertSee('Pkg Qty')
            ->assertSee('Pkg Unit')
            ->assertSee('Carton');
    }

    public function test_import_rfq_conversion_carries_item_hs_codes_to_booking(): void
    {
        $this->withSession($this->sessionWithBranch());

        $rfq = NasFreightsRfq::create([
            'rfq_no'       => 'RFQ000003',
            'branch_id'    => 1,
            'rfq_date'     => now()->toDateString(),
            'type'         => 'import',
            'service_type' => 'FCL',
            'currency'     => 'BDT',
            'status'       => 'Win',
        ]);
        $rfq->items()->create(['item_type' => 'container', 'hs_code' => '8481.90', 'quantity' => 1]);
        $rfq->items()->create(['item_type' => 'container', 'hs_code' => ' 8481.90 ', 'quantity' => 1]);
        $rfq->items()->create(['item_type' => 'package', 'hs_code' => '7318.15', 'quantity' => 2]);
        $rfq->items()->create(['item_type' => 'package', 'quantity' => 1]);

        $this->confirmRfqJob($rfq, ['customer_id' => $this->createCustomer()])->assertSessionHasNoErrors();

        $this->assertSame(['8481.90', '7318.15'], NasFreightsFreightBooking::first()->hs_codes);
    }

    private function fieldsetTag(string $html, string $pane): string
    {
        preg_match('/<fieldset[^>]*data-pane="'.$pane.'"[^>]*>/', $html, $matches);

        return $matches[0] ?? '';
    }

    /**
     * Asserts that the given shipment mode tab is the only one that is filled and submitted.
     */
    private function assertOnlyPaneEnabled(string $html, string $enabled): void
    {
        foreach (['Sea', 'Air', 'Road'] as $pane) {
            $tag = $this->fieldsetTag($html, $pane);

            $this->assertNotSame('', $tag, $pane.' tab is missing');
            $this->assertSame($pane !== $enabled, (bool) preg_match('/\sdisabled[\s>]/', $tag), $pane.' tab');
        }
    }

    public function test_create_page_has_a_tab_per_shipment_mode_and_only_the_chosen_one_is_enabled(): void
    {
        $this->withSession($this->sessionWithBranch());

        $response = $this->get(route('nas-freights.freight-import-bookings.create'))->assertOk();

        foreach (NasFreightsFreightBooking::shipmentModes() as $mode) {
            $response->assertSee('id="fbMode'.$mode.'"', false);
        }

        $this->assertOnlyPaneEnabled($response->getContent(), 'Sea');
        $this->assertSame(3, substr_count($response->getContent(), 'name="service_type"'));
        $response->assertDontSee('id="fbModeHandling"', false)
            ->assertDontSee('id="fbModeOther"', false);
    }

    public function test_every_typed_field_and_empty_choice_has_a_placeholder(): void
    {
        $this->withSession($this->sessionWithBranch());

        $html = $this->get(route('nas-freights.freight-import-bookings.create'))->assertOk()->getContent();

        $document = new \DOMDocument;
        libxml_use_internal_errors(true);
        $document->loadHTML($html);
        libxml_clear_errors();
        $page = new \DOMXPath($document);

        $typed = $page->query('//form[@id="fbForm"]//input[(@type="text" or @type="number") and not(@readonly)]');
        $this->assertGreaterThan(40, $typed->length);

        foreach ($typed as $input) {
            $this->assertNotSame('', $input->getAttribute('placeholder'), $input->getAttribute('name'));
        }

        foreach ($page->query('//form[@id="fbForm"]//select/option[@value=""]') as $option) {
            $this->assertNotSame('-- Select --', trim($option->textContent), $option->parentNode->getAttribute('name'));
        }

        foreach ($page->query('//form[@id="fbForm"]//select[contains(@class, "carrier-select")]') as $select) {
            $this->assertStringStartsWith('Search ', $select->getAttribute('data-placeholder'));
        }
    }

    public function test_create_and_edit_forms_have_no_booking_no_field(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();

        foreach ([
            route('nas-freights.freight-import-bookings.create'),
            route('nas-freights.freight-import-bookings.edit', $booking->id),
        ] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertDontSee('Booking/Job No')
                ->assertDontSee('Auto Generated')
                ->assertDontSee('id="fbBookingNo"', false);
        }
    }

    public function test_every_dropdown_on_the_form_is_a_select2(): void
    {
        $this->withSession($this->sessionWithBranch());

        $html = $this->get(route('nas-freights.freight-import-bookings.create'))->assertOk()->getContent();

        preg_match_all('/<select\b[^>]*>/', $html, $matches);
        $searches = ['customer_id', 'salesperson_id', 'overseas_agent_id', 'shipping_carrier_id'];
        $this->assertGreaterThan(20, count($matches[0]));

        foreach ($matches[0] as $tag) {
            preg_match('/name="([^"]+)"/', $tag, $name);

            if (! in_array($name[1] ?? '', $searches, true)) {
                $this->assertStringContainsString('fb-choice', $tag);
            }
        }
    }

    public function test_handling_and_other_are_no_longer_accepted(): void
    {
        $this->withSession($this->sessionWithBranch());

        foreach (['Handling', 'Other'] as $mode) {
            $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload(['service_type' => $mode]))
                ->assertSessionHasErrors('service_type');
        }

        $this->assertDatabaseCount('nas_freights_freight_bookings', 0);
    }

    public function test_an_older_handling_booking_loses_nothing_when_given_a_mode(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking(['service_type' => 'Handling', 'vessel_name' => 'OLD VESSEL', 'flight_no' => 'OLD-FLIGHT']);

        $edit = $this->get(route('nas-freights.freight-import-bookings.edit', $booking->id))
            ->assertOk()
            ->assertSee('value="OLD VESSEL"', false)
            ->assertSee('value="OLD-FLIGHT"', false);
        $this->assertOnlyPaneEnabled($edit->getContent(), 'Sea');

        $this->get(route('nas-freights.freight-import-bookings.show', $booking->id))
            ->assertOk()
            ->assertSee('OLD VESSEL')
            ->assertSee('OLD-FLIGHT');

        $this->put(route('nas-freights.freight-import-bookings.update', $booking->id), $this->payload(['vessel_name' => 'OLD VESSEL']))
            ->assertSessionHasNoErrors();

        $booking->refresh();
        $this->assertSame('Sea', $booking->service_type);
        $this->assertSame('OLD VESSEL', $booking->vessel_name);
        $this->assertSame('OLD-FLIGHT', $booking->flight_no);
    }

    public function test_edit_page_opens_the_saved_tab_with_its_values(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking(['service_type' => 'Road', 'consignment_note_no' => 'LR-77']);

        $response = $this->get(route('nas-freights.freight-import-bookings.edit', $booking->id))
            ->assertOk()
            ->assertSee('value="LR-77"', false);

        $this->assertOnlyPaneEnabled($response->getContent(), 'Road');
    }

    /**
     * @return array<string, array{string, array<string, string>}>
     */
    public static function modeFieldProvider(): array
    {
        return [
            'sea'  => ['Sea', ['mbl_mawb_no' => 'MBL-1', 'hbl_hawb_no' => 'HBL-1', 'vessel_name' => 'EVER GIVEN', 'voyage_no' => 'V12', 'move_type' => 'CY-CY']],
            'air'  => ['Air', ['mbl_mawb_no' => 'MAWB-1', 'hbl_hawb_no' => 'HAWB-1', 'flight_no' => 'BG-147']],
            'road' => ['Road', ['consignment_note_no' => 'LR-1']],
        ];
    }

    #[DataProvider('modeFieldProvider')]
    public function test_each_shipment_mode_saves_only_its_own_fields(string $mode, array $own): void
    {
        $this->withSession($this->sessionWithBranch());

        $everything = [
            'mbl_mawb_no' => 'X', 'hbl_hawb_no' => 'X', 'vessel_name' => 'X', 'voyage_no' => 'X', 'move_type' => 'CFS-CFS',
            'flight_no'   => 'X', 'consignment_note_no' => 'X',
        ];

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload(array_merge($everything, $own, ['service_type' => $mode])))
            ->assertSessionHasNoErrors();

        $booking = NasFreightsFreightBooking::firstOrFail();

        foreach (array_keys($everything) as $field) {
            $this->assertSame($own[$field] ?? null, $booking->{$field}, $mode.' '.$field);
        }
    }

    public function test_the_job_form_offers_add_new_on_the_cargo_lists(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->get(route('nas-freights.freight-import-bookings.create'))
            ->assertOk()
            ->assertSee('data-lookup="container"', false)
            ->assertSee('data-lookup="package"', false)
            ->assertSee('function setLookupValue', false)
            ->assertSee('[id$="-__add_new__"]', false);
    }

    public function test_an_incoterm_added_for_export_is_not_offered_on_import_booking_or_rfq(): void
    {
        $this->createLookupsTable();
        DB::table('nas_freights_lookups')->insert(['type' => 'export_incoterm', 'name' => 'DAT', 'sort_order' => 12]);
        $this->withSession($this->sessionWithBranch());

        foreach ([route('nas-freights.rfqs.create'), route('nas-freights.freight-import-bookings.create')] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('id="fbIncoterms"', false)
                ->assertDontSee('data-lookup="incoterm"', false)
                ->assertDontSee('value="DAT"', false);
        }
    }

    public function test_cargo_service_type_is_asked_saved_shown_and_copied_from_the_rfq(): void
    {
        $this->withSession($this->sessionWithBranch());
        DB::table('nas_freights_cargo_service_types')->where('name', 'BBK')->update(['is_active' => false]);
        $booking = $this->createBooking(['service_type' => 'Sea', 'cargo_service_type' => 'BBK']);

        foreach ([route('nas-freights.rfqs.create'), route('nas-freights.freight-import-bookings.create')] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('data-lookup="cargo"', false)
                ->assertSee('Select cargo service type')
                ->assertDontSee('value="BBK"', false);
        }

        foreach ([
            route('nas-freights.freight-import-bookings.create'),
            route('nas-freights.freight-import-bookings.edit', $booking->id),
        ] as $url) {
            $this->get($url)->assertSeeInOrder(['id="fbCargoServiceType"', 'id="fbIncoterms"'], false);
        }
        // The RFQ form asks Incoterms first (plan 110).
        $this->get(route('nas-freights.rfqs.create'))->assertSeeInOrder(['id="fbIncoterms"', 'id="fbCargoServiceType"'], false);

        $this->get(route('nas-freights.freight-import-bookings.show', $booking->id))->assertSeeInOrder(['Cargo Service Type', 'Incoterms']);
        $this->get(route('nas-freights.rfqs.show', $this->savedWinRfq()->id))->assertSeeInOrder(['Cargo Service Type', 'Incoterms']);

        // A switched-off value stays on the record that already holds it.
        $this->get(route('nas-freights.freight-import-bookings.edit', $booking->id))->assertSee('value="BBK" selected', false);
        $this->get(route('nas-freights.freight-import-bookings.show', $booking->id))->assertSee('Cargo Service Type');

        $this->put(route('nas-freights.freight-import-bookings.update', $booking->id), $this->payload(['cargo_service_type' => 'FCL']))
            ->assertSessionHasNoErrors();
        $this->assertSame('FCL', $booking->fresh()->cargo_service_type);

        $this->put(route('nas-freights.freight-import-bookings.update', $booking->id), $this->payload(['cargo_service_type' => 'Unlisted']))
            ->assertSessionHasErrors('cargo_service_type');

        $rfq = NasFreightsRfq::firstOrFail();
        $rfq->update(['cargo_service_type' => 'LCL']);
        $this->assertSame('LCL', $rfq->fresh()->draftBookingJob()->cargo_service_type);
    }

    public function test_a_cargo_service_type_is_added_from_the_form(): void
    {
        $this->actingAsUserAllowedOnly(['freight.import-booking.create']);
        $this->withSession($this->sessionWithBranch());
        $store = route('nas-freights.settings.cargo-service-types.store');

        $this->postJson($store, ['name' => 'REEFER'])->assertOk()->assertJsonPath('name', 'REEFER');
        $this->assertDatabaseHas('nas_freights_cargo_service_types', ['name' => 'REEFER', 'sort_order' => 8, 'is_active' => true]);

        $this->postJson($store, ['name' => 'REEFER'])->assertStatus(422)->assertJsonValidationErrors(['name']);
        $this->postJson($store, ['name' => str_repeat('A', 21)])->assertStatus(422)->assertJsonValidationErrors(['name']);
    }

    public function test_a_user_who_cannot_open_the_forms_cannot_add_a_cargo_service_type(): void
    {
        $this->actingAsUserAllowedOnly(['freight.import-booking.view']);
        $this->withSession($this->sessionWithBranch());

        $this->postJson(route('nas-freights.settings.cargo-service-types.store'), ['name' => 'Refused'])->assertForbidden();
        $this->assertDatabaseMissing('nas_freights_cargo_service_types', ['name' => 'Refused']);
    }

    public function test_common_details_are_saved_for_the_job(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload([
            'country_of_origin'  => 'China',
        ]))->assertSessionHasNoErrors();

        $booking = NasFreightsFreightBooking::firstOrFail();
        $this->assertSame('China', $booking->country_of_origin);
    }

    public function test_road_rows_keep_vehicle_size_and_drop_container_and_seal_no(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload([
            'service_type' => 'Road',
            'items'        => [[
                'item_type'      => 'container',
                'container_size' => '20GP',
                'vehicle_size'   => '20 ft trailer',
                'container_no'   => 'MSCU1',
                'seal_no'        => 'SL1',
            ]],
        ]))->assertSessionHasNoErrors();

        $item = NasFreightsFreightBooking::firstOrFail()->items()->firstOrFail();
        $this->assertSame('20 ft trailer', $item->vehicle_size);
        $this->assertSame('20GP', $item->container_size);
        $this->assertNull($item->container_no);
        $this->assertNull($item->seal_no);
    }

    public function test_update_keeps_other_header_fields_until_the_mode_changes(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking(['vessel_name' => 'OLD VESSEL', 'flight_no' => 'KEEP-1']);

        $this->put(route('nas-freights.freight-import-bookings.update', $booking->id), $this->payload([
            'vessel_name' => 'NEW VESSEL',
        ]))->assertSessionHasNoErrors();

        $this->assertSame('NEW VESSEL', $booking->fresh()->vessel_name);
        $this->assertSame('KEEP-1', $booking->fresh()->flight_no);

        $this->put(route('nas-freights.freight-import-bookings.update', $booking->id), $this->payload([
            'service_type' => 'Air',
            'flight_no'    => 'BG-1',
        ]))->assertSessionHasNoErrors();

        $this->assertNull($booking->fresh()->vessel_name);
        $this->assertSame('BG-1', $booking->fresh()->flight_no);
    }

    public function test_a_validation_error_keeps_the_typed_rows_and_costs(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->followingRedirects()
            ->from(route('nas-freights.freight-import-bookings.create'))
            ->post(route('nas-freights.freight-import-bookings.store'), [
                'booking_date' => '2026-10-06',
                'service_type' => 'Road',
                'hs_codes'     => ['9999.99'],
                'items'        => [['item_type' => 'package', 'vehicle_size' => 'Typed trailer']],
                'other_costs'  => [['description' => 'Typed cost', 'amount_bdt' => '55']],
            ])
            ->assertOk()
            ->assertSee('id="fbErrorSummary"', false)
            ->assertSee('The customer field is required.')
            ->assertSee('"vehicle_size":"Typed trailer"', false)
            ->assertSee('"description":"Typed cost"', false)
            ->assertSee('["9999.99"]', false);

        $this->assertDatabaseCount('nas_freights_freight_bookings', 0);
    }

    public function test_a_booking_of_another_branch_is_not_found(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking(['branch_id' => 2]);

        $this->get(route('nas-freights.freight-import-bookings.show', $booking->id))->assertNotFound();
        $this->get(route('nas-freights.freight-import-bookings.edit', $booking->id))->assertNotFound();
        $this->put(route('nas-freights.freight-import-bookings.update', $booking->id), $this->payload())->assertNotFound();
        $this->deleteJson(route('nas-freights.freight-import-bookings.destroy', $booking->id))->assertNotFound();

        $this->assertSame(2, $booking->fresh()->branch_id);
    }

    public function test_salesperson_is_a_central_employee(): void
    {
        $this->withSession($this->sessionWithBranch());

        $employeeId = DB::table('employees')->insertGetId(['name' => 'Sales Person One', 'code' => 'E1', 'is_active' => true]);

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload(['salesperson_id' => $employeeId]))
            ->assertSessionHasNoErrors();

        $booking = NasFreightsFreightBooking::firstOrFail();
        $this->assertSame($employeeId, $booking->salesperson_id);
        $this->get(route('nas-freights.freight-import-bookings.edit', $booking->id))->assertSee('Sales Person One');
        $this->get(route('nas-freights.freight-import-bookings.show', $booking->id))->assertSee('Sales Person One');

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload(['salesperson_id' => 999]))
            ->assertSessionHasErrors('salesperson_id');
    }

    public function test_store_rejects_unknown_mode_cargo_type_and_move_type(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload([
            'service_type'       => 'FCL',
            'move_type'          => 'DOOR-DOOR',
        ]))->assertSessionHasErrors(['service_type', 'move_type']);

        $this->assertDatabaseCount('nas_freights_freight_bookings', 0);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function usdJob(array $overrides = []): array
    {
        return $this->payload(array_merge([
            'currency'          => 'USD',
            'exchange_rate'     => 110,
            'buy_amount'        => 1000,
            'sell_amount'       => 1200,
            'commission_amount' => 50,
            'do_charge_bdt'     => 3000,
            'other_costs'       => [['description' => 'Port handling', 'amount_bdt' => 2000]],
        ], $overrides));
    }

    public function test_financial_summary_works_out_bdt_values_profit_and_loss(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->usdJob())->assertSessionHasNoErrors();

        $booking = NasFreightsFreightBooking::firstOrFail();
        $this->assertEquals(110000, $booking->buy_bdt_amount);
        $this->assertEquals(132000, $booking->sell_bdt_amount);
        $this->assertEquals(110, $booking->commission_exchange_rate);
        $this->assertEquals(5500, $booking->commission_bdt_amount);
        $this->assertEquals(['profit_bdt' => 11500, 'loss_bdt' => 0, 'profit' => 104.545, 'loss' => 0], $booking->profitAndLoss());

        $this->get(route('nas-freights.freight-import-bookings.show', $booking->id))
            ->assertOk()
            ->assertSee('Port handling')
            ->assertSee('11,500.000')
            ->assertSee('104.545');

        $this->put(route('nas-freights.freight-import-bookings.update', $booking->id), $this->usdJob(['sell_amount' => 1050]))
            ->assertSessionHasNoErrors();

        $this->assertEquals(['profit_bdt' => 0, 'loss_bdt' => 5000, 'profit' => 0, 'loss' => 45.455], $booking->fresh()->profitAndLoss());
    }

    public function test_financial_summary_is_the_same_for_every_shipment_mode(): void
    {
        $this->withSession($this->sessionWithBranch());

        foreach (NasFreightsFreightBooking::shipmentModes() as $mode) {
            $this->post(route('nas-freights.freight-import-bookings.store'), $this->usdJob(['service_type' => $mode]))
                ->assertSessionHasNoErrors();

            $booking = NasFreightsFreightBooking::query()->latest('id')->firstOrFail();
            $this->assertSame($mode, $booking->service_type);
            $this->assertEquals(11500, $booking->profitAndLoss()['profit_bdt'], $mode);
        }
    }

    public function test_commission_may_have_its_own_exchange_rate(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->usdJob(['commission_exchange_rate' => 120]))
            ->assertSessionHasNoErrors();

        $this->assertEquals(6000, NasFreightsFreightBooking::firstOrFail()->commission_bdt_amount);
    }

    public function test_a_bdt_job_needs_no_exchange_rate(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload([
            'currency'          => 'BDT',
            'buy_amount'        => 100,
            'sell_amount'       => 150,
            'commission_amount' => 10,
        ]))->assertSessionHasNoErrors();

        $booking = NasFreightsFreightBooking::firstOrFail();
        $this->assertEquals(1, $booking->exchange_rate);
        $this->assertEquals(100, $booking->buy_bdt_amount);
        $this->assertEquals(10, $booking->commission_bdt_amount);
        $this->assertEquals(['profit_bdt' => 40, 'loss_bdt' => 0, 'profit' => null, 'loss' => null], $booking->profitAndLoss());
    }

    public function test_a_foreign_amount_without_an_exchange_rate_is_rejected(): void
    {
        $this->withSession($this->sessionWithBranch());

        foreach (['buy_amount', 'sell_amount', 'commission_amount'] as $field) {
            $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload(['currency' => 'USD', $field => 10]))
                ->assertSessionHasErrors('exchange_rate');
        }

        $this->assertDatabaseCount('nas_freights_freight_bookings', 0);
    }

    public function test_there_is_no_profit_or_loss_without_a_selling_rate(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload(['buy_amount' => 100]))
            ->assertSessionHasNoErrors();

        $this->assertNull(NasFreightsFreightBooking::firstOrFail()->profitAndLoss());
    }

    public function test_other_costs_are_rewritten_on_update_and_blank_rows_are_ignored(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload(['other_costs' => [
            ['description' => 'First', 'amount_bdt' => 10],
            ['description' => '', 'amount_bdt' => ''],
            ['description' => 'Second', 'amount_bdt' => 0],
        ]]))->assertSessionHasNoErrors();

        $booking = NasFreightsFreightBooking::firstOrFail();
        $this->assertSame(['First', 'Second'], $booking->otherCosts()->pluck('description')->all());

        $this->put(route('nas-freights.freight-import-bookings.update', $booking->id), $this->payload(['other_costs' => [
            ['description' => 'Only', 'amount_bdt' => 5],
        ]]))->assertSessionHasNoErrors();
        $this->assertSame(['Only'], $booking->otherCosts()->pluck('description')->all());

        $this->put(route('nas-freights.freight-import-bookings.update', $booking->id), $this->payload())
            ->assertSessionHasNoErrors();
        $this->assertSame(0, $booking->otherCosts()->count());
    }

    public function test_a_half_filled_other_cost_is_rejected(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload([
            'other_costs' => [['description' => 'No amount', 'amount_bdt' => '']],
        ]))->assertSessionHasErrors('other_costs.0.amount_bdt');

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload([
            'other_costs' => [['description' => '', 'amount_bdt' => 5]],
        ]))->assertSessionHasErrors('other_costs.0.description');
    }

    public function test_job_expense_bl_no_is_the_bl_no_or_else_the_mbl_no(): void
    {
        $this->withSession($this->sessionWithBranch());
        $head = $this->createExpenseHead('Duty');

        foreach (['MBL-ONLY' => ['mbl_mawb_no' => 'MBL-ONLY'], 'BL-2' => ['mbl_mawb_no' => 'MBL-2', 'bl_no' => 'BL-2']] as $expected => $attributes) {
            $job = $this->createBooking($attributes);
            $this->saveJobExpense($job, [['expense_head_id' => $head, 'expense_amount' => 1]])->assertOk();

            $this->assertSame($expected, $job->expenses()->sole()->bl_no);
        }
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function rfqModeProvider(): array
    {
        return ['air' => ['Air', 'Air'], 'truck' => ['Truck', 'Road']];
    }

    #[DataProvider('rfqModeProvider')]
    public function test_rfq_conversion_maps_the_service_type_to_a_shipment_mode(string $rfqType, string $mode): void
    {
        $this->withSession($this->sessionWithBranch());

        $rfq = NasFreightsRfq::create([
            'rfq_no'       => 'RFQ000009',
            'branch_id'    => 1,
            'rfq_date'     => now()->toDateString(),
            'type'         => 'import',
            'service_type' => $rfqType,
            'currency'     => 'USD',
            'status'       => 'Win',
        ]);
        $rfq->items()->create(['item_type' => 'container', 'container_size' => '20GP', 'quantity' => 1, 'country_of_origin' => 'China']);

        $this->confirmRfqJob($rfq, ['customer_id' => $this->createCustomer()])->assertSessionHasNoErrors();

        $booking = NasFreightsFreightBooking::firstOrFail();
        $this->assertSame($mode, $booking->service_type);
        $this->assertNull($booking->cargo_service_type);
        $this->assertNull($booking->exchange_rate);
        $this->assertSame('China', $booking->country_of_origin);
        $this->assertSame($mode === 'Air' ? 'package' : 'container', $booking->items()->firstOrFail()->item_type);
    }

    public function test_backfill_moves_older_bookings_onto_the_new_fields(): void
    {
        $fcl = $this->createBooking(['service_type' => 'FCL', 'currency' => 'BDT', 'buy_amount' => 100, 'sell_amount' => 150]);
        $fcl->items()->create(['item_type' => 'container', 'country_of_origin' => 'China']);
        $fcl->items()->create(['item_type' => 'container', 'country_of_origin' => 'India']);
        $fcl->items()->create(['item_type' => 'container', 'country_of_origin' => 'China']);
        $sea = $this->createBooking(['service_type' => 'SEA', 'currency' => 'USD', 'buy_amount' => 10]);
        $truck = $this->createBooking(['service_type' => 'Truck']);

        $migration = require database_path('migrations/2026_12_07_120312_backfill_nas_freights_import_booking_requirement_columns.php');
        $migration->up();

        $fcl->refresh();
        $this->assertSame(['Sea', 'FCL', 'China, India'], [$fcl->service_type, $fcl->cargo_service_type, $fcl->country_of_origin]);
        $this->assertEquals([1, 100, 150], [$fcl->exchange_rate, $fcl->buy_bdt_amount, $fcl->sell_bdt_amount]);

        $sea->refresh();
        $this->assertSame(['Sea', null, null], [$sea->service_type, $sea->cargo_service_type, $sea->exchange_rate]);
        $this->assertNull($sea->buy_bdt_amount);
        $this->assertSame('Road', $truck->fresh()->service_type);
    }

    public function test_destroy_deletes_import_booking(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = NasFreightsFreightBooking::create([
            'freight_booking_no' => NasFreightsFreightBooking::generateFreightBookingNo(),
            'branch_id'          => 1,
            'booking_date'       => now()->toDateString(),
            'service_type'       => 'Air',
        ]);

        $this->deleteJson(route('nas-freights.freight-import-bookings.destroy', $booking->id))
            ->assertOk()
            ->assertJsonPath('message', 'Freight Import Booking/Job '.$booking->freight_booking_no.' deleted.');

        $this->assertDatabaseCount('nas_freights_freight_bookings', 0);
    }

    public function test_the_booking_form_offers_quick_add_for_customer_agent_and_carriers(): void
    {
        $this->withSession($this->sessionWithBranch());

        $html = $this->get(route('nas-freights.freight-import-bookings.create'))->assertOk()->getContent();

        $start = strpos($html, 'id="fbForm"');
        $bookingForm = substr($html, $start, strpos($html, '</form>', $start) - $start);

        $this->assertSame(1, substr_count($bookingForm, 'data-bs-target="#quickCustomerModal"'));
        $this->assertSame(1, substr_count($bookingForm, 'data-bs-target="#quickAgentModal"'));
        // Shipping line, airline and transporter.
        $this->assertSame(3, substr_count($bookingForm, 'data-bs-target="#quickCarrierModal"'));
        // A modal inside the booking form would send its fields with the booking.
        $this->assertStringNotContainsString('quick-add', $bookingForm);

        foreach ([
            'quickCustomerModal' => 'nas-freights.stakeholders.customers.store',
            'quickAgentModal'    => 'nas-freights.settings.overseas-agents.store',
            'quickCarrierModal'  => 'nas-freights.settings.shipping-carriers.store',
        ] as $modal => $route) {
            $this->assertStringContainsString('id="'.$modal.'"', $html);
            $this->assertStringContainsString('action="'.route($route).'"', $html);
        }
    }

    /**
     * The fields each record's own add form sends.
     *
     * @return array<string, array{string, list<string>}>
     */
    public static function quickAddFields(): array
    {
        return [
            'customer' => [
                'quickCustomerModal',
                ['business_type', 'id_prefix', 'customer_group', 'name', 'mushak_customer_name', 'address', 'mushak_address', 'tin_bin_nid', 'mobile', 'email'],
            ],
            'overseas agent' => [
                'quickAgentModal',
                [
                    'name', 'country', 'city', 'address', 'contact_person', 'designation',
                    'email', 'phone', 'mobile', 'payment_terms', 'remarks', 'is_active',
                ],
            ],
            'carrier' => [
                'quickCarrierModal',
                ['name', 'scac_code', 'is_active'],
            ],
        ];
    }

    /**
     * @param  list<string>  $fields
     */
    #[DataProvider('quickAddFields')]
    public function test_a_quick_add_modal_has_every_field_of_the_add_form(string $modal, array $fields): void
    {
        $this->withSession($this->sessionWithBranch());

        $document = new \DOMDocument;
        @$document->loadHTML($this->get(route('nas-freights.freight-import-bookings.create'))->assertOk()->getContent());

        $names = [];

        foreach ((new \DOMXPath($document))->query('//div[@id="'.$modal.'"]//*[self::input or self::select or self::textarea][@name != "_token"]') as $field) {
            $names[] = $field->getAttribute('name');
        }

        // The Active switch has a hidden twin under the same name.
        $this->assertSame($fields, array_values(array_unique($names)));
    }

    /**
     * @return array<string, array{string, string, array<string, string>, string, string}>
     */
    public static function quickAddRecords(): array
    {
        return [
            'customer' => [
                'nas-freights.stakeholders.customers.store',
                'nas_freights_customers',
                [
                    'business_type'        => 'import',
                    'id_prefix'            => 'CUS-',
                    'customer_group'       => 'CORPORATE_SALES',
                    'name'                 => 'Quick Importer',
                    'mushak_customer_name' => 'Quick Importer Limited',
                    'address'              => '12 Agrabad, Chattogram',
                    'mushak_address'       => '7 Port Road, Chattogram',
                    'tin_bin_nid'          => '000123456-0101',
                    'mobile'               => '01700000000',
                    'email'                => 'accounts@example.com',
                ],
                'nas-freights.freight-import-bookings.search-customers',
                'CUS-000001 — Quick Importer',
            ],
            'overseas agent' => [
                'nas-freights.settings.overseas-agents.store',
                'nas_freights_overseas_agents',
                [
                    'name'           => 'Quick Agent',
                    'country'        => 'China',
                    'city'           => 'Shanghai',
                    'address'        => '8 Harbour Street',
                    'contact_person' => 'Li',
                    'designation'    => 'Sales Manager',
                    'email'          => 'li@example.com',
                    'phone'          => '+86 21 5000 0000',
                    'mobile'         => '+86 130 0000 0000',
                    'payment_terms'  => '30 days net',
                    'remarks'        => 'Handles China shipments',
                    'is_active'      => '1',
                ],
                'nas-freights.freight-import-bookings.search-overseas-agents',
                'Quick Agent (China)',
            ],
            'carrier' => [
                'nas-freights.settings.shipping-carriers.store',
                'nas_freights_shipping_carriers',
                ['name' => 'Quick Line', 'scac_code' => 'QKLN', 'is_active' => '1'],
                'nas-freights.freight-import-bookings.search-shipping-carriers',
                'Quick Line (QKLN)',
            ],
        ];
    }

    /**
     * @param  array<string, string>  $data
     */
    #[DataProvider('quickAddRecords')]
    public function test_a_quick_added_record_comes_back_ready_to_pick(string $store, string $table, array $data, string $search, string $text): void
    {
        $this->withSession($this->sessionWithBranch());

        $created = $this->postJson(route($store), $data)->assertOk()->assertJsonStructure(['message', 'id', 'text'])->json();

        $this->assertDatabaseHas($table, ['id' => $created['id']] + $data);
        $this->assertStringContainsString($text, $created['text']);
        // The same words the dropdown's own search shows.
        $this->getJson(route($search, ['q' => 'Quick']))
            ->assertOk()
            ->assertJsonPath('0.id', $created['id'])
            ->assertJsonPath('0.text', $created['text']);
    }

    public function test_an_unticked_active_switch_saves_the_record_as_inactive(): void
    {
        $this->withSession($this->sessionWithBranch());

        // What the modal sends when the box is unticked: only the hidden "0".
        $this->post(route('nas-freights.settings.overseas-agents.store'), ['name' => 'Old Agent', 'country' => 'China', 'is_active' => '0'])
            ->assertOk();
        $this->post(route('nas-freights.settings.shipping-carriers.store'), ['name' => 'Old Line', 'is_active' => '0'])
            ->assertOk();

        $this->assertDatabaseHas('nas_freights_overseas_agents', ['name' => 'Old Agent', 'is_active' => 0]);
        $this->assertDatabaseHas('nas_freights_shipping_carriers', ['name' => 'Old Line', 'is_active' => 0]);
    }

    public function test_quick_add_names_the_missing_fields(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->postJson(route('nas-freights.stakeholders.customers.store'), ['id_prefix' => 'CUS-'])
            ->assertStatus(422)->assertJsonValidationErrors(['name']);
        $this->postJson(route('nas-freights.settings.overseas-agents.store'), [])
            ->assertStatus(422)->assertJsonValidationErrors(['name', 'country']);
        $this->postJson(route('nas-freights.settings.shipping-carriers.store'), [])
            ->assertStatus(422)->assertJsonValidationErrors(['name']);
    }

    public function test_customer_and_agent_quick_add_follow_the_form_not_their_own_permission(): void
    {
        $this->actingAsUserAllowedOnly(['freight.import-booking.create']);
        $this->withSession($this->sessionWithBranch());

        $this->get(route('nas-freights.freight-import-bookings.create'))
            ->assertOk()
            ->assertSee('data-bs-target="#quickCustomerModal"', false)
            ->assertSee('data-bs-target="#quickAgentModal"', false)
            ->assertDontSee('quickCarrierModal');

        $this->postJson(route('nas-freights.settings.overseas-agents.store'), ['name' => 'Desk Agent', 'country' => 'China'])->assertSuccessful();
        $this->postJson(route('nas-freights.stakeholders.customers.store'), [])->assertStatus(422);
        $this->postJson(route('nas-freights.settings.shipping-carriers.store'), ['name' => 'Refused'])->assertForbidden();

        $this->assertDatabaseHas('nas_freights_overseas_agents', ['name' => 'Desk Agent']);
        $this->assertDatabaseCount('nas_freights_shipping_carriers', 0);
    }

    public function test_a_user_who_cannot_open_the_forms_cannot_quick_add(): void
    {
        $this->actingAsUserAllowedOnly(['freight.import-booking.view']);
        $this->withSession($this->sessionWithBranch());

        $this->postJson(route('nas-freights.stakeholders.customers.store'), ['id_prefix' => 'CUS-', 'name' => 'Refused'])->assertForbidden();
        $this->postJson(route('nas-freights.settings.overseas-agents.store'), ['name' => 'Refused', 'country' => 'China'])->assertForbidden();
        $this->assertDatabaseCount('nas_freights_overseas_agents', 0);
    }

    public function test_the_carrier_quick_add_button_follows_its_own_permission(): void
    {
        $this->actingAsUserAllowedOnly(['freight.rfq.create', 'freight.import-booking.create', 'freight.shipping-carrier.create']);
        $this->withSession($this->sessionWithBranch());

        foreach ([route('nas-freights.freight-import-bookings.create'), route('nas-freights.rfqs.create')] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee('quickCarrierModal')
                ->assertSee('data-bs-target="#quickCustomerModal"', false)
                ->assertSee('data-bs-target="#quickAgentModal"', false);
        }
    }

    /**
     * @param  list<string>  $permissions
     */
    private function actingAsUserAllowedOnly(array $permissions): void
    {
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });

        $roleId = DB::table('roles')->insertGetId(['name' => 'Booking desk']);

        foreach ($permissions as $permission) {
            DB::table('role_has_permissions')->insert([
                'role_id'       => $roleId,
                'permission_id' => DB::table('permissions')->insertGetId(['name' => $permission]),
            ]);
        }

        $user = User::create(['name' => 'Desk User', 'username' => 'desk', 'password' => bcrypt('secret'), 'is_active' => true]);
        $user->forceFill(['role_id' => $roleId])->save();

        $this->actingAs($user);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function importRfqPayload(array $overrides = []): array
    {
        return array_merge([
            'type'              => 'import',
            'rfq_date'          => '2026-12-22',
            'customer_id'       => $this->createCustomer(),
            'service_type'      => 'Sea',
            'currency'          => 'USD',
            'exchange_rate'     => 110,
            'buy_amount'        => 1000.125,
            'sell_amount'       => 1200.5,
            'commission_amount' => 50.125,
            'do_charge_bdt'     => 3000.5,
            'payment_refs'      => [['type' => 'LC', 'ref_no' => 'LC-77']],
            'hs_codes'          => ['6109.10'],
            'pol'               => 'Shanghai',
            'pod'               => 'Chittagong',
            'items'             => [[
                'item_type' => 'container', 'quantity' => 2, 'container_size' => '40HC', 'container_no' => 'MSCU1',
                'seal_no'   => 'SL1', 'net_weight' => 900.5, 'gross_weight' => 1000.25, 'weight_unit' => 'KG',
            ]],
            'other_costs'       => [['description' => 'Port handling', 'amount_bdt' => 2000.75]],
        ], $overrides);
    }

    private function savedWinRfq(array $overrides = []): NasFreightsRfq
    {
        $this->post(route('nas-freights.rfqs.store'), $this->importRfqPayload($overrides))->assertSessionHasNoErrors();

        $rfq = NasFreightsRfq::latest('id')->firstOrFail();
        $rfq->update(['status' => 'Win']);

        return $rfq;
    }

    public function test_import_rfq_saves_the_whole_shipment_form(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.rfqs.store'), $this->importRfqPayload())->assertSessionHasNoErrors();

        $rfq = NasFreightsRfq::firstOrFail();
        $this->assertSame('Sea', $rfq->service_type);
        $this->assertSame('LC: LC-77', $rfq->lc_tt_cad_no);
        $this->assertSame(['LC-77'], $rfq->paymentRefs()->pluck('ref_no')->all());
        $this->assertSame(['6109.10'], $rfq->hs_codes);
        $this->assertSame('1000.125', $rfq->buy_amount);
        $this->assertSame('110013.750', $rfq->buy_bdt_amount);
        $this->assertSame('132055.000', $rfq->sell_bdt_amount);
        $this->assertSame('5513.750', $rfq->commission_bdt_amount);
        $this->assertSame('3000.500', $rfq->do_charge_bdt);
        $this->assertSame('MSCU1', $rfq->items()->first()->container_no);
        $this->assertEquals(900.5, $rfq->items()->first()->net_weight);
        $this->assertSame('2000.750', $rfq->otherCosts()->first()->amount_bdt);
    }

    public function test_updating_an_import_rfq_rewrites_rows_and_keeps_its_type(): void
    {
        $this->withSession($this->sessionWithBranch());
        $this->post(route('nas-freights.rfqs.store'), $this->importRfqPayload())->assertSessionHasNoErrors();
        $rfq = NasFreightsRfq::firstOrFail();

        $this->put(route('nas-freights.rfqs.update', $rfq->id), $this->importRfqPayload([
            'type' => 'export', 'service_type' => 'Air', 'items' => [], 'other_costs' => [], 'payment_refs' => [['type' => 'TT', 'ref_no' => 'TT-9']],
        ]))->assertSessionHasNoErrors();

        $rfq->refresh();
        $this->assertSame('import', $rfq->type);
        $this->assertSame('Air', $rfq->service_type);
        $this->assertSame('TT: TT-9', $rfq->lc_tt_cad_no);
        $this->assertSame(['TT-9'], $rfq->paymentRefs()->pluck('ref_no')->all());
        $this->assertSame(0, $rfq->items()->count());
        $this->assertSame(0, $rfq->otherCosts()->count());
    }

    private function savedExportRfq(): NasFreightsRfq
    {
        return NasFreightsRfq::create([
            'rfq_no' => 'RFQ000001', 'branch_id' => 1, 'rfq_date' => '2026-12-22', 'type' => 'export', 'service_type' => 'FCL', 'status' => 'Draft',
        ]);
    }

    public function test_export_rfq_keeps_its_short_form(): void
    {
        $this->withSession($this->sessionWithBranch());
        $rfq = $this->savedExportRfq();

        $this->get(route('nas-freights.rfqs.edit', $rfq->id))
            ->assertOk()
            ->assertSee('action="'.route('nas-freights.rfqs.update', $rfq->id).'"', false)
            ->assertSee('<input type="hidden" name="type" value="export">', false)
            ->assertSee('value="RFQ000001" readonly', false)
            ->assertSee('Update RFQ');

        $this->put(route('nas-freights.rfqs.update', $rfq->id), [
            'type'  => 'export', 'rfq_date' => '2026-12-22', 'service_type' => 'LCL', 'payment_refs' => [['type' => 'LC', 'ref_no' => 'LC-1']],
            'items' => [['item_type' => 'package', 'package_type' => 'Carton', 'hs_code' => '6109', 'commodity' => 'Shirts', 'quantity' => 3]],
        ])->assertSessionHasNoErrors();

        $rfq->refresh();
        $this->assertSame('export', $rfq->type);
        $this->assertSame('LCL', $rfq->service_type);
        $this->assertNull($rfq->lc_tt_cad_no);
        $this->assertSame(0, $rfq->paymentRefs()->count());
        $this->assertSame('6109', $rfq->items()->first()->hs_code);
    }

    public function test_rfq_create_page_is_import_only(): void
    {
        $this->withSession($this->sessionWithBranch());

        foreach ([[], ['type' => 'export']] as $query) {
            $this->get(route('nas-freights.rfqs.create', $query))
                ->assertOk()
                ->assertSee('<input type="hidden" name="type" value="import">', false)
                ->assertSee('id="paymentRefList"', false)
                ->assertDontSee('Switch to Export RFQ')
                ->assertDontSee('<span class="badge bg-light text-dark">Import</span>', false)
                ->assertDontSee('name="lc_no"', false)
                ->assertDontSee('name="tt_no"', false)
                ->assertDontSee('name="cad_no"', false)
                ->assertSee('id="fbBuyAmount" name="buy_amount" class="form-control text-end" step="0.001"', false);
        }
    }

    public function test_a_new_export_rfq_is_refused(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.rfqs.store'), ['type' => 'export', 'rfq_date' => '2026-12-22'])
            ->assertSessionHasErrors('type');

        $this->assertDatabaseCount('nas_freights_rfqs', 0);
    }

    public function test_rfq_create_page_shows_the_next_number(): void
    {
        $this->travelTo('2026-12-28');
        $this->withSession($this->sessionWithBranch());

        $this->get(route('nas-freights.rfqs.create'))
            ->assertOk()
            ->assertSee('value="RFQ260001" readonly', false);
    }

    public function test_a_number_taken_after_the_create_page_opened_is_not_used_again(): void
    {
        $this->travelTo('2026-12-28');
        $this->withSession($this->sessionWithBranch());
        $this->get(route('nas-freights.rfqs.create'))->assertSee('value="RFQ260001" readonly', false);
        $this->post(route('nas-freights.rfqs.store'), $this->importRfqPayload())
            ->assertSessionHas('success', 'RFQ RFQ260001 created successfully.');

        $this->post(route('nas-freights.rfqs.store'), $this->importRfqPayload())
            ->assertSessionHas('success', 'RFQ RFQ260002 created successfully.');
    }

    public function test_import_rfq_edit_and_show_pages_show_the_saved_values(): void
    {
        $this->withSession($this->sessionWithBranch());
        $rfq = $this->savedWinRfq();

        $this->get(route('nas-freights.rfqs.edit', $rfq->id))
            ->assertOk()
            ->assertSee('LC-77')
            ->assertSee('1000.125')
            ->assertSee('MSCU1')
            ->assertSee('Port handling');

        $this->get(route('nas-freights.rfqs.show', $rfq->id))
            ->assertOk()
            ->assertSee('Booking Information')
            ->assertSee('LC-77')
            ->assertSee('110,013.750')
            ->assertSee('Create Booking Job');
    }

    public function test_every_conversion_makes_a_new_job_with_the_rfq_values(): void
    {
        $this->travelTo('2026-12-28');
        $this->withSession($this->sessionWithBranch());
        $rfq = $this->savedWinRfq();

        $this->confirmRfqJob($rfq)->assertSessionHas('success');
        $this->confirmRfqJob($rfq)->assertSessionHas('success');

        $this->assertSame(2, $rfq->freightBookings()->count());
        $job = $rfq->freightBookings()->first();
        $this->assertSame('rfq', $job->job_source);
        $this->assertSame($rfq->customer_id, $job->customer_id);
        $this->assertSame('LC: LC-77', $job->lc_tt_cad_no);
        $this->assertSame([['type' => 'LC', 'ref_no' => 'LC-77']], $job->paymentRefs->map->only(['type', 'ref_no'])->all());
        $this->assertSame(['6109.10'], $job->hs_codes);
        $this->assertSame('1000.125', $job->buy_amount);
        $this->assertSame('110013.750', $job->buy_bdt_amount);
        $this->assertSame('MSCU1', $job->items()->first()->container_no);
        $this->assertSame('2000.750', $job->otherCosts()->first()->amount_bdt);

        $this->get(route('nas-freights.rfqs.show', $rfq->id))
            ->assertSee('NASIMP260001')
            ->assertSee('NASIMP260002');
    }

    public function test_amounts_keep_three_decimals_and_the_limit_follows_them(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload([
            'currency'          => 'USD', 'exchange_rate' => 110.5, 'buy_amount' => 1000.125, 'sell_amount' => 1200.5,
            'commission_amount' => 50.125, 'do_charge_bdt' => 3000.125,
            'other_costs'       => [['description' => 'Port handling', 'amount_bdt' => 2000.125]],
        ]))->assertSessionHasNoErrors();

        $booking = NasFreightsFreightBooking::firstOrFail();
        $this->assertSame('1000.125', $booking->buy_amount);
        $this->assertSame('110513.813', $booking->buy_bdt_amount);
        $this->assertSame('3000.125', $booking->do_charge_bdt);
        $this->assertSame('2000.125', $booking->otherCosts()->first()->amount_bdt);

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload([
            'currency' => 'USD', 'exchange_rate' => 9999999, 'sell_amount' => 99999999999.999,
        ]))->assertSessionHasErrors('sell_amount');

        $this->get(route('nas-freights.freight-import-bookings.create'))
            ->assertSee('id="fbBuyAmount" name="buy_amount" class="form-control text-end" step="0.001"', false)
            ->assertSee('id="fbDoCharge" name="do_charge_bdt" class="form-control text-end" step="0.001"', false);
    }

    public function test_the_create_page_offers_only_a_cfr_booking_job(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->get(route('nas-freights.freight-import-bookings.create'))
            ->assertOk()
            ->assertSee('name="booking_date"', false)
            ->assertDontSee('RFQ Booking Job')
            ->assertDontSee('fbRfqSelect')
            ->assertDontSee('name="job_source"', false)
            ->assertDontSee('name="rfq_id"', false);

        $this->get(route('nas-freights.freight-import-bookings.create', ['rfq_id' => 1, 'job_source' => 'rfq']))
            ->assertOk()
            ->assertSee('name="booking_date"', false)
            ->assertDontSee('RFQ Booking Job');
    }

    public function test_a_job_saved_from_the_form_is_always_a_cfr_job(): void
    {
        $this->withSession($this->sessionWithBranch());
        $rfq = $this->savedWinRfq();

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload(['job_source' => 'rfq', 'rfq_id' => $rfq->id]))
            ->assertSessionHasNoErrors();

        $job = NasFreightsFreightBooking::firstOrFail();
        $this->assertSame('cfr', $job->job_source);
        $this->assertNull($job->rfq_id);
        $this->assertNull($job->rfq_no);
    }

    public function test_an_rfq_job_is_made_from_its_rfq_and_its_edit_page_shows_the_source(): void
    {
        $this->withSession($this->sessionWithBranch());
        $rfq = $this->savedWinRfq();
        $this->confirmRfqJob($rfq)->assertSessionHas('success');
        $job = NasFreightsFreightBooking::firstOrFail();

        $this->assertSame('rfq', $job->job_source);
        $this->get(route('nas-freights.freight-import-bookings.edit', $job->id))
            ->assertOk()
            ->assertSee('RFQ Booking Job')
            ->assertSee($rfq->rfq_no)
            ->assertSee('type="hidden" name="customer_id"', false);
    }

    public function test_the_job_list_shows_the_rfq_number_or_cfr_and_no_igm(): void
    {
        $this->travelTo('2026-12-28');
        $this->withSession($this->sessionWithBranch());
        $rfq = $this->savedWinRfq();
        $this->confirmRfqJob($rfq)->assertSessionHas('success');
        $this->createBooking(['igm_no' => 'IGM-HIDDEN']);

        $this->get(route('nas-freights.freight-import-bookings.index'))
            ->assertOk()
            ->assertSee('RFQ / Job Type')
            ->assertSee('New CFR Job')
            ->assertDontSee('IGM No');

        $rows = collect($this->get(route('nas-freights.freight-import-bookings.index'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->json('data'));
        $this->assertSame(2, $rows->count());
        $this->assertStringContainsString($rfq->rfq_no, $rows->firstWhere('freight_booking_no', 'NASIMP260001')['source']);
        $this->assertStringContainsString('CFR', $rows->firstWhere('freight_booking_no', 'NASIMP260002')['source']);

        foreach (['cfr' => 'NASIMP260002', $rfq->rfq_no => 'NASIMP260001'] as $search => $number) {
            $found = $this->get(route('nas-freights.freight-import-bookings.index', ['draw' => 1, 'columns' => [[
                'data' => 'source', 'name' => 'source', 'searchable' => 'true', 'orderable' => 'false', 'search' => ['value' => $search, 'regex' => 'false'],
            ]]]), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data');

            $this->assertSame([$number], array_column($found, 'freight_booking_no'));
        }
    }

    public function test_a_win_import_rfq_offers_a_booking_job_on_its_edit_and_show_pages_with_its_jobs(): void
    {
        $this->travelTo('2026-12-28');
        $this->withSession($this->sessionWithBranch());
        $rfq = $this->savedWinRfq();

        foreach (['nas-freights.rfqs.edit', 'nas-freights.rfqs.show'] as $route) {
            $this->get(route($route, $rfq->id))
                ->assertOk()
                ->assertSee('Create Booking Job')
                ->assertSee('href="'.route('nas-freights.rfqs.booking-jobs.create', $rfq->id).'"', false)
                ->assertSee('No booking job has been made from this RFQ yet.');
        }

        $this->confirmRfqJob($rfq)->assertSessionHas('success');
        $this->confirmRfqJob($rfq)->assertSessionHas('success');

        foreach (['nas-freights.rfqs.edit', 'nas-freights.rfqs.show'] as $route) {
            $this->get(route($route, $rfq->id))->assertSee('NASIMP260001')->assertSee('NASIMP260002')->assertDontSee('No booking job has been made');
        }

        $rfq->update(['status' => 'Pending']);
        foreach (['nas-freights.rfqs.edit', 'nas-freights.rfqs.show'] as $route) {
            $this->get(route($route, $rfq->id))->assertDontSee('Create Booking Job')->assertSee('NASIMP260001');
        }
    }

    /**
     * Opens the create job page of the RFQ and confirms it, sending what the page shows.
     *
     * @param  array<string, mixed>  $override
     */
    private function updateJob(NasFreightsFreightBooking $job, array $overrides): TestResponse
    {
        return $this->put(route('nas-freights.freight-import-bookings.update', $job->id), $this->payload($overrides));
    }

    private function assertJobLink(NasFreightsFreightBooking $job, ?NasFreightsRfq $rfq, string $source): void
    {
        $job->refresh();

        $this->assertSame([$rfq?->id, $rfq?->rfq_no, $source], [$job->rfq_id === null ? null : (int) $job->rfq_id, $job->rfq_no, $job->job_source]);
    }

    public function test_a_job_is_linked_to_an_rfq_moved_to_another_and_unlinked(): void
    {
        $this->withSession($this->sessionWithBranch());
        $first = $this->savedWinRfq();
        $second = $this->savedWinRfq();
        $second->update(['customer_id' => null]);
        $job = $this->createBooking(['customer_id' => $this->createCustomer(), 'job_source' => 'cfr']);
        $number = $job->freight_booking_no;

        $this->updateJob($job, ['pol' => 'Colombo', 'rfq_id' => $first->id])->assertSessionHasNoErrors();
        $this->assertJobLink($job, $first, 'rfq');
        // Link only: the RFQ's Shanghai and its cargo row never reach the job.
        $this->assertSame(['Colombo', $number, 0], [$job->pol, $job->freight_booking_no, $job->items()->count()]);
        $logged = Activity::where('event', 'UPDATE')->latest('id')->firstOrFail();
        $this->assertSame($first->rfq_no, $logged->properties['attributes']['rfq_no']);

        $this->updateJob($job, ['rfq_id' => $second->id])->assertSessionHasNoErrors();
        $this->assertJobLink($job, $second, 'rfq');

        $this->updateJob($job, ['rfq_id' => ''])->assertSessionHasNoErrors();
        $this->assertJobLink($job, null, 'cfr');
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function unfitRfqChanges(): array
    {
        return [
            'not Win'          => [['status' => 'Pending']],
            'export'           => [['type' => 'export']],
            'another branch'   => [['branch_id' => 2]],
        ];
    }

    #[DataProvider('unfitRfqChanges')]
    public function test_a_job_cannot_be_linked_to_an_rfq_that_does_not_fit(array $change): void
    {
        $this->withSession($this->sessionWithBranch());
        $rfq = $this->savedWinRfq();
        DB::table('nas_freights_rfqs')->where('id', $rfq->id)->update($change);
        $job = $this->createBooking(['customer_id' => $this->createCustomer(), 'job_source' => 'cfr']);

        $this->updateJob($job, ['rfq_id' => $rfq->id])->assertSessionHasErrors('rfq_id');
        $this->assertJobLink($job, null, 'cfr');
    }

    public function test_a_save_that_does_not_change_the_rfq_keeps_it(): void
    {
        $this->withSession($this->sessionWithBranch());
        $rfq = $this->savedWinRfq();
        $job = $this->createBooking([
            'customer_id' => $this->createCustomer(), 'rfq_id' => $rfq->id, 'rfq_no' => $rfq->rfq_no, 'job_source' => 'rfq',
        ]);
        $rfq->update(['status' => 'Lose']);

        $this->updateJob($job, ['rfq_id' => $rfq->id])->assertSessionHasNoErrors();
        $this->updateJob($job, [])->assertSessionHasNoErrors();
        $this->assertJobLink($job, $rfq, 'rfq');

        // The RFQ was deleted: the job has only its number, and the empty dropdown does not wipe it.
        $orphan = $this->createBooking(['rfq_no' => 'RFQ-GONE', 'job_source' => 'rfq']);
        $this->updateJob($orphan, ['rfq_id' => ''])->assertSessionHasNoErrors();
        $this->assertSame(['RFQ-GONE', 'rfq'], [$orphan->fresh()->rfq_no, $orphan->fresh()->job_source]);
    }

    private function otherCustomer(): int
    {
        return DB::table('nas_freights_customers')->insertGetId([
            'customer_id' => 'CUS-0002', 'name' => 'Beta Traders', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_job_takes_the_customer_of_its_new_rfq(): void
    {
        $this->withSession($this->sessionWithBranch());
        $rfq = $this->savedWinRfq();
        $other = $this->otherCustomer();
        $rfq->update(['customer_id' => $other]);
        $job = $this->createBooking(['customer_id' => $this->createCustomer(), 'job_source' => 'cfr']);

        $this->updateJob($job, ['rfq_id' => $rfq->id])->assertSessionHasNoErrors();

        $this->assertJobLink($job, $rfq, 'rfq');
        $this->assertSame($other, (int) $job->customer_id);
    }

    /**
     * @return array<string, array{string, array<string, mixed>, string}>
     */
    public static function moneyOnTheJob(): array
    {
        return [
            'a bill'          => ['nas_freights_freight_import_booking_bills', ['bill_no' => 'B-1', 'branch_id' => 1, 'bill_date' => '2026-12-01'], 'freight_booking_id'],
            'a money receipt' => ['nas_freights_import_money_receipt_allocations', [], 'booking_id'],
        ];
    }

    #[DataProvider('moneyOnTheJob')]
    public function test_a_job_with_money_on_it_keeps_its_customer(string $table, array $row, string $jobColumn): void
    {
        $this->withSession($this->sessionWithBranch());
        $rfq = $this->savedWinRfq();
        $rfq->update(['customer_id' => $this->otherCustomer()]);
        $own = $this->savedWinRfq();
        $job = $this->createBooking(['customer_id' => $this->createCustomer(), 'job_source' => 'cfr']);
        DB::table($table)->insert($row + [$jobColumn => $job->id]);

        $this->updateJob($job, ['rfq_id' => $rfq->id])->assertSessionHasErrors('rfq_id');
        $this->assertJobLink($job, null, 'cfr');

        // An RFQ of the same customer is still taken.
        $this->updateJob($job, ['rfq_id' => $own->id])->assertSessionHasNoErrors();
        $this->assertJobLink($job, $own, 'rfq');

        // Clearing the link cannot carry a new customer in either.
        $this->updateJob($job, ['rfq_id' => '', 'customer_id' => $rfq->customer_id])->assertSessionHasErrors('rfq_id');
        $this->assertJobLink($job, $own, 'rfq');
    }

    public function test_the_rfq_search_finds_win_rfqs_by_number_or_customer(): void
    {
        $this->withSession($this->sessionWithBranch());
        $mine = $this->savedWinRfq();
        $beta = $this->savedWinRfq();
        $beta->update(['customer_id' => $this->otherCustomer()]);
        $pending = $this->savedWinRfq();
        $pending->update(['status' => 'Pending']);
        $search = fn (string $q) => $this->getJson(route('nas-freights.freight-import-bookings.search-rfqs', ['q' => $q]))->assertOk()->json();

        $this->assertSame([$beta->id], array_column($search('Beta'), 'id'));
        $this->assertSame([$beta->id], array_column($search('CUS-0002'), 'id'));
        $this->assertSame([$mine->id], array_column($search($mine->rfq_no), 'id'));
        $this->assertSame([], $search($pending->rfq_no));
        $this->assertSame($mine->rfq_no.' — ABC Imports · Sea · 22 Dec 2026', $search($mine->rfq_no)[0]['text']);
        $this->assertSame('CUS-0001 — ABC Imports', $search($mine->rfq_no)[0]['customer']['text']);
    }

    public function test_the_job_edit_page_preselects_only_the_linked_rfq(): void
    {
        $this->withSession($this->sessionWithBranch());
        $linked = $this->savedWinRfq();
        $another = $this->savedWinRfq();
        $job = $this->createBooking([
            'customer_id' => $this->createCustomer(), 'rfq_id' => $linked->id, 'rfq_no' => $linked->rfq_no, 'job_source' => 'rfq',
        ]);

        $html = $this->get(route('nas-freights.freight-import-bookings.edit', $job->id))
            ->assertOk()
            ->assertSee(route('nas-freights.freight-import-bookings.search-rfqs'), false)
            ->getContent();

        $this->assertSame(1, preg_match('/<select[^>]*id="fbRfq".*?<\/select>/s', $html, $select));
        $this->assertStringContainsString('value="'.$linked->id.'" selected', $select[0]);
        $this->assertStringNotContainsString($another->rfq_no, $select[0]);
    }

    public function test_the_rfq_search_needs_the_edit_permission(): void
    {
        $this->actingAsUserAllowedOnly(['freight.import-booking.create']);
        $this->withSession($this->sessionWithBranch());

        $this->getJson(route('nas-freights.freight-import-bookings.search-rfqs', ['q' => 'RFQ']))->assertForbidden();
    }

    private function confirmRfqJob(NasFreightsRfq $rfq, array $override = []): TestResponse
    {
        $page = $this->get(route('nas-freights.rfqs.booking-jobs.create', $rfq->id))->assertOk();

        return $this->post(route('nas-freights.rfqs.booking-jobs.store', $rfq->id), array_merge(
            $page->viewData('freightBooking')->getAttributes(),
            ['items' => $page->viewData('formRows'), 'other_costs' => $page->viewData('formOtherCosts'), 'hs_codes' => $page->viewData('formHsCodes'), 'payment_refs' => $page->viewData('formPaymentRefs')],
            $override,
        ));
    }

    public function test_opening_the_create_job_page_from_an_rfq_creates_no_job(): void
    {
        $this->withSession($this->sessionWithBranch());
        $rfq = $this->savedWinRfq();

        $this->get(route('nas-freights.rfqs.booking-jobs.create', $rfq->id))
            ->assertOk()
            ->assertSee('Confirm & Create Job')
            ->assertSee('data-confirm="Create a booking job from '.$rfq->rfq_no.'?"', false)
            ->assertSee('action="'.route('nas-freights.rfqs.booking-jobs.store', $rfq->id).'"', false)
            ->assertSee('Back To RFQ')
            ->assertSee('RFQ Booking Job')
            ->assertSee('LC-77')
            ->assertSee('MSCU1')
            ->assertSee('type="hidden" name="customer_id"', false);

        $this->assertDatabaseCount('nas_freights_freight_bookings', 0);
    }

    public function test_confirming_creates_the_job_with_the_rfq_reference(): void
    {
        $this->withSession($this->sessionWithBranch());
        $rfq = $this->savedWinRfq();
        // Places saved before plan 110 took the inputs off the RFQ form still reach the job.
        $rfq->update(['place_of_receipt' => 'Ningbo yard', 'place_of_delivery' => 'Gazipur factory']);
        $other = DB::table('nas_freights_customers')->insertGetId(['customer_id' => 'CUS-0002', 'name' => 'Someone Else']);

        $this->confirmRfqJob($rfq, ['customer_id' => $other, 'rfq_id' => 999, 'rfq_no' => 'FORGED', 'remarks' => 'checked'])
            ->assertRedirect(route('nas-freights.rfqs.show', $rfq->id))
            ->assertSessionHas('success');

        $job = NasFreightsFreightBooking::sole();
        $this->assertSame([$rfq->id, $rfq->rfq_no, 'rfq'], [$job->rfq_id, $job->rfq_no, $job->job_source]);
        $this->assertSame($rfq->customer_id, $job->customer_id);
        $this->assertSame(['Ningbo yard', 'Gazipur factory', 'checked'], [$job->place_of_receipt, $job->place_of_delivery, $job->remarks]);
        $this->assertSame(auth()->id(), $job->created_by);
        $this->assertSame(1, $job->items()->count());
    }

    public function test_an_rfq_that_is_not_win_or_of_another_branch_makes_no_job(): void
    {
        $this->withSession($this->sessionWithBranch());
        $rfq = $this->savedWinRfq();
        $create = route('nas-freights.rfqs.booking-jobs.create', $rfq->id);
        $store = route('nas-freights.rfqs.booking-jobs.store', $rfq->id);

        $rfq->update(['status' => 'Pending']);
        $this->get($create)->assertRedirect(route('nas-freights.rfqs.show', $rfq->id))->assertSessionHas('error');
        $this->post($store, $this->payload())->assertRedirect(route('nas-freights.rfqs.show', $rfq->id))->assertSessionHas('error');

        $rfq->update(['status' => 'Win', 'branch_id' => 2]);
        $this->get($create)->assertNotFound();
        $this->post($store, $this->payload())->assertNotFound();

        $this->assertDatabaseCount('nas_freights_freight_bookings', 0);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function onlyOneOfTheTwoPermissions(): array
    {
        return ['booking create' => ['freight.import-booking.create'], 'rfq convert' => ['freight.rfq.convert']];
    }

    #[DataProvider('onlyOneOfTheTwoPermissions')]
    public function test_a_job_from_an_rfq_needs_both_permissions(string $only): void
    {
        $this->withSession($this->sessionWithBranch());
        $rfq = $this->savedWinRfq();
        $this->actingAsUserAllowedOnly([$only]);

        $this->get(route('nas-freights.rfqs.booking-jobs.create', $rfq->id))->assertForbidden();
        $this->post(route('nas-freights.rfqs.booking-jobs.store', $rfq->id), $this->payload())->assertForbidden();

        $this->assertDatabaseCount('nas_freights_freight_bookings', 0);
    }

    private function createExpenseHead(string $name): int
    {
        return DB::table('nas_freights_expense_heads')->insertGetId(['name' => $name, 'status' => 'Active']);
    }

    private function createExpense(NasFreightsFreightBooking $job, float $amount, string $type = 'import', ?int $headId = null): NasFreightsFreightBookingExpense
    {
        $expense = NasFreightsFreightBookingExpense::create([
            'expense_no'           => NasFreightsFreightBookingExpense::generateExpenseNo(),
            'booking_type'         => $type,
            'booking_id'           => $job->id,
            'booking_no'           => $job->freight_booking_no,
            'branch_id'            => $job->branch_id,
            'date'                 => '2026-12-01',
            'total_expense_amount' => $amount,
            'status'               => 'Draft',
        ]);
        $expense->items()->create([
            'expense_head_id' => $headId ?? $this->createExpenseHead('Head '.$expense->id),
            'receiptable'     => 'No',
            'expense_amount'  => $amount,
            'approved_amount' => 0,
        ]);

        return $expense;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function saveJobExpense(NasFreightsFreightBooking $job, array $rows): TestResponse
    {
        return $this->putJson(route('nas-freights.freight-import-bookings.expense.update', $job->id), [
            'date' => '2026-12-23',
            'rows' => $rows,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function listRow(): array
    {
        return $this->getJson(route('nas-freights.freight-import-bookings.index', ['draw' => 1, 'start' => 0, 'length' => 10]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json('data.0');
    }

    public function test_job_list_shows_expense_button_and_total_of_the_job_import_expense(): void
    {
        $this->withSession($this->sessionWithBranch());
        $job = $this->createBooking();

        $this->assertSame('—', $this->listRow()['expense_amount']);

        $this->createExpense($job, 1000);
        $this->createExpense($job, 500.5);
        $this->createExpense($job, 999, 'export');

        $row = $this->listRow();
        $this->assertSame('1,500.50', $row['expense_amount']);
        $this->assertStringContainsString(route('nas-freights.freight-import-bookings.expense.edit', $job->id), $row['action']);
    }

    public function test_job_has_one_expense_with_many_lines(): void
    {
        $this->withSession($this->sessionWithBranch());
        $job = $this->createBooking(['mbl_mawb_no' => 'MBL-77', 'customer_invoice_no' => 'INV-9']);
        $port = $this->createExpenseHead('Port Handling');
        $duty = $this->createExpenseHead('Duty');

        $this->get(route('nas-freights.freight-import-bookings.expense.edit', $job->id))
            ->assertOk()
            ->assertSee($job->freight_booking_no)
            ->assertSee(route('nas-freights.freight-import-bookings.expense.update', $job->id), false);

        $this->saveJobExpense($job, [
            ['expense_head_id' => $port, 'expense_amount' => 1200, 'approved_amount' => 0],
            ['expense_head_id' => $duty, 'expense_amount' => 300, 'approved_amount' => null, 'receiptable' => 'Yes'],
        ])->assertOk()->assertJson(['redirect' => route('nas-freights.freight-import-bookings.show', $job)]);

        $expense = $job->expenses()->sole();
        $this->assertSame('import', $expense->booking_type);
        $this->assertSame('MBL-77', $expense->bl_no);
        $this->assertSame('INV-9', $expense->invoice_no);
        $this->assertSame('1500.00', $expense->total_expense_amount);
        $this->assertSame('Draft', $expense->status);
        $this->assertSame(2, $expense->items()->count());

        $this->saveJobExpense($job, [['expense_head_id' => $duty, 'expense_amount' => 400, 'approved_amount' => 350]])->assertOk();

        $expense = $job->expenses()->sole();
        $this->assertSame('400.00', $expense->total_expense_amount);
        $this->assertSame('350.00', $expense->total_approved_amount);
        $this->assertSame('Approved', $expense->status);
        $this->assertSame(1, $expense->items()->count());
    }

    public function test_job_expense_rejects_no_lines_and_a_repeated_head(): void
    {
        $this->withSession($this->sessionWithBranch());
        $job = $this->createBooking();
        $head = $this->createExpenseHead('Port Handling');

        $this->saveJobExpense($job, [])->assertJsonValidationErrors(['rows']);
        $this->saveJobExpense($job, [
            ['expense_head_id' => $head, 'expense_amount' => 1],
            ['expense_head_id' => $head, 'expense_amount' => 2],
        ])->assertJsonValidationErrors(['rows.0.expense_head_id']);

        $this->assertSame(0, $job->expenses()->count());
    }

    public function test_job_expense_of_another_branch_is_not_found(): void
    {
        $this->withSession($this->sessionWithBranch());
        $job = $this->createBooking(['branch_id' => 2]);

        $this->get(route('nas-freights.freight-import-bookings.expense.edit', $job->id))->assertNotFound();
        $this->saveJobExpense($job, [['expense_head_id' => $this->createExpenseHead('Duty'), 'expense_amount' => 1]])->assertNotFound();
        $this->assertSame(0, $job->expenses()->count());
    }

    public function test_job_expense_needs_create_to_add_and_edit_to_change(): void
    {
        $this->withSession($this->sessionWithBranch());
        $job = $this->createBooking();
        $url = route('nas-freights.freight-import-bookings.expense.edit', $job->id);
        $this->actingAsUserAllowedOnly(['freight.import-booking.list', 'freight.import-expense.create']);

        $this->get($url)->assertOk();
        $this->assertStringContainsString($url, $this->listRow()['action']);

        $this->createExpense($job, 100);

        $this->get($url)->assertForbidden();
        $this->assertStringNotContainsString($url, $this->listRow()['action']);
    }

    public function test_job_view_and_edit_pages_show_every_expense_line(): void
    {
        $this->withSession($this->sessionWithBranch());
        $job = $this->createBooking();
        $first = $this->createExpense($job, 100, 'import', $this->createExpenseHead('Port Handling'));
        $second = $this->createExpense($job, 250, 'import', $this->createExpenseHead('Truck Fare'));

        foreach (['show', 'edit'] as $page) {
            $this->get(route('nas-freights.freight-import-bookings.'.$page, $job->id))
                ->assertOk()
                ->assertSeeInOrder(['Expense Details', 'Port Handling', 'Truck Fare', '350.00']);
        }

        $url = route('nas-freights.freight-import-bookings.expense.edit', ['freightBooking' => $job->id, 'expense' => $second->id]);
        $this->get(route('nas-freights.freight-import-bookings.expense.edit', $job->id))
            ->assertOk()
            ->assertSee($first->expense_no)
            ->assertSee($url, false);
        $this->get($url)->assertOk()->assertSee('Truck Fare');

        // The older extra record is edited by itself; the first stays as it was.
        $this->putJson(route('nas-freights.freight-import-bookings.expense.update', ['freightBooking' => $job->id, 'expense' => $second->id]), [
            'date' => '2026-12-23',
            'rows' => [['expense_head_id' => $second->items()->value('expense_head_id'), 'expense_amount' => 275]],
        ])->assertOk();
        $this->assertSame('275.00', $second->fresh()->total_expense_amount);
        $this->assertSame('100.00', $first->fresh()->total_expense_amount);

        $other = $this->createExpense($this->createBooking(), 1);
        $this->get(route('nas-freights.freight-import-bookings.expense.edit', ['freightBooking' => $job->id, 'expense' => $other->id]))
            ->assertNotFound();
    }

    public function test_import_expense_menu_is_gone(): void
    {
        $this->assertFalse(Route::has('nas-freights.import-expenses.index'));

        $this->withSession($this->sessionWithBranch())
            ->get(route('nas-freights.freight-import-bookings.index'))
            ->assertOk()
            ->assertDontSee('import-expenses', false)
            ->assertDontSee('Import Expenses');
    }

    public function test_deleting_a_job_deletes_its_import_expense_only(): void
    {
        $this->withSession($this->sessionWithBranch());
        $job = $this->createBooking();
        $expense = $this->createExpense($job, 100);
        $export = $this->createExpense($job, 200, 'export');
        $other = $this->createExpense($this->createBooking(), 300);

        $this->assertStringContainsString('Its expense is deleted too.', $this->getJson(route('nas-freights.freight-import-bookings.index', ['draw' => 1, 'start' => 0, 'length' => 10]), ['X-Requested-With' => 'XMLHttpRequest'])->json('data.1.action'));

        $this->deleteJson(route('nas-freights.freight-import-bookings.destroy', $job->id))->assertOk();

        $this->assertNull($expense->fresh());
        $this->assertNotNull($export->fresh());
        $this->assertNotNull($other->fresh());
    }

    public function test_the_import_rfq_form_asks_the_mode_first_and_drops_the_removed_inputs(): void
    {
        $this->withSession($this->sessionWithBranch());

        $page = $this->get(route('nas-freights.rfqs.create'))
            ->assertOk()
            ->assertSeeInOrder(['id="fbServiceType"', 'id="fbIncoterms"', 'id="fbCargoServiceType"', 'id="customerSelect"'], false)
            ->assertDontSee('class="mode-switch"', false)
            ->assertDontSee('RFQ/Tender No')
            ->assertSee('Tender No')
            ->assertSee('LC / TT / CAD / PI / PO No')
            ->assertSee('<option value="PI">PI</option>', false)
            ->assertSee('<option value="PO">PO</option>', false)
            ->assertSee('aria-label="Add company buying rate"', false)
            ->assertSee('aria-label="Add company quote rate"', false)
            ->assertSee('name="quote_amount"', false)
            ->assertSee('fin-summary-card fin-rated', false)
            ->assertDontSee('Buying Rates')
            ->assertDontSee('Quote Rates')
            ->assertSee('<td class="container-only d-none" data-label="Container No"', false)
            ->assertSee('<td class="container-only d-none" data-label="Seal No"', false);

        foreach (['place_of_receipt', 'place_of_delivery', 'customer_invoice_no', 'customer_invoice_date', 'agent_invoice_no',
            'country_of_origin', 'mbl_mawb_no', 'hbl_hawb_no', 'vessel_name', 'voyage_no', 'move_type', 'flight_no',
            'consignment_note_no', 'shipping_carrier_id'] as $name) {
            $page->assertDontSee('name="'.$name.'"', false);
        }

        $this->get(route('nas-freights.rfqs.edit', $this->savedExportRfq()->id))
            ->assertOk()
            ->assertDontSee('name="place_of_receipt"', false)
            ->assertDontSee('name="place_of_delivery"', false);

        $this->get(route('nas-freights.freight-import-bookings.create'))
            ->assertOk()
            ->assertSee('class="mode-switch"', false)
            ->assertSee('name="mbl_mawb_no"', false)
            ->assertSee('name="customer_invoice_no"', false)
            ->assertDontSee('id="fbServiceType"', false)
            // The job has company buying and selling rates (plan 154), but no Quote Rate.
            ->assertSee('id="addBuyRate"', false)
            ->assertSee('id="addSellRate"', false)
            ->assertDontSee('name="quote_amount"', false)
            ->assertDontSee('container-only d-none', false);
    }

    public function test_saving_an_import_rfq_keeps_the_values_its_form_no_longer_has(): void
    {
        $this->withSession($this->sessionWithBranch());
        $rfq = $this->savedWinRfq();
        $old = [
            'place_of_receipt'    => 'Ningbo yard',
            'customer_invoice_no' => 'INV-OLD',
            'country_of_origin'   => 'China',
            'mbl_mawb_no'         => 'MBL-OLD',
        ];
        $rfq->update($old);

        $this->put(route('nas-freights.rfqs.update', $rfq->id), $this->importRfqPayload())->assertSessionHasNoErrors();
        $rfq->refresh();
        $this->assertSame(array_values($old), array_values($rfq->only(array_keys($old))));

        // A changed mode still clears the old mode's header values, and nothing else.
        $this->put(route('nas-freights.rfqs.update', $rfq->id), $this->importRfqPayload(['service_type' => 'Road']))->assertSessionHasNoErrors();
        $rfq->refresh();
        $this->assertNull($rfq->mbl_mawb_no);
        $this->assertSame(['Ningbo yard', 'INV-OLD', 'China'], [$rfq->place_of_receipt, $rfq->customer_invoice_no, $rfq->country_of_origin]);
    }

    public function test_rfq_company_rates_are_saved_and_shown_without_a_total(): void
    {
        $this->withSession($this->sessionWithBranch());

        $rfq = $this->savedWinRfq([
            'buy_amount'  => 999,
            'buy_rates'   => [
                ['company_name' => 'Maersk Line', 'amount' => 1000.125],
                ['company_name' => '', 'amount' => ''],
                ['company_name' => 'ABC Transport', 'amount' => 200],
            ],
            'quote_amount' => 888,
            'quote_rates'  => [['company_name' => 'MSC', 'amount' => 1400], ['company_name' => 'CMA CGM', 'amount' => 100.5]],
        ]);

        $this->assertNull($rfq->buy_amount);
        $this->assertNull($rfq->buy_bdt_amount);
        $this->assertSame(
            [['buy', 'Maersk Line'], ['buy', 'ABC Transport'], ['quote', 'MSC'], ['quote', 'CMA CGM']],
            $rfq->rates()->get()->map(fn ($rate) => [$rate->type, $rate->company_name])->all(),
        );

        $this->get(route('nas-freights.rfqs.edit', $rfq->id))->assertOk()->assertSee('Maersk Line')->assertSee('CMA CGM');
        // Neither side shows a total, and there is no profit without one buying figure.
        $this->get(route('nas-freights.rfqs.show', $rfq->id))
            ->assertOk()
            ->assertSeeInOrder(['Buying Rate', 'Maersk Line', 'ABC Transport', 'Quote Rate', 'MSC', 'CMA CGM', 'Selling Rate'])
            ->assertSee('110,013.750')
            ->assertDontSee('1,200.125')
            ->assertDontSee('1,500.500')
            ->assertSee('<th scope="row">Profit</th><td class="text-end">—</td><td></td><td class="text-end">—</td>', false);

        $this->confirmRfqJob($rfq)->assertSessionHasNoErrors();
        $this->assertNull(NasFreightsFreightBooking::sole()->buy_amount);
    }

    public function test_without_company_rows_an_rfq_keeps_one_buying_rate_and_one_quote_rate(): void
    {
        $this->withSession($this->sessionWithBranch());

        $rfq = $this->savedWinRfq(['quote_amount' => 1400.5]);

        $this->assertSame('1000.125', $rfq->buy_amount);
        $this->assertSame([['quote', null, '1400.500']], $rfq->rates()->get()->map(fn ($rate) => [$rate->type, $rate->company_name, $rate->amount])->all());

        $this->get(route('nas-freights.rfqs.edit', $rfq->id))
            ->assertOk()
            ->assertSee('value="1400.500"', false)
            ->assertSee('var existingQuoteRates = [];', false);
        $this->get(route('nas-freights.rfqs.show', $rfq->id))
            ->assertOk()
            ->assertSee('1,400.500')
            ->assertSee('154,055.000');

        // Company rows replace the single rate, and removing them lets it come back.
        $this->put(route('nas-freights.rfqs.update', $rfq->id), $this->importRfqPayload([
            'quote_amount' => 1400.5,
            'quote_rates'  => [['company_name' => 'ONE', 'amount' => 50]],
        ]))->assertSessionHasNoErrors();
        $this->assertSame(['ONE'], $rfq->rates()->pluck('company_name')->all());

        $this->put(route('nas-freights.rfqs.update', $rfq->id), $this->importRfqPayload(['quote_amount' => 70]))->assertSessionHasNoErrors();
        $this->assertSame([[null, '70.000']], $rfq->rates()->get()->map(fn ($rate) => [$rate->company_name, $rate->amount])->all());
    }

    public function test_a_company_rate_row_needs_its_name_and_amount(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.rfqs.store'), $this->importRfqPayload([
            'buy_rates'   => [['company_name' => 'Maersk Line', 'amount' => '']],
            'quote_rates' => [['company_name' => '', 'amount' => 5]],
        ]))->assertSessionHasErrors(['buy_rates.0.amount', 'quote_rates.0.company_name']);

        $this->assertDatabaseCount('nas_freights_rfqs', 0);
    }

    public function test_a_foreign_company_rate_needs_the_exchange_rate(): void
    {
        $this->withSession($this->sessionWithBranch());
        $blank = ['exchange_rate' => '', 'buy_amount' => '', 'sell_amount' => '', 'commission_amount' => ''];

        foreach ([
            ['buy_rates' => [['company_name' => 'Maersk Line', 'amount' => 10]]],
            ['quote_rates'  => [['company_name' => 'MSC', 'amount' => 10]]],
            ['quote_amount' => 10],
        ] as $rates) {
            $this->post(route('nas-freights.rfqs.store'), $this->importRfqPayload($blank + $rates))
                ->assertSessionHasErrors('exchange_rate');
        }
    }

    public function test_pi_and_po_numbers_are_saved_on_an_rfq_and_its_job(): void
    {
        $this->withSession($this->sessionWithBranch());
        $rfq = $this->savedWinRfq(['payment_refs' => [['type' => 'PI', 'ref_no' => 'PI-1'], ['type' => 'PO', 'ref_no' => 'PO-2']]]);

        $this->assertSame('PI: PI-1, PO: PO-2', $rfq->lc_tt_cad_no);

        $this->confirmRfqJob($rfq)->assertSessionHasNoErrors();

        $this->assertSame('PI: PI-1, PO: PO-2', NasFreightsFreightBooking::sole()->lc_tt_cad_no);
    }

    public function test_the_rfq_list_offers_one_status_button_and_changes_the_status(): void
    {
        $this->withSession($this->sessionWithBranch());
        $rfq = $this->savedWinRfq();

        $action = $this->getJson(route('nas-freights.rfqs.index'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json('data.0.action');

        $this->assertSame(1, substr_count($action, 'btn-status'));
        $this->assertStringContainsString('data-url="'.route('nas-freights.rfqs.status-info', $rfq->id).'"', $action);
        $this->assertStringContainsString('data-update-url="'.route('nas-freights.rfqs.update-status', $rfq->id).'"', $action);

        $this->patchJson(route('nas-freights.rfqs.update-status', $rfq->id), ['status' => 'Lose'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('lost_reason');
        $this->assertSame('Win', $rfq->fresh()->status);

        $this->patchJson(route('nas-freights.rfqs.update-status', $rfq->id), ['status' => 'Lose', 'lost_reason' => 'Price'])
            ->assertOk()
            ->assertJson(['message' => $rfq->rfq_no.': Status updated to Lose.']);
        $this->assertSame(['Lose', 'Price'], array_values($rfq->fresh()->only(['status', 'lost_reason'])));

        $this->get(route('nas-freights.rfqs.index'))
            ->assertOk()
            ->assertSee('id="statusModal"', false)
            ->assertSee('Select lost reason');
    }

    public function test_the_status_popup_shows_the_rfq_and_its_next_step(): void
    {
        $this->withSession($this->sessionWithBranch());
        $rfq = $this->savedWinRfq(['buy_rates' => [['company_name' => 'Maersk Line', 'amount' => 1000]]]);

        $this->get(route('nas-freights.rfqs.status-info', $rfq->id))
            ->assertOk()
            ->assertSee('data-status="Win"', false)
            ->assertSee('data-job-url="'.route('nas-freights.rfqs.booking-jobs.create', $rfq->id).'"', false)
            ->assertSee('Maersk Line')
            ->assertSee('LC-77')
            ->assertSee('No booking job has been made from this RFQ yet.')
            ->assertDontSee('<html', false);

        $rfq->update(['status' => 'Lose', 'lost_reason' => 'Price']);
        $this->get(route('nas-freights.rfqs.status-info', $rfq->id))->assertOk()->assertSeeInOrder(['Lost Reason', 'Price']);
    }

    public function test_the_status_popup_of_an_export_rfq_has_no_finance_and_no_job_step(): void
    {
        $this->withSession($this->sessionWithBranch());
        $rfq = $this->savedExportRfq();
        $rfq->items()->create(['item_type' => 'package', 'package_type' => 'Carton', 'commodity' => 'Shirts', 'quantity' => 3]);

        $this->get(route('nas-freights.rfqs.status-info', $rfq->id))
            ->assertOk()
            ->assertSee('data-job-url=""', false)
            ->assertSee('Shirts')
            ->assertDontSee('Financial Summary');
    }

    public function test_the_status_popup_needs_the_edit_permission(): void
    {
        $this->withSession($this->sessionWithBranch());
        $rfq = $this->savedWinRfq();
        $this->actingAsUserAllowedOnly(['freight.rfq.list']);

        $this->get(route('nas-freights.rfqs.status-info', $rfq->id))->assertForbidden();
    }

    public function test_the_job_pages_call_the_number_tender_no(): void
    {
        $this->withSession($this->sessionWithBranch());

        $job = $this->createBooking(['rfq_tender_no' => 'TND-7']);

        foreach (['create' => [], 'edit' => [$job->id], 'show' => [$job->id]] as $page => $parameters) {
            $this->get(route("nas-freights.freight-import-bookings.{$page}", $parameters))
                ->assertOk()
                ->assertSee('Tender No')
                ->assertDontSee('RFQ/Tender No');
        }
    }

    public function test_company_rates_are_added_up_into_the_buying_and_selling_rate(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->usdJob([
            // The posted totals are not used.
            'buy_amount'  => 999999,
            'sell_amount' => null,
            'buy_rates'   => [['company_name' => 'Maersk Line', 'amount' => 1000.250], ['company_name' => 'MSC', 'amount' => 200]],
            'sell_rates'  => [['company_name' => 'ONE', 'amount' => 1500.5], ['company_name' => null, 'amount' => null]],
        ]))->assertSessionHasNoErrors();

        $job = NasFreightsFreightBooking::firstOrFail();

        $this->assertSame('1200.250', $job->buy_amount);
        $this->assertSame('1500.500', $job->sell_amount);
        $this->assertSame('132027.500', $job->buy_bdt_amount);
        $this->assertSame('165055.000', $job->sell_bdt_amount);
        // 165055 - 132027.5 - commission 5500 - D/O 3000 - other 2000
        $this->assertSame(22527.5, $job->profitAndLoss()['profit_bdt']);
        $this->assertSame(
            ['buy Maersk Line 1000.250', 'buy MSC 200.000', 'sell ONE 1500.500'],
            $job->rates->map(fn ($rate) => "{$rate->type} {$rate->company_name} {$rate->amount}")->all(),
        );
        $this->assertNull($job->rates->first()->rfq_id);
    }

    public function test_a_foreign_company_rate_on_a_job_needs_the_exchange_rate(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload([
            'currency'   => 'USD',
            'sell_rates' => [['company_name' => 'ONE', 'amount' => 10]],
        ]))->assertSessionHasErrors('exchange_rate');

        $this->assertDatabaseCount('nas_freights_freight_bookings', 0);
    }

    public function test_a_company_rate_needs_both_its_name_and_amount(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload([
            'buy_rates'  => [['company_name' => null, 'amount' => 10]],
            'sell_rates' => [['company_name' => 'ONE', 'amount' => null]],
        ]))->assertSessionHasErrors([
            'buy_rates.0.company_name' => 'The buying rate company field is required when buying rate is present.',
            'sell_rates.0.amount',
        ]);

        $this->assertDatabaseCount('nas_freights_freight_bookings', 0);
    }

    public function test_blank_company_rows_leave_the_typed_single_rate(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->payload([
            'buy_amount' => 75,
            'buy_rates'  => [['company_name' => null, 'amount' => null]],
        ]))->assertSessionHasNoErrors();

        $this->assertSame('75.000', NasFreightsFreightBooking::firstOrFail()->buy_amount);
        $this->assertDatabaseCount('nas_freights_rfq_rates', 0);
    }

    public function test_an_update_rewrites_the_company_rates_and_can_remove_them(): void
    {
        $this->withSession($this->sessionWithBranch());

        $job = $this->createBooking(['customer_id' => $this->createCustomer()]);
        $this->updateJob($job, ['buy_rates' => [['company_name' => 'MSC', 'amount' => 10]]])->assertSessionHasNoErrors();
        $this->updateJob($job, ['buy_rates' => [['company_name' => 'ONE', 'amount' => 20]]])->assertSessionHasNoErrors();

        $this->assertSame(['ONE'], $job->rates()->pluck('company_name')->all());
        $this->assertSame('20.000', $job->fresh()->buy_amount);

        $this->updateJob($job, ['buy_amount' => 50])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('nas_freights_rfq_rates', 0);
        $this->assertSame('50.000', $job->fresh()->buy_amount);
    }

    public function test_the_job_pages_offer_and_show_company_rates(): void
    {
        $this->withSession($this->sessionWithBranch());

        $job = $this->createBooking(['currency' => 'USD', 'exchange_rate' => 110, 'buy_amount' => 10, 'buy_bdt_amount' => 1100]);
        $job->rates()->create(['type' => 'buy', 'company_name' => 'Maersk Line', 'amount' => 10]);

        $this->get(route('nas-freights.freight-import-bookings.edit', $job->id))
            ->assertOk()
            ->assertSee('id="addBuyRate"', false)
            ->assertSee('id="addSellRate"', false)
            ->assertSee('var existingBuyRates = [{"company_name":"Maersk Line","amount":"10.000"}];', false)
            ->assertSee('var isRfqForm = false;', false);

        $this->get(route('nas-freights.freight-import-bookings.show', $job->id))
            ->assertOk()
            ->assertSeeInOrder(['Financial Summary', 'Buying Rate', 'Maersk Line', '10.000', '1,100.000', 'Selling Rate']);

        $this->get(route('nas-freights.rfqs.create'))
            ->assertOk()
            ->assertSee('var isRfqForm = true;', false)
            ->assertDontSee('id="addSellRate"', false);
    }

    public function test_a_refused_save_keeps_the_typed_company_rates(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->from(route('nas-freights.freight-import-bookings.create'))
            ->followingRedirects()
            ->post(route('nas-freights.freight-import-bookings.store'), $this->payload([
                'sell_rates' => [['company_name' => 'ONE', 'amount' => null]],
            ]))
            ->assertOk()
            ->assertSee('var existingSellRates = [{"company_name":"ONE","amount":null}];', false);
    }

    public function test_a_job_from_an_rfq_takes_none_of_its_company_rates(): void
    {
        $this->withSession($this->sessionWithBranch());

        $rfq = $this->savedWinRfq(['buy_rates' => [['company_name' => 'MSC', 'amount' => 10]]]);

        $this->get(route('nas-freights.rfqs.booking-jobs.create', $rfq->id))
            ->assertOk()
            ->assertSee('var existingBuyRates = [];', false);
    }

    private function partialOf(NasFreightsFreightBooking $job): NasFreightsFreightBooking
    {
        $this->post(route('nas-freights.freight-import-bookings.partial.store', $job->id))->assertSessionHas('success');

        return NasFreightsFreightBooking::latest('id')->firstOrFail();
    }

    public function test_a_partial_job_copies_the_job_without_its_money(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-import-bookings.store'), $this->usdJob([
            'pol'          => 'Shanghai',
            'status'       => 'Confirmed',
            'payment_refs' => [['type' => 'LC', 'ref_no' => 'LC-9']],
            'items'        => [['item_type' => 'container', 'quantity' => 2, 'container_no' => 'MSCU1']],
            'sell_rates'   => [['company_name' => 'ONE', 'amount' => 20]],
        ]))->assertSessionHasNoErrors();
        $job = NasFreightsFreightBooking::firstOrFail();

        $response = $this->post(route('nas-freights.freight-import-bookings.partial.store', $job->id));
        $partial = NasFreightsFreightBooking::latest('id')->firstOrFail();

        $response->assertRedirect(route('nas-freights.freight-import-bookings.edit', $partial->id));
        $this->assertSame($job->freight_booking_no.'_PJ', $partial->freight_booking_no);
        $this->assertSame([$job->id, 1], [$partial->parent_booking_id, $partial->partial_seq]);
        $this->assertSame(
            ['Shanghai', 'Confirmed', 'USD', 'LC: LC-9', $job->customer_id],
            [$partial->pol, $partial->status, $partial->currency, $partial->lc_tt_cad_no, $partial->customer_id],
        );
        $this->assertSame('110.000000', $partial->exchange_rate);
        $this->assertSame(['MSCU1'], $partial->items->pluck('container_no')->all());
        $this->assertSame(['LC-9'], $partial->paymentRefs->pluck('ref_no')->all());

        foreach (['buy_amount', 'buy_bdt_amount', 'sell_amount', 'sell_bdt_amount', 'commission_amount', 'commission_bdt_amount', 'do_charge_bdt'] as $money) {
            $this->assertNull($partial->{$money}, $money);
        }

        $this->assertCount(0, $partial->rates);
        $this->assertCount(0, $partial->otherCosts);
        $this->assertSame('20.000', $job->fresh()->sell_amount);

        $log = Activity::where('log_name', 'nas_freights_import_booking')->where('subject_id', $partial->id)->firstOrFail();
        $this->assertSame($job->freight_booking_no, $log->properties['attributes']['parent_job']);
    }

    public function test_partial_job_numbers_follow_the_highest_one_and_leave_the_job_series_alone(): void
    {
        $this->withSession($this->sessionWithBranch());

        $job = $this->createBooking();
        $first = $this->partialOf($job);
        $second = $this->partialOf($job);
        $this->partialOf($job);

        $this->deleteJson(route('nas-freights.freight-import-bookings.destroy', $second->id))->assertOk();

        $this->assertSame($job->freight_booking_no.'_PJ', $first->freight_booking_no);
        $this->assertSame($job->freight_booking_no.'_PJ3', $this->partialOf($job)->freight_booking_no);
        $this->assertSame('NASIMP'.now()->format('y').'0002', NasFreightsFreightBooking::generateFreightBookingNo());
    }

    public function test_a_partial_job_has_no_partial_jobs_of_its_own(): void
    {
        $this->withSession($this->sessionWithBranch());

        $partial = $this->partialOf($this->createBooking());

        $this->post(route('nas-freights.freight-import-bookings.partial.store', $partial->id))
            ->assertRedirect(route('nas-freights.freight-import-bookings.show', $partial->id))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('nas_freights_freight_bookings', 2);
    }

    public function test_a_partial_job_needs_the_active_branch_and_the_create_permission(): void
    {
        $this->withSession($this->sessionWithBranch());

        $other = $this->createBooking(['branch_id' => 2]);
        $this->post(route('nas-freights.freight-import-bookings.partial.store', $other->id))->assertNotFound();

        $job = $this->createBooking();
        $this->actingAsUserAllowedOnly(['freight.import-booking.view']);

        $this->post(route('nas-freights.freight-import-bookings.partial.store', $job->id))->assertForbidden();
        $this->get(route('nas-freights.freight-import-bookings.show', $job->id))
            ->assertOk()
            ->assertDontSee('Create Partial Job');
        $this->assertDatabaseCount('nas_freights_freight_bookings', 2);
    }

    public function test_a_job_with_partial_jobs_cannot_be_deleted(): void
    {
        $this->withSession($this->sessionWithBranch());

        $job = $this->createBooking();
        $partial = $this->partialOf($job);

        $this->deleteJson(route('nas-freights.freight-import-bookings.destroy', $job->id))
            ->assertStatus(422)
            ->assertJson(['message' => 'This booking/job has 1 partial job, so it cannot be deleted. Delete the partial jobs first.']);

        $this->deleteJson(route('nas-freights.freight-import-bookings.destroy', $partial->id))->assertOk();
        $this->deleteJson(route('nas-freights.freight-import-bookings.destroy', $job->id))->assertOk();
    }

    public function test_the_parent_and_partial_pages_point_at_each_other(): void
    {
        $this->withSession($this->sessionWithBranch());

        $job = $this->createBooking();
        $partial = $this->partialOf($job);

        foreach (['show', 'edit'] as $page) {
            $this->get(route("nas-freights.freight-import-bookings.{$page}", $job->id))
                ->assertOk()
                ->assertSee('Create Partial Job')
                ->assertSee('data-next="'.$job->freight_booking_no.'_PJ1"', false)
                ->assertSee($partial->freight_booking_no);

            $this->get(route("nas-freights.freight-import-bookings.{$page}", $partial->id))
                ->assertOk()
                ->assertSee('Parent '.$job->freight_booking_no)
                ->assertSee('This is a partial job of')
                ->assertDontSee('Create Partial Job');
        }
    }
}
