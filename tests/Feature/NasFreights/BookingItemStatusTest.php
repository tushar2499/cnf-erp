<?php

namespace Tests\Feature\NasFreights;

use App\Enums\NasFreights\BookingItemStatusEnum;
use App\Models\NasFreights\NasFreightsBooking;
use App\Models\NasFreights\NasFreightsBookingItem;
use App\Models\NasFreights\NasFreightsCustomerBill;
use App\Models\NasFreights\NasFreightsCustomerBillItem;
use App\Models\NasFreights\NasFreightsSupplierBill;
use App\Models\NasFreights\NasFreightsSupplierBillItem;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Feature\Audit\AuditTestCase;

/** Plan 130: one van of a transport booking can be rejected or refunded, and cannot be billed then. */
class BookingItemStatusTest extends AuditTestCase
{
    private NasFreightsBooking $booking;

    private NasFreightsBookingItem $vanA;

    private NasFreightsBookingItem $vanB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createModelTables('', 'NasFreights');
        $this->signIn('boss', 2, 'nas-freights', 'freight', 'nas_freights_branch_id', 1);

        $this->booking = $this->makeBooking('TMS-1');
        $this->vanA = $this->addVan($this->booking, 'VAN-A', 100);
        $this->vanB = $this->addVan($this->booking, 'VAN-B', 200);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeBooking(string $jobNo, array $overrides = []): NasFreightsBooking
    {
        return NasFreightsBooking::create($overrides + [
            'job_no'        => $jobNo, 'branch_id' => 1, 'status' => 'Approved', 'job_date' => '2026-10-10', 'delivery_date' => '2026-10-11',
            'customer_id'   => 5, 'customer_name' => 'Renata', 'sales_type' => 'LOCAL', 'booking_prefix' => 'CORPORATE_SALES',
            'tds_percent'   => 0, 'vat_percent' => 10, 'ait_percent' => 5, 'tds_amount' => 0, 'vat_amount' => 30, 'ait_amount' => 15, 'total_amount' => 345,
        ]);
    }

    private function addVan(NasFreightsBooking $booking, string $vanNo, int $rate): NasFreightsBookingItem
    {
        return $booking->items()->create([
            'cover_van_no'  => $vanNo, 'supplier_id' => 7, 'supplier_name' => 'Speedy', 'qty' => 1, 'supplier_rate' => $rate - 20,
            'customer_rate' => $rate, 'amount' => $rate, 'status' => 'Active',
        ]);
    }

    private function setStatus(NasFreightsBookingItem $item, string $status, ?string $reason = 'Van broke down'): TestResponse
    {
        return $this->patchJson(route('nas-freights.bookings.items.status', [$item->booking_id, $item->id]), ['status' => $status, 'reason' => $reason]);
    }

    private function putOnCustomerBill(?int $itemId, string $vanNo): NasFreightsCustomerBill
    {
        $bill = NasFreightsCustomerBill::create(['bill_no' => 'CB-1', 'customer_id' => 5, 'branch_id' => 1, 'status' => 'Draft']);
        NasFreightsCustomerBillItem::create(['bill_id' => $bill->id, 'booking_id' => $this->booking->id, 'booking_item_id' => $itemId, 'item_code' => $vanNo]);

        return $bill;
    }

    private function putOnSupplierBill(?int $itemId, string $vanNo): NasFreightsSupplierBill
    {
        $bill = NasFreightsSupplierBill::create(['pay_order_no' => 'SPO-1', 'supplier_id' => 7, 'branch_id' => 1, 'status' => 'Draft']);
        NasFreightsSupplierBillItem::create(['bill_id' => $bill->id, 'booking_id' => $this->booking->id, 'booking_item_id' => $itemId, 'item_code' => $vanNo]);

        return $bill;
    }

    /**
     * @return array<string, mixed>
     */
    private function billRow(NasFreightsBookingItem $item): array
    {
        return [
            'booking_id'  => $item->booking_id, 'booking_item_id' => $item->id, 'booking_date' => '2026-10-10', 'delivery_date' => null, 'entry_date' => null,
            'item_code'   => $item->cover_van_no, 'item_name' => $item->cover_van_no, 'd_qty' => 1, 'price' => 100, 'disc_percent' => 0, 'discount' => 0,
            'ait_percent' => 0, 'demurrage_day' => 0, 'demurrage_amount' => 0, 'line_amount' => 100,
        ];
    }

