<?php

namespace Tests\Feature\NasFreights;

use App\Models\NasFreights\NasFreightsBooking;
use App\Models\NasFreights\NasFreightsBookingItem;
use App\Models\NasFreights\NasFreightsCustomer;
use App\Models\NasFreights\NasFreightsCustomerBill;
use App\Models\NasFreights\NasFreightsCustomerBillItem;
use App\Models\NasFreights\NasFreightsSupplierBill;
use App\Models\NasFreights\NasFreightsSupplierBillItem;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BillItemBookingNoTest extends TestCase
{
    private const JOB_NO = 'TMS-COR-2026-0000001';

    private const CUSTOMER_ID = 5;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createSchema();
        $this->signIn();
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
            $table->string('slug');
            $table->string('name');
        });

        $models = [
            new NasFreightsBooking,
            new NasFreightsBookingItem,
            new NasFreightsCustomer,
            new NasFreightsCustomerBill,
            new NasFreightsCustomerBillItem,
            new NasFreightsSupplierBill,
            new NasFreightsSupplierBillItem,
        ];

        foreach ($models as $model) {
            Schema::create($model->getTable(), function (Blueprint $table) use ($model) {
                $table->id();

                foreach ($model->getFillable() as $column) {
                    $table->string($column)->nullable();
                }

                $table->timestamps();
            });
        }
    }

    private function signIn(): void
    {
        $user = User::create([
            'name'     => 'Super User',
            'username' => 'super',
            'email'    => 'super@example.com',
            'password' => bcrypt('secret'),
        ]);
        $user->forceFill(['is_super' => true])->save();

        $this->actingAs($user)->withSession([
            'active_company_id'        => 1,
            'active_company_slug'      => 'nas-freights',
            'active_company_name'      => 'NAS Freights',
            'active_company_type'      => 'freight',
            'nas_freights_branch_id'   => 1,
            'nas_freights_branch_name' => 'Corporate',
            'nas_freights_branch_code' => 'COR',
        ]);
    }

    private function seedBooking(int $branchId = 1): NasFreightsBookingItem
    {
        $booking = NasFreightsBooking::create([
            'job_no'      => self::JOB_NO,
            'branch_id'   => $branchId,
            'job_date'    => '2026-10-10',
            'customer_id' => self::CUSTOMER_ID,
            'status'      => 'Draft',
        ]);

        return NasFreightsBookingItem::create([
            'booking_id'    => $booking->id,
            'cover_van_no'  => 'D/M/TA-13-4117',
            'customer_rate' => 100,
            'supplier_rate' => 80,
            'status'        => 'Active',
        ]);
    }

    private function loadItem(string $routeName): array
    {
        $response = $this->postJson(route($routeName), [
            'from_date'   => '2026-10-01',
            'to_date'     => '2026-10-31',
            'customer_id' => self::CUSTOMER_ID,
        ]);

        $response->assertOk()->assertJsonCount(1, 'items');

        return $response->json('items.0');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function loadItemsRoutes(): array
    {
        return [
            'customer bill' => ['nas-freights.customer-bills.load-items'],
            'supplier bill' => ['nas-freights.supplier-bills.load-items'],
        ];
    }

    #[DataProvider('loadItemsRoutes')]
    public function test_load_items_returns_booking_number_and_link(string $routeName): void
    {
        $vanItem = $this->seedBooking();

        $item = $this->loadItem($routeName);

        $this->assertSame(self::JOB_NO, $item['job_no']);
        $this->assertSame(route('nas-freights.bookings.show', $vanItem->booking_id), $item['booking_url']);
    }

    #[DataProvider('loadItemsRoutes')]
    public function test_booking_of_another_branch_has_number_but_no_link(string $routeName): void
    {
        $this->seedBooking(branchId: 2);

        $item = $this->loadItem($routeName);

        $this->assertSame(self::JOB_NO, $item['job_no']);
        $this->assertNull($item['booking_url']);
    }

    public function test_user_without_booking_view_permission_gets_no_link(): void
    {
        $booking = $this->seedBooking()->booking;
        session(['nas_freights_branch_id' => 1]);

        $this->assertNotNull($booking->openUrl());

        $this->actingAs(new User(['name' => 'No Role']));

        $this->assertNull($booking->openUrl());
    }

    public function test_customer_bill_edit_page_carries_booking_number(): void
    {
        $vanItem = $this->seedBooking();
        $bill = NasFreightsCustomerBill::create(['branch_id' => 1, 'bill_no' => 'CB-1', 'status' => 'Draft']);
        NasFreightsCustomerBillItem::create([
            'bill_id'    => $bill->id,
            'booking_id' => $vanItem->booking_id,
            'item_code'  => $vanItem->cover_van_no,
        ]);

        $html = $this->get(route('nas-freights.customer-bills.edit', $bill))->assertOk()->getContent();

        $this->assertExistingItemHasBooking($html, $vanItem);
        $this->assertBookingColumn($html);
    }

    public function test_supplier_bill_edit_page_carries_booking_number(): void
    {
        $vanItem = $this->seedBooking();
        $bill = NasFreightsSupplierBill::create(['branch_id' => 1, 'pay_order_no' => 'SPO-1', 'status' => 'Draft']);
        NasFreightsSupplierBillItem::create([
            'bill_id'    => $bill->id,
            'booking_id' => $vanItem->booking_id,
            'item_code'  => $vanItem->cover_van_no,
        ]);

        $html = $this->get(route('nas-freights.supplier-bills.edit', $bill))->assertOk()->getContent();

        $this->assertExistingItemHasBooking($html, $vanItem);
        $this->assertBookingColumn($html);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function createRoutes(): array
    {
        return [
            'customer bill' => ['nas-freights.customer-bills.create'],
            'supplier bill' => ['nas-freights.supplier-bills.create'],
        ];
    }

    #[DataProvider('createRoutes')]
    public function test_create_page_has_booking_column(string $routeName): void
    {
        $html = $this->get(route($routeName))->assertOk()->getContent();

        $this->assertBookingColumn($html);
    }

    private function assertExistingItemHasBooking(string $html, NasFreightsBookingItem $vanItem): void
    {
        $this->assertSame(1, preg_match('/var existingItems = (.*);/', $html, $match));

        $item = json_decode($match[1], true)[0];

        $this->assertSame(self::JOB_NO, $item['job_no']);
        $this->assertSame(route('nas-freights.bookings.show', $vanItem->booking_id), $item['booking_url']);
    }

    /**
     * The column is third, and the footer still spans as many columns as the header has.
     */
    private function assertBookingColumn(string $html): void
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new DOMXPath($document);
        $headers = $xpath->query('//table[@id="rowsTable"]/thead/tr/th');

        $this->assertSame('Booking No', trim($headers->item(2)->textContent));

        $footerSpan = 0;
        foreach ($xpath->query('//table[@id="rowsTable"]/tfoot/tr/td') as $cell) {
            $footerSpan += (int) ($cell->getAttribute('colspan') ?: 1);
        }

        $this->assertSame($headers->length, $footerSpan);
        $this->assertStringContainsString('class="row-booking-no text-nowrap align-middle"', $html);
        $this->assertStringContainsString('function itemsNotInTable(items)', $html);
    }
}
