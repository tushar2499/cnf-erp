<?php

namespace Tests\Feature\NasFreights;

use App\Models\NasFreights\NasFreightsBooking;
use App\Models\NasFreights\NasFreightsBookingItem;
use App\Models\NasFreights\NasFreightsBookingProduct;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class BookingViewTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createSchema();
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

        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('type')->default('cnf');
            $table->string('logo')->nullable();
            $table->string('address')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->boolean('is_active')->default(true);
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

        Schema::create('nas_freights_bookings', function (Blueprint $table) {
            $table->id();
            $table->string('job_no')->nullable();
            $table->string('booking_prefix')->nullable();
            $table->string('sales_type')->nullable();
            $table->unsignedBigInteger('sales_person_id')->nullable();
            $table->string('sales_person_name')->nullable();
            $table->date('job_date')->nullable();
            $table->string('goods_name')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('customer_name')->nullable();
            $table->text('delivery_address')->nullable();
            $table->string('lc_no')->nullable();
            $table->string('invoice_no')->nullable();
            $table->date('delivery_date')->nullable();
            $table->string('po_number')->nullable();
            $table->string('cover_van_no')->nullable();
            $table->text('note')->nullable();
            $table->string('tds_section')->nullable();
            $table->decimal('tds_percent', 8, 2)->default(0);
            $table->decimal('tds_amount', 15, 2)->default(0);
            $table->decimal('vat_percent', 8, 2)->default(0);
            $table->decimal('vat_amount', 15, 2)->default(0);
            $table->decimal('ait_percent', 8, 2)->default(0);
            $table->decimal('ait_amount', 15, 2)->default(0);
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->decimal('discount', 15, 2)->default(0);
            $table->decimal('forfeited_amount', 15, 2)->default(0);
            $table->string('status')->default('Draft');
            $table->string('delivery_status')->nullable();
            $table->string('entry_by')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->timestamps();
        });

        Schema::create('nas_freights_booking_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('booking_id');
            $table->string('cover_van_no')->nullable();
            $table->string('challan_no')->nullable();
            $table->string('capacity')->nullable();
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->string('supplier_name')->nullable();
            $table->decimal('qty', 15, 2)->default(1);
            $table->decimal('supplier_rate', 15, 2)->default(0);
            $table->decimal('customer_rate', 15, 2)->default(0);
            $table->decimal('demurrage_days', 15, 2)->default(0);
            $table->decimal('cus_demurrage_charge', 15, 2)->default(0);
            $table->decimal('sup_demurrage_charge', 15, 2)->default(0);
            $table->decimal('amount', 15, 2)->default(0);
            $table->string('location_from')->nullable();
            $table->string('location_to')->nullable();
            $table->string('status', 20)->default('Active');
            $table->string('status_reason', 500)->nullable();
            $table->unsignedBigInteger('status_changed_by')->nullable();
            $table->timestamp('status_changed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('nas_freights_booking_products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('booking_id');
            $table->string('goods_name')->nullable();
            $table->decimal('qty', 15, 2)->default(0);
            $table->string('qty_unit')->nullable();
            $table->decimal('net_weight', 15, 2)->default(0);
            $table->string('weight_unit')->nullable();
            $table->timestamps();
        });

        Schema::create('nas_freights_customer_bill_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('bill_id')->nullable();
            $table->unsignedBigInteger('booking_id')->nullable();
            $table->unsignedBigInteger('booking_item_id')->nullable();
            $table->string('item_code')->nullable();
            $table->timestamps();
        });

        Schema::create('nas_freights_supplier_bill_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('bill_id')->nullable();
            $table->unsignedBigInteger('booking_id')->nullable();
            $table->unsignedBigInteger('booking_item_id')->nullable();
            $table->string('item_code')->nullable();
            $table->timestamps();
        });

        Schema::create('nas_freights_customer_bills', function (Blueprint $table) {
            $table->id();
            $table->string('bill_no')->nullable();
            $table->string('status')->default('Draft');
        });

        Schema::create('nas_freights_supplier_bills', function (Blueprint $table) {
            $table->id();
            $table->string('pay_order_no')->nullable();
            $table->string('status')->default('Draft');
        });
    }

    private function actingAsSuper(): void
    {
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
     * Build a booking with goods and one trip
     *
     * @param  array<string, mixed>  $overrides
     */
    private function makeBooking(array $overrides = []): NasFreightsBooking
    {
        $booking = NasFreightsBooking::create(array_merge([
            'job_no'            => 'TMS-COR-2026-0000001',
            'booking_prefix'    => 'CORPORATE_SALES',
            'sales_type'        => 'LOCAL',
            'sales_person_name' => 'Karim Ali',
            'job_date'          => '2026-10-01',
            'goods_name'        => 'Cement',
            'customer_name'     => 'Renata PLC',
            'delivery_address'  => 'Mirpur, Dhaka',
            'lc_no'             => 'LC-55',
            'po_number'         => 'PO-77',
            'delivery_date'     => '2026-10-05',
            'note'              => 'Handle with care',
            'vat_percent'       => 10,
            'vat_amount'        => 10,
            'total_amount'      => 110,
            'status'            => 'Approved',
            'entry_by'          => 'Rahim Uddin',
            'branch_id'         => 1,
        ], $overrides));

        NasFreightsBookingProduct::create([
            'booking_id'  => $booking->id,
            'goods_name'  => 'Cement',
            'qty'         => 500,
            'qty_unit'    => 'BAG',
            'net_weight'  => 25,
            'weight_unit' => 'TON',
        ]);

        NasFreightsBookingItem::create([
            'booking_id'           => $booking->id,
            'cover_van_no'         => 'DHAKA-METRO-11-2233',
            'challan_no'           => 'CH-9',
            'capacity'             => '5 Ton',
            'supplier_name'        => 'Speedy Carriers',
            'qty'                  => 1,
            'supplier_rate'        => 777,
            'customer_rate'        => 100,
            'demurrage_days'       => 2,
            'cus_demurrage_charge' => 40,
            'sup_demurrage_charge' => 555,
            'amount'               => 100,
            'location_from'        => 'Dhaka',
            'location_to'          => 'Chattogram',
        ]);

        return $booking;
    }

    public function test_view_shows_the_booking_with_cover_van_totals_and_no_cover_van_quantity(): void
    {
        $this->actingAsSuper();
        $booking = $this->makeBooking(['status' => 'Draft']);

        $html = $this->withFreightSession()
            ->get(route('nas-freights.bookings.show', $booking->id))
            ->assertOk()
            ->assertViewIs('nas-freights.bookings.show')
            ->assertSeeInOrder(['TMS-COR-2026-0000001', 'Renata PLC', 'Product Details', 'Cement', '500.00', 'BAG', 'Cover Van Details', 'DHAKA-METRO-11-2233'])
            ->assertSee(route('nas-freights.bookings.edit', $booking->id))
            ->getContent();

        $vans = Str::between($html, 'Cover Van Details', 'Financial Summary');
        $this->assertStringNotContainsString('Qty', $vans);

        preg_match_all('/<td[^>]*>([^<]*)<\/td>/', Str::between($vans, '<tfoot>', '</tfoot>'), $cells);
        $this->assertSame(['Total', '777.00', '100.00', '', '40.00', '555.00', '100.00', ''], $cells[1]);
    }

    public function test_view_is_forbidden_without_view_permission(): void
    {
        $this->actingAs(User::create(['name' => 'Plain', 'username' => 'plain', 'password' => bcrypt('secret'), 'is_active' => true]));
        $booking = $this->makeBooking();

        $this->withFreightSession()
            ->get(route('nas-freights.bookings.show', $booking->id))
            ->assertForbidden();
    }

    public function test_view_of_another_branch_booking_is_not_found(): void
    {
        $this->actingAsSuper();
        $booking = $this->makeBooking(['branch_id' => 2]);

        $this->withFreightSession()
            ->get(route('nas-freights.bookings.show', $booking->id))
            ->assertNotFound();
    }

    public function test_list_offers_the_view_button(): void
    {
        $this->actingAsSuper();
        $booking = $this->makeBooking();

        $response = $this->withFreightSession()
            ->getJson(route('nas-freights.bookings.index', ['draw' => 1]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk();

        $this->assertStringContainsString(route('nas-freights.bookings.show', $booking->id).'"', $response->json('data.0.action'));
    }

    public function test_print_has_no_cover_van_quantity_column(): void
    {
        $this->actingAsSuper();
        $booking = $this->makeBooking();

        $html = $this->withFreightSession()
            ->get(route('nas-freights.bookings.print', $booking->id))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('Qty', Str::after($html, 'Vehicle &amp; Trip Details'));
    }

    public function test_booking_saved_without_cover_van_quantity_stores_one(): void
    {
        $this->actingAsSuper();
        $this->createActivityLogTable();
        Schema::create('nas_freights_customers', function (Blueprint $table) {
            $table->id();
            $table->string('business_type')->nullable();
        });
        DB::table('nas_freights_customers')->insert(['business_type' => 'transport']);

        $this->withFreightSession()->postJson(route('nas-freights.bookings.store'), [
            'booking_prefix' => 'CORPORATE_SALES',
            'sales_type'     => 'LOCAL',
            'job_date'       => '2026-10-01',
            'customer_id'    => 1,
            'delivery_date'  => '2026-10-05',
            'cover_van_no'   => 'VAN1',
            'products'       => [['goods_name' => 'Cement', 'qty' => 500, 'qty_unit' => 'BAG']],
            'items'          => [['cover_van_no' => 'VAN1', 'supplier_id' => '', 'customer_rate' => 1200, 'amount' => 1200]],
        ])->assertOk();

        $this->assertEquals(1, NasFreightsBookingItem::firstOrFail()->qty);
        $this->assertEquals(1200, NasFreightsBookingItem::firstOrFail()->amount);
        $this->assertEquals(500, NasFreightsBookingProduct::firstOrFail()->qty);
    }
}