    /**
     * @param  list<NasFreightsBookingItem>  $items
     * @return array<string, mixed>
     */
    private function customerBill(array $items): array
    {
        return [
            'from_date' => '2026-10-01', 'to_date' => '2026-10-31', 'bill_date' => '2026-10-31', 'delivery_type' => 'LOCAL', 'bill_type' => 'CREDIT', 'customer_id' => 5,
            'items'     => json_encode(array_map($this->billRow(...), $items)),
        ];
    }

    /**
     * @param  list<NasFreightsBookingItem>  $items
     * @return array<string, mixed>
     */
    private function supplierBill(array $items): array
    {
        return ['from_date' => '2026-10-01', 'to_date' => '2026-10-31', 'bill_date' => '2026-10-31', 'supplier_id' => 7, 'items' => array_map($this->billRow(...), $items)];
    }

    /**
     * @param  list<list<mixed>>  $rows
     */
    private function import(string $name, array $rows): TestResponse
    {
        Storage::fake();
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray($rows, null, 'A1', true);
        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);
        Storage::put('imports/test.xlsx', file_get_contents($path));
        unlink($path);

        return $this->post(route("nas-freights.import.{$name}.import"), ['file_path' => 'imports/test.xlsx'])->assertSessionHasNoErrors();
    }

    public function test_migration_makes_saved_vans_active(): void
    {
        Schema::dropIfExists('nas_freights_booking_items');
        Schema::create('nas_freights_booking_items', function (Blueprint $table) {
            $table->id();
            $table->string('cover_van_no')->nullable();
            $table->string('location_to')->nullable();
        });
        DB::table('nas_freights_booking_items')->insert(['cover_van_no' => 'OLD']);

        $migration = require glob(database_path('migrations/*_add_status_to_nas_freights_booking_items_table.php'))[0];
        $migration->up();
        $this->assertSame(BookingItemStatusEnum::Active, NasFreightsBookingItem::sole()->status);

        $migration->down();
        $this->assertFalse(Schema::hasColumn('nas_freights_booking_items', 'status'));
    }

    #[TestWith(['Rejected', 'REJECT_VAN'])]
    #[TestWith(['Refunded', 'REFUND_VAN'])]
    public function test_a_van_is_blocked_and_restored_and_the_booking_amounts_follow(string $status, string $event): void
    {
        $this->setStatus($this->vanA, $status)->assertOk();

        $van = $this->vanA->fresh();
        $this->assertSame([$status, 'Van broke down', auth()->id()], [$van->status->value, $van->status_reason, $van->status_changed_by]);
        $this->assertNotNull($van->status_changed_at);
        $this->assertEquals([20, 10, 230], [$this->booking->fresh()->vat_amount, $this->booking->fresh()->ait_amount, $this->booking->fresh()->total_amount]);

        $log = DB::table('activity_log')->where('event', $event)->sole();
        $this->assertStringContainsString("VAN-A {$status}: Van broke down", $log->properties);

        $this->setStatus($this->vanA, 'Active', null)->assertOk();
        $this->assertSame(['Active', null], [$this->vanA->fresh()->status->value, $this->vanA->fresh()->status_reason]);
        $this->assertEquals(345, $this->booking->fresh()->total_amount);
        $this->assertSame(1, DB::table('activity_log')->where('event', 'RESTORE_VAN')->count());
    }

    public function test_blocking_every_van_makes_the_total_zero_and_keeps_the_booking_status(): void
    {
        $this->setStatus($this->vanA, 'Rejected')->assertOk();
        $this->setStatus($this->vanB, 'Refunded')->assertOk();

        $this->assertEquals(0, $this->booking->fresh()->total_amount);
        $this->assertSame('Approved', $this->booking->fresh()->status);
    }

    public function test_a_reason_a_known_status_and_a_change_are_required(): void
    {
        $this->setStatus($this->vanA, 'Rejected', null)->assertJsonValidationErrors('reason');
        $this->setStatus($this->vanA, 'Refunded', '  ')->assertJsonValidationErrors('reason');
        $this->setStatus($this->vanA, 'Lost')->assertJsonValidationErrors('status');
        $this->setStatus($this->vanA, 'Active')->assertJsonValidationErrors('status');
        $this->assertFalse($this->vanA->fresh()->isBlocked());
    }

    public function test_a_van_of_another_branch_or_booking_or_a_rejected_booking_is_refused(): void
    {
        $otherBranch = $this->addVan($this->makeBooking('TMS-2', ['branch_id' => 2]), 'VAN-C', 100);
        $this->setStatus($otherBranch, 'Rejected')->assertNotFound();

        $otherBooking = $this->makeBooking('TMS-3');
        $this->patchJson(route('nas-freights.bookings.items.status', [$otherBooking, $this->vanA]), ['status' => 'Rejected', 'reason' => 'x'])->assertNotFound();

        $this->booking->update(['status' => 'Rejected']);
        $this->setStatus($this->vanA, 'Rejected')->assertJsonValidationErrors('status');
    }

    public function test_permission_is_required(): void
    {
        $this->actingAs(User::create(['name' => 'Plain', 'username' => 'plain', 'password' => bcrypt('secret'), 'is_active' => true]));

        $this->setStatus($this->vanA, 'Rejected')->assertForbidden();
    }

    public function test_a_van_on_a_customer_bill_is_refused_and_the_other_van_is_not(): void
    {
        $this->putOnCustomerBill($this->vanA->id, 'VAN-A');

        $this->setStatus($this->vanA, 'Rejected')->assertUnprocessable()->assertJsonPath('message', 'Cover van VAN-A is on CB-1. Remove it from there first.');
        $this->setStatus($this->vanB, 'Rejected')->assertOk();
    }

    public function test_a_van_on_a_supplier_bill_with_a_deleted_van_id_is_matched_by_van_number(): void
    {
        $this->putOnSupplierBill(9999, ' van-a ');

        $this->setStatus($this->vanA, 'Refunded')->assertUnprocessable()->assertJsonPath('message', 'Cover van VAN-A is on SPO-1. Remove it from there first.');
        $this->setStatus($this->vanB, 'Refunded')->assertOk();
    }

    public function test_an_old_bill_row_that_matches_no_van_holds_every_van_of_the_booking(): void
    {
        $this->putOnSupplierBill(9999, 'RENAMED');

        $this->setStatus($this->vanA, 'Refunded')->assertUnprocessable();
        $this->setStatus($this->vanB, 'Refunded')->assertUnprocessable();
    }

    public function test_a_billed_booking_cannot_be_rejected_and_an_unbilled_one_can(): void
    {
        $bill = $this->putOnSupplierBill($this->vanB->id, 'VAN-B');

        $this->patchJson(route('nas-freights.bookings.reject', $this->booking))
            ->assertUnprocessable()->assertJsonPath('message', 'Booking TMS-1 is on SPO-1. Remove it from there first.');

        $bill->items()->delete();
        $this->patchJson(route('nas-freights.bookings.reject', $this->booking))->assertOk();
        $this->assertSame('Rejected', $this->booking->fresh()->status);
    }

    public function test_blocked_vans_and_rejected_bookings_do_not_load_on_either_bill(): void
    {
        $this->setStatus($this->vanA, 'Refunded')->assertOk();
        $this->addVan($this->makeBooking('TMS-2', ['status' => 'Rejected']), 'VAN-C', 100);
        $range = ['from_date' => '2026-10-01', 'to_date' => '2026-10-31'];

        foreach (['customer-bills' => ['customer_id' => 5], 'supplier-bills' => ['supplier_id' => 7]] as $bills => $party) {
            $response = $this->postJson(route("nas-freights.{$bills}.load-items"), $range + $party)->assertOk()->assertJsonPath('blocked_count', 2);
            $this->assertSame(['VAN-B'], array_column($response->json('items'), 'item_code'));
        }
    }

    public function test_a_posted_blocked_van_is_refused_on_store_and_update_of_both_bills(): void
    {
        $customerBill = $this->putOnCustomerBill(null, 'OTHER');
        $supplierBill = $this->putOnSupplierBill(null, 'OTHER');
        $this->vanA->update(['status' => 'Rejected']);
        $message = 'Remove these cover vans from the bill, they cannot be billed: VAN-A (TMS-1, rejected).';
        $both = [$this->vanA, $this->vanB];

        $this->postJson(route('nas-freights.customer-bills.store'), $this->customerBill($both))->assertUnprocessable()->assertJsonPath('message', $message);
        $this->putJson(route('nas-freights.customer-bills.update', $customerBill), $this->customerBill($both))->assertUnprocessable()->assertJsonPath('message', $message);
        $this->postJson(route('nas-freights.supplier-bills.store'), $this->supplierBill($both))->assertUnprocessable()->assertJsonPath('message', $message);
        $this->putJson(route('nas-freights.supplier-bills.update', $supplierBill), $this->supplierBill($both))->assertUnprocessable()->assertJsonPath('message', $message);
        $this->assertSame([1, 1], [NasFreightsCustomerBillItem::count(), NasFreightsSupplierBillItem::count()]);

        $this->postJson(route('nas-freights.supplier-bills.store'), $this->supplierBill([$this->vanB]))->assertOk();
        $this->assertSame(2, NasFreightsSupplierBillItem::count());
    }

    public function test_a_posted_row_with_a_deleted_van_id_or_a_rejected_booking_is_refused(): void
    {
        $this->vanA->update(['status' => 'Rejected']);
        $payload = $this->supplierBill([$this->vanA]);
        $payload['items'][0]['booking_item_id'] = 9999;
        $this->postJson(route('nas-freights.supplier-bills.store'), $payload)->assertUnprocessable();

        $this->booking->update(['status' => 'Rejected']);
        $this->postJson(route('nas-freights.supplier-bills.store'), $this->supplierBill([$this->vanB]))
            ->assertUnprocessable()->assertJsonPath('message', 'Remove these cover vans from the bill, they cannot be billed: VAN-B (booking TMS-1 is rejected).');
    }

    /**
     * @return array<string, mixed>
     */
    private function bookingForm(array $items): array
    {
        $customerId = DB::table('nas_freights_customers')->insertGetId(['name' => 'Renata', 'business_type' => 'transport']);

        return [
            'booking_prefix' => 'CORPORATE_SALES', 'sales_type' => 'LOCAL', 'job_date' => '2026-10-10', 'delivery_date' => '2026-10-11', 'customer_id' => $customerId,
            'cover_van_no'   => 'VAN-A', 'vat_percent' => 10, 'ait_percent' => 5, 'total_amount' => 999, 'items' => $items,
        ];
    }

    public function test_booking_edit_keeps_van_ids_and_never_touches_a_blocked_van(): void
    {
        $vanC = $this->addVan($this->booking, 'VAN-C', 300);
        $this->vanA->update(['status' => 'Rejected', 'status_reason' => 'Late']);

        $this->putJson(route('nas-freights.bookings.update', $this->booking), $this->bookingForm([
            ['id' => $this->vanA->id, 'cover_van_no' => 'HACKED', 'amount' => 1],
            ['id' => $this->vanB->id, 'cover_van_no' => 'VAN-B', 'supplier_id' => '', 'customer_rate' => 400, 'amount' => 400],
            ['id' => '', 'cover_van_no' => 'VAN-NEW', 'supplier_id' => '', 'customer_rate' => 100, 'amount' => 100],
        ]))->assertOk();

        $this->assertSame(['VAN-A', 'VAN-B', 'VAN-NEW'], $this->booking->items()->orderBy('id')->pluck('cover_van_no')->all());
        $this->assertTrue($this->vanA->fresh()->isBlocked());
        $this->assertEquals(400, $this->vanB->fresh()->amount);
        $this->assertNull($vanC->fresh());
        $this->assertEquals(575, $this->booking->fresh()->total_amount);
    }

    public function test_booking_with_only_blocked_vans_can_be_saved_but_an_empty_one_cannot(): void
    {
        $form = $this->bookingForm([]);
        $this->putJson(route('nas-freights.bookings.update', $this->booking), $form)->assertJsonValidationErrors('items');

        $this->vanA->update(['status' => 'Rejected']);
        $this->putJson(route('nas-freights.bookings.update', $this->booking), $form)->assertOk();
        $this->assertSame(['VAN-A'], $this->booking->items()->pluck('cover_van_no')->all());
    }

    public function test_booking_import_keeps_a_blocked_van_and_a_rejected_booking(): void
    {
        $this->vanA->update(['status' => 'Refunded', 'status_reason' => 'Paid back']);
        $rejected = $this->makeBooking('TMS-2', ['status' => 'Rejected']);
        $head = ['Job No', 'Job Date', 'Customer', 'Supplier', 'Sales Person', 'Location', 'Cover Van Details', 'Supplier Rate', 'Customer Rate', 'Remarks', 'Entry By'];
        $row = fn (string $job, string $van, int $rate) => [$job, '2026-10-10', 'Renata', 'Speedy', 'Rahim', 'Dhaka - Chittagong', $van, 80, $rate, '', 'User'];

        $this->import('bookings', [$head, $row('TMS-1', 'VAN-A', 100), $row('TMS-1', 'VAN-B', 200), $row('TMS-2', 'VAN-C', 50)]);

        $vans = $this->booking->items()->orderBy('id')->get();
        $this->assertSame(['Refunded', 'Active'], $vans->map(fn ($van) => $van->currentStatus()->value)->all());
        $this->assertSame('Paid back', $vans[0]->status_reason);
        $this->assertEquals(230, $this->booking->fresh()->total_amount);
        $this->assertSame(['Submitted', 'Rejected'], [$this->booking->fresh()->status, $rejected->fresh()->status]);
    }

    public function test_customer_bill_import_leaves_out_blocked_vans(): void
    {
        $this->vanA->update(['status' => 'Rejected']);

        $this->import('customer-bill-summary', [
            ['To,'], ['Renata'], ['Dhaka'],
            ['Bill No', 'Bill Date', 'Job No', 'Net Amount', 'TDS %', 'TDS Amt', 'VAT %', 'VAT Amt', 'Total Amt', 'Remarks'],
            ['SUM-1', '2026-11-30', 'TMS-1', 100, 0, 0, 0, 0, 100, 'note'],
        ])->assertSessionHas('success', 'Imported 1 customer bill(s) successfully. 1 rejected or refunded cover van(s) left out.');

        $this->assertSame(['VAN-B'], NasFreightsCustomerBillItem::pluck('item_code')->all());
    }

    public function test_pages_show_the_status_and_count_active_vans_only(): void
    {
        $this->setStatus($this->vanA, 'Rejected', 'Late <b>van</b>')->assertOk();
        $this->putOnCustomerBill($this->vanB->id, 'VAN-B');

        $this->get(route('nas-freights.bookings.show', $this->booking))->assertOk()
            ->assertSeeInOrder(['VAN-A', 'REJECTED', 'Late &lt;b&gt;van&lt;/b&gt;', 'Restore', '<del>100.00</del>', 'VAN-B', 'ACTIVE', 'Customer bill:', 'CB-1</a>', 'vanStatusModal'], false);
        $this->get(route('nas-freights.bookings.print', $this->booking))->assertOk()->assertSee('VAN-A (Rejected)')->assertSee('<del>100.00</del>', false);
        $this->get(route('nas-freights.bookings.edit', $this->booking))->assertOk()->assertSee('addBlockedRow', false);

        $list = $this->getJson(route('nas-freights.bookings.index', ['draw' => 1]), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        $this->assertSame('200.00', $list->json('data.0.item_amount'));
        $this->assertStringContainsString('1 of 2 rejected', $list->json('data.0.status_badge'));
        $this->assertEquals(200, (float) str_replace(',', '', (string) $list->json('totals.item_amount')));

        $filters = ['from_date' => '2026-10-01', 'to_date' => '2026-10-31'];
        $this->get(route('nas-freights.reports.booking', $filters))->assertOk()->assertSee('Rejected</span>', false)
            ->assertViewHas('rows', fn ($rows) => $rows->count() === 2)->assertSeeInOrder(['<tfoot>', '180.00', '200.00', '20.00'], false);
        $this->get(route('nas-freights.reports.booking.print', $filters))->assertOk()->assertSeeInOrder(['Rejected', '<tfoot>', '180.00', '200.00'], false);
        $this->get(route('nas-freights.reports.booking.pdf', $filters))->assertOk();
        $this->get(route('nas-freights.reports.booking.excel', $filters))->assertOk();
    }
}
