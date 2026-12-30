<?php

namespace Tests\Feature\NasFreights;

use App\Models\NasFreights\NasFreightsBooking;
use App\Models\NasFreights\NasFreightsBookingItem;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class BookingListItemDetailsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createSchema();
        $this->actingAsSuper();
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
            $table->timestamps();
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
     * @param  array<string, mixed>  $extra
     */
    private function listJson(array $extra = []): TestResponse
    {
        return $this->withFreightSession()
            ->getJson(
                route('nas-freights.bookings.index', array_merge(['draw' => 1, 'start' => 0, 'length' => 25], $extra)),
                ['X-Requested-With' => 'XMLHttpRequest'],
            )
            ->assertOk();
    }

    /**
     * Request parameters for one searched list column, as DataTables sends them
     *
     * @return array<string, mixed>
     */
    private function columnSearch(string $name, string $value): array
    {
        return ['columns' => [[
            'data'       => 'item_rows',
            'name'       => $name,
            'searchable' => 'true',
            'orderable'  => 'false',
            'search'     => ['value' => $value, 'regex' => 'false'],
        ]]];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeBooking(string $jobNo, array $overrides = []): NasFreightsBooking
    {
        return NasFreightsBooking::create(array_merge([
            'job_no'        => $jobNo,
            'job_date'      => '2026-10-01',
            'customer_name' => 'Renata PLC',
            'status'        => 'Draft',
            'branch_id'     => 1,
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function addItem(NasFreightsBooking $booking, array $overrides = []): NasFreightsBookingItem
    {
        return NasFreightsBookingItem::create(array_merge([
            'booking_id'    => $booking->id,
            'cover_van_no'  => 'DM-1001',
            'challan_no'    => 'CH-9',
            'capacity'      => '03-10 M/T',
            'supplier_name' => 'Speedy Carriers',
            'qty'           => 1,
            'supplier_rate' => 777,
            'customer_rate' => 888,
            'amount'        => 1200.5,
            'location_from' => 'Dhaka',
            'location_to'   => 'Chattogram',
        ], $overrides));
    }

    /**
     * @return array<int, array<string, string|null>>
     */
    private function itemRows(TestResponse $response, int $index = 0): array
    {
        return json_decode($response->json("data.{$index}.item_rows"), true);
    }

    public function test_list_page_gives_the_item_panel_a_close_button(): void
    {
        $this->withFreightSession()
            ->get(route('nas-freights.bookings.index'))
            ->assertOk()
            ->assertSee('js-items-close', false);
    }

    public function test_list_page_has_no_note_column_and_its_columns_still_line_up(): void
    {
        $html = $this->withFreightSession()
            ->get(route('nas-freights.bookings.index'))
            ->assertOk()
            ->assertDontSee('<th>Note</th>', false)
            ->assertDontSee("data: 'note'", false)
            ->getContent();

        preg_match('/<thead>(.*?)<\/thead>/s', $html, $head);
        preg_match_all('/<tr>(.*?)<\/tr>/s', $head[1], $headRows);

        $this->assertCount(2, $headRows[1]);
        foreach ($headRows[1] as $headRow) {
            $this->assertSame(22, preg_match_all('/<th[\s>]/', $headRow));
        }
        $this->assertSame(22, preg_match_all("/\bdata: '/", $html));
        $this->assertStringContainsString('<td colspan="2"></td>', $html);
    }

    public function test_list_returns_every_item_of_a_booking_in_item_order(): void
    {
        $booking = $this->makeBooking('TMS-0001');
        foreach (range(1, 20) as $n) {
            $this->addItem($booking, [
                'cover_van_no'  => sprintf('VAN-%02d', $n),
                'supplier_name' => $n % 2 === 0 ? 'Even Transport' : 'Odd Transport',
            ]);
        }

        $response = $this->listJson();
        $rows = $this->itemRows($response);

        $this->assertCount(20, $rows);
        $this->assertSame('VAN-01', $rows[0]['cover_van_no']);
        $this->assertSame('VAN-20', $rows[19]['cover_van_no']);
        $this->assertSame([
            'cover_van_no'  => 'VAN-01',
            'capacity'      => '03-10 M/T',
            'supplier_name' => 'Odd Transport',
            'location_from' => 'Dhaka',
            'location_to'   => 'Chattogram',
            'amount'        => '1,200.50',
            'status'        => 'Active',
        ], $rows[0]);
    }

    public function test_list_returns_one_entry_for_a_single_item_and_an_empty_list_without_items(): void
    {
        $withOne = $this->makeBooking('TMS-0002');
        $this->addItem($withOne);
        $this->makeBooking('TMS-0001');

        $response = $this->listJson();

        $this->assertSame('TMS-0002', $response->json('data.0.job_no'));
        $this->assertCount(1, $this->itemRows($response, 0));
        $this->assertSame('TMS-0001', $response->json('data.1.job_no'));
        $this->assertSame([], $this->itemRows($response, 1));
    }

    public function test_list_row_carries_the_row_id_the_page_uses_to_keep_panels_open(): void
    {
        $booking = $this->makeBooking('TMS-0001');
        $this->addItem($booking);

        $this->assertSame('booking-'.$booking->id, $this->listJson()->json('data.0.DT_RowId'));
    }

    public function test_list_never_sends_rates_challan_or_raw_relations(): void
    {
        $booking = $this->makeBooking('TMS-0001');
        $this->addItem($booking);

        $response = $this->listJson();
        $row = $response->json('data.0');

        $this->assertArrayNotHasKey('items', $row);
        $this->assertArrayNotHasKey('products', $row);
        foreach (['supplier_rate', 'customer_rate', 'challan_no', 'CH-9', '777', '888'] as $secret) {
            $this->assertStringNotContainsString($secret, $response->getContent());
        }
        $this->assertSame(
            ['cover_van_no', 'capacity', 'supplier_name', 'location_from', 'location_to', 'amount', 'status'],
            array_keys($this->itemRows($response)[0]),
        );
    }

    public function test_list_sends_item_text_raw_inside_the_json_so_the_page_escapes_it(): void
    {
        $booking = $this->makeBooking('TMS-0001');
        $this->addItem($booking, ['cover_van_no' => '<b>X</b>', 'supplier_name' => 'A & B']);

        $rows = $this->itemRows($this->listJson());

        $this->assertSame('<b>X</b>', $rows[0]['cover_van_no']);
        $this->assertSame('A & B', $rows[0]['supplier_name']);
    }

    public function test_list_search_by_supplier_finds_bookings_with_any_matching_item(): void
    {
        $mixed = $this->makeBooking('TMS-0001');
        $this->addItem($mixed, ['supplier_name' => 'Other Co']);
        $this->addItem($mixed, ['supplier_name' => 'Speedy Carriers']);
        $other = $this->makeBooking('TMS-0002');
        $this->addItem($other, ['supplier_name' => 'Other Co']);

        $response = $this->listJson($this->columnSearch('supplier_details', 'Speedy'));

        $this->assertSame(1, $response->json('recordsFiltered'));
        $this->assertSame('TMS-0001', $response->json('data.0.job_no'));
        $this->assertCount(2, $this->itemRows($response));
    }

    public function test_list_search_by_capacity_finds_bookings_with_a_matching_item(): void
    {
        $small = $this->makeBooking('TMS-0001');
        $this->addItem($small, ['capacity' => '05 M/T']);
        $large = $this->makeBooking('TMS-0002');
        $this->addItem($large, ['capacity' => '10 M/T']);

        $response = $this->listJson($this->columnSearch('capacity_details', '10 M/T'));

        $this->assertSame(1, $response->json('recordsFiltered'));
        $this->assertSame('TMS-0002', $response->json('data.0.job_no'));
    }

    public function test_list_search_by_cover_van_still_works(): void
    {
        $first = $this->makeBooking('TMS-0001');
        $this->addItem($first, ['cover_van_no' => 'DM-1001']);
        foreach (range(1, 19) as $n) {
            $this->addItem($first, ['cover_van_no' => 'DM-2'.sprintf('%03d', $n)]);
        }
        $second = $this->makeBooking('TMS-0002');
        $this->addItem($second, ['cover_van_no' => 'CTG-77']);

        $response = $this->listJson($this->columnSearch('item_details', 'DM-2019'));

        $this->assertSame(1, $response->json('recordsFiltered'));
        $this->assertSame('TMS-0001', $response->json('data.0.job_no'));
    }

    public function test_list_does_not_return_bookings_of_another_branch(): void
    {
        $own = $this->makeBooking('TMS-0001');
        $this->addItem($own);
        $foreign = $this->makeBooking('TMS-0002', ['branch_id' => 2]);
        $this->addItem($foreign, ['supplier_name' => 'Speedy Carriers']);

        $response = $this->listJson($this->columnSearch('supplier_details', 'Speedy'));

        $this->assertSame(1, $response->json('recordsFiltered'));
        $this->assertSame('TMS-0001', $response->json('data.0.job_no'));
    }

    public function test_list_query_count_does_not_grow_with_items_per_booking(): void
    {
        $bookings = collect(['TMS-0001', 'TMS-0002', 'TMS-0003'])
            ->map(fn (string $jobNo) => $this->makeBooking($jobNo));
        $bookings->each(fn (NasFreightsBooking $booking) => $this->addItem($booking));

        $countQueries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->listJson();
            $total = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $total;
        };

        $withOneItem = $countQueries();
        $bookings->each(function (NasFreightsBooking $booking) {
            foreach (range(1, 19) as $n) {
                $this->addItem($booking, ['cover_van_no' => 'MORE-'.$n]);
            }
        });
        $withTwentyItems = $countQueries();

        $this->assertSame($withOneItem, $withTwentyItems);
    }
}
