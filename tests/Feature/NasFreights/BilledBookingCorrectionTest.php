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
use App\Services\NasFreights\BillBookingAmounts;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Audit\AuditTestCase;

/** Plan 146: a billed cover van is locked, corrected on purpose, and the bill takes the new amount. */
class BilledBookingCorrectionTest extends AuditTestCase
{
    private NasFreightsBooking $booking;

    private NasFreightsBookingItem $billed;

    private NasFreightsBookingItem $free;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createModelTables('', 'NasFreights');
        // What money receipts add to a customer bill; the bill list totals them.
        Schema::table('nas_freights_customer_bills', function (Blueprint $table) {
            foreach (['received_amount', 'received_ait', 'received_vat', 'settled_amount', 'excess_amount'] as $column) {
                $table->decimal($column, 15, 2)->default(0);
            }
        });
        $this->signIn('boss', 2, 'nas-freights', 'freight', 'nas_freights_branch_id', 1);

        $this->booking = NasFreightsBooking::create([
            'job_no'       => 'TMS-1', 'branch_id' => 1, 'status' => 'Approved', 'job_date' => '2026-10-10', 'delivery_date' => '2026-10-11',
            'customer_id'  => 5, 'customer_name' => 'Renata', 'sales_type' => 'LOCAL', 'booking_prefix' => 'CORPORATE_SALES',
            'tds_percent'  => 0, 'vat_percent' => 0, 'ait_percent' => 0, 'total_amount' => 3200,
        ]);
        $this->billed = $this->addVan('VAN-A', 3000);
        $this->free = $this->addVan('VAN-B', 200);
    }

    private function addVan(string $vanNo, int $rate): NasFreightsBookingItem
    {
        return $this->booking->items()->create([
            'cover_van_no'         => $vanNo, 'supplier_id' => 7, 'supplier_name' => 'Speedy', 'qty' => 1, 'supplier_rate' => $rate - 100,
            'customer_rate'        => $rate, 'amount' => $rate, 'status' => 'Active', 'demurrage_days' => 0,
            'cus_demurrage_charge' => 0, 'sup_demurrage_charge' => 0,
        ]);
    }

    private function customerBill(string $status = 'Draft'): NasFreightsCustomerBill
    {
        $bill = NasFreightsCustomerBill::create(['bill_no' => 'CB-1', 'customer_id' => 5, 'branch_id' => 1, 'status' => $status, 'total_amount' => 3000]);
        NasFreightsCustomerBillItem::create($this->billRow(3000) + ['bill_id' => $bill->id]);

        return $bill;
    }

    private function supplierBill(string $status = 'Draft'): NasFreightsSupplierBill
    {
        $bill = NasFreightsSupplierBill::create(['pay_order_no' => 'SPO-1', 'supplier_id' => 7, 'branch_id' => 1, 'status' => $status, 'total_amount' => 2900]);
        NasFreightsSupplierBillItem::create($this->billRow(2900) + ['bill_id' => $bill->id]);

        return $bill;
    }

    /**
     * @return array<string, mixed>
     */
    private function billRow(int $price): array
    {
        return [
            'booking_id'       => $this->booking->id, 'booking_item_id' => $this->billed->id, 'item_code' => 'VAN-A',
            'booking_date'     => '2026-10-10', 'delivery_date' => null, 'entry_date' => null, 'price' => $price,
            'demurrage_day'    => 0, 'demurrage_amount' => 0, 'disc_percent' => 0, 'discount' => 0, 'ait_percent' => 0,
            'ait_amount'       => 0, 'vat_amount' => 0, 'tds_amount' => 0, 'line_amount' => $price,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function correct(NasFreightsBookingItem $van, array $overrides = []): TestResponse
    {
        return $this->patchJson(route('nas-freights.bookings.items.correct', [$this->booking->id, $van->id]), $overrides + [
            'customer_rate'        => 5000, 'supplier_rate' => 2900, 'demurrage_days' => 0, 'cus_demurrage_charge' => 0,
            'sup_demurrage_charge' => 0, 'challan_no' => '', 'reason' => 'Rate agreed again',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function bookingForm(array $items): array
    {
        return [
            'booking_prefix' => 'CORPORATE_SALES', 'sales_type' => 'LOCAL', 'job_date' => '2026-10-10', 'customer_id' => 5,
            'customer_name'  => 'Renata', 'delivery_date' => '2026-10-11', 'cover_van_no' => 'VAN', 'items' => $items,
        ];
    }

    private function updateBooking(array $items): TestResponse
    {
        if (! NasFreightsCustomer::whereKey(5)->exists()) {
            NasFreightsCustomer::forceCreate(['id' => 5, 'business_type' => 'transport']);
        }

        return $this->putJson(route('nas-freights.bookings.update', $this->booking->id), $this->bookingForm($items));
    }

    public function test_a_billed_van_cannot_be_changed_or_removed_from_the_booking(): void
    {
        $this->customerBill();

        $this->updateBooking([['id' => $this->billed->id, 'cover_van_no' => 'RENAMED', 'customer_rate' => 1, 'amount' => 1]])->assertOk();

        $this->assertSame('VAN-A', $this->billed->fresh()->cover_van_no);
        $this->assertEquals(3000, $this->billed->fresh()->customer_rate);
        $this->assertNull($this->free->fresh(), 'A van on no bill can still be removed.');
        $this->assertEquals(3000, $this->booking->fresh()->total_amount);
    }

    /**
     * The vans as the booking edit page receives them.
     *
     * @return list<array<string, mixed>>
     */
    private function editPageVans(): array
    {
        $html = $this->get(route('nas-freights.bookings.edit', $this->booking->id))->assertOk()->getContent();
        preg_match('/var existingItems\s*= (.*);/', $html, $match);

        return json_decode($match[1], true);
    }

    public function test_the_edit_page_gives_each_van_its_lock_and_its_bills_by_kind(): void
    {
        $customerBill = $this->customerBill();
        $supplierBill = $this->supplierBill();

        [$billed, $free] = $this->editPageVans();

        $this->assertSame('row', $billed['edit_lock']);
        $this->assertSame([
            ['label' => 'Customer bill', 'bills' => [['number' => 'CB-1', 'url' => route('nas-freights.customer-bills.show', $customerBill->id)]]],
            ['label' => 'Supplier bill', 'bills' => [['number' => 'SPO-1', 'url' => route('nas-freights.supplier-bills.show', $supplierBill->id)]]],
        ], $billed['bill_groups']);
        $this->assertSame([null, []], [$free['edit_lock'], $free['bill_groups']]);
    }

    public function test_a_bill_number_has_no_link_without_permission_to_view_that_bill(): void
    {
        $this->customerBill();
        $this->supplierBill();
        $user = new class extends User
        {
            public function hasPermission(string $permission): bool
            {
                return in_array($permission, ['freight.booking.edit', 'freight.supplier-bill.view'], true);
            }
        };
        $this->actingAs($user->forceFill(['id' => 99, 'name' => 'Plain', 'is_active' => true]));

        [$billed] = $this->editPageVans();

        $this->assertNull($billed['bill_groups'][0]['bills'][0]['url']);
        $this->assertNotNull($billed['bill_groups'][1]['bills'][0]['url']);
    }

    public function test_a_van_on_an_editable_supplier_bill_only_keeps_its_number_supplier_and_row(): void
    {
        $this->supplierBill();

        $this->assertSame('supplier', $this->editPageVans()[0]['edit_lock']);

        $this->updateBooking([['id' => $this->billed->id, 'cover_van_no' => 'RENAMED', 'supplier_id' => 8, 'supplier_name' => 'Other', 'supplier_rate' => 2500, 'customer_rate' => 3300, 'amount' => 3300]])->assertOk();

        $van = $this->billed->fresh();
        $this->assertEquals(['VAN-A', 7, 'Speedy', 2500, 3300], [$van->cover_van_no, $van->supplier_id, $van->supplier_name, $van->supplier_rate, $van->customer_rate]);
        $this->assertEquals(3300, $this->booking->fresh()->total_amount);

        // Left out of the post, the van still stays on the booking.
        $this->updateBooking([['cover_van_no' => 'VAN-NEW', 'customer_rate' => 100, 'amount' => 100]])->assertOk();

        $this->assertNotNull($this->billed->fresh());
        $this->assertEquals(3400, $this->booking->fresh()->total_amount);

        $this->updateBooking([])->assertJsonValidationErrors('items');
    }

    public function test_a_van_on_a_confirmed_supplier_bill_is_locked_whole(): void
    {
        $this->supplierBill('Approved');

        $this->assertSame('row', $this->editPageVans()[0]['edit_lock']);

        $this->updateBooking([['id' => $this->billed->id, 'cover_van_no' => 'VAN-A', 'supplier_rate' => 1, 'customer_rate' => 1, 'amount' => 1]])->assertOk();

        $this->assertEquals([2900, 3000], [$this->billed->fresh()->supplier_rate, $this->billed->fresh()->customer_rate]);
    }

    public function test_a_billed_booking_cannot_be_deleted(): void
    {
        $this->customerBill();

        $this->deleteJson(route('nas-freights.bookings.destroy', $this->booking->id))->assertUnprocessable();

        $this->assertNotNull($this->booking->fresh());
    }

    public function test_correcting_a_billed_van_saves_the_values_the_total_and_the_reason(): void
    {
        $this->customerBill();

        $this->correct($this->billed)->assertOk()->assertJsonPath('message', 'Cover van VAN-A is corrected. Open and update: CB-1.');

        $this->assertEquals(5000, $this->billed->fresh()->customer_rate);
        $this->assertEquals(5000, $this->billed->fresh()->amount);
        $this->assertEquals(5200, $this->booking->fresh()->total_amount);
        $log = json_decode(DB::table('activity_log')->where('event', 'CORRECT_VAN')->sole()->properties, true);
        $this->assertSame('Rate agreed again', $log['attributes']['reason']);
        $this->assertEquals(3000, $log['old']['customer_rate']);
    }

    public function test_correction_is_refused_without_permission_bill_reason_or_change(): void
    {
        $this->correct($this->billed)->assertJsonValidationErrors(['reason' => 'on no bill']);

        $this->customerBill();
        $this->correct($this->billed, ['reason' => ''])->assertJsonValidationErrors('reason');
        $this->correct($this->billed, ['customer_rate' => 3000])->assertJsonValidationErrors(['reason' => 'Nothing was changed']);
        $this->correct($this->free)->assertJsonValidationErrors(['reason' => 'on no bill']);

        $this->booking->update(['status' => 'Rejected']);
        $this->correct($this->billed)->assertJsonValidationErrors(['reason' => 'rejected']);

        $this->actingAs(User::create(['name' => 'Plain', 'username' => 'plain', 'password' => bcrypt('secret'), 'is_active' => true]));
        $this->correct($this->billed)->assertForbidden();
    }

    public function test_a_confirmed_supplier_bill_locks_the_supplier_side_only(): void
    {
        $this->supplierBill('Approved');

        $this->correct($this->billed, ['supplier_rate' => 3500])->assertJsonValidationErrors(['reason' => 'SPO-1, which is confirmed']);
        $this->correct($this->billed, ['demurrage_days' => 2, 'sup_demurrage_charge' => 100])->assertJsonValidationErrors('reason');
        $this->correct($this->billed)->assertOk();

        $this->assertEquals(2900, $this->billed->fresh()->supplier_rate);
        $this->assertEquals(5000, $this->billed->fresh()->customer_rate);
    }

    public function test_the_view_page_offers_correct_on_the_billed_van_only(): void
    {
        $this->supplierBill('Approved');

        $html = $this->get(route('nas-freights.bookings.show', $this->booking->id))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'btn-outline-primary btn-van-correct'));
        $this->assertStringContainsString('data-supplier-lock="SPO-1"', $html);
        $this->assertStringContainsString('id="vanCorrectModal"', $html);
    }

    public function test_the_view_page_shows_the_bills_to_a_user_who_cannot_correct(): void
    {
        $this->customerBill();
        $this->supplierBill();
        $user = new class extends User
        {
            public function hasPermission(string $permission): bool
            {
                return $permission === 'freight.booking.view';
            }
        };
        $this->actingAs($user->forceFill(['id' => 99, 'name' => 'Plain', 'is_active' => true]));

        $this->get(route('nas-freights.bookings.show', $this->booking->id))->assertOk()
            ->assertSeeInOrder(['<th>Bills</th>', 'Customer bill:', 'CB-1', 'Supplier bill:', 'SPO-1'], false)
            ->assertDontSee('<th>Action</th>', false)
            ->assertDontSee('btn-outline-primary btn-van-correct', false);

        $this->correct($this->billed)->assertForbidden();
    }

    public function test_the_customer_bill_view_page_shows_the_booking_number_to_every_viewer(): void
    {
        $bill = $this->customerBill();
        $bookingLink = 'href="'.route('nas-freights.bookings.show', $this->booking->id).'"';

        $this->get(route('nas-freights.customer-bills.show', $bill->id))->assertOk()
            ->assertSeeInOrder(['<th>Booking No</th>', $bookingLink, 'TMS-1'], false);

        $user = new class extends User
        {
            public function hasPermission(string $permission): bool
            {
                return $permission === 'freight.customer-bill.view';
            }
        };
        $this->actingAs($user->forceFill(['id' => 99, 'name' => 'Plain', 'is_active' => true]));

        $this->get(route('nas-freights.customer-bills.show', $bill->id))->assertOk()
            ->assertSeeInOrder(['<th>Booking No</th>', 'TMS-1'], false)
            ->assertDontSee($bookingLink, false);
        $this->get(route('nas-freights.customer-bills.edit', $bill->id))->assertForbidden();
    }

    public function test_amounts_are_matched_by_van_id_then_by_the_only_van_with_that_number(): void
    {
        $this->billed->update(['demurrage_days' => 2, 'cus_demurrage_charge' => 500]);
        $amounts = app(BillBookingAmounts::class);
        $row = ['booking_id' => $this->booking->id, 'booking_item_id' => 9999, 'item_code' => ' van-a ', 'price' => 1, 'demurrage_day' => 0, 'demurrage_amount' => 0];

        $byNumber = $amounts->apply([$row], BillBookingAmounts::CUSTOMER)[0];
        $this->assertEquals([3000, 2, 1000, null], [$byNumber['price'], $byNumber['demurrage_day'], $byNumber['demurrage_amount'], $byNumber['booking_note']]);

        $renamed = $amounts->apply([['item_code' => 'GONE'] + $row], BillBookingAmounts::CUSTOMER)[0];
        $this->assertEquals([1, 'not_found'], [$renamed['price'], $renamed['booking_note']]);

        $this->addVan('VAN-A', 700);
        $twice = $amounts->apply([$row], BillBookingAmounts::CUSTOMER)[0];
        $this->assertSame('not_found', $twice['booking_note']);
        $byId = $amounts->apply([['booking_item_id' => $this->billed->id] + $row], BillBookingAmounts::CUSTOMER)[0];
        $this->assertEquals(3000, $byId['price']);
    }

    public function test_a_van_with_no_rate_keeps_the_billed_amount(): void
    {
        $this->billed->update(['customer_rate' => 0]);
        $bill = $this->customerBill();

        $row = app(BillBookingAmounts::class)->forEdit($bill->items, BillBookingAmounts::CUSTOMER)[0];

        $this->assertEquals([3000, 'zero_rate'], [$row['price'], $row['booking_note']]);
    }

    public function test_the_customer_bill_shows_the_corrected_amount_and_saves_it_over_a_stale_one(): void
    {
        $bill = $this->customerBill();
        $this->correct($this->billed)->assertOk();

        $html = $this->get(route('nas-freights.customer-bills.edit', $bill))->assertOk()->getContent();
        preg_match('/var existingItems = (.*);/', $html, $match);
        $item = json_decode($match[1], true)[0];
        $this->assertEquals([5000, 3000], [$item['price'], $item['billed_price']]);

        $this->putJson(route('nas-freights.customer-bills.update', $bill), [
            'from_date' => '2026-10-01', 'to_date' => '2026-10-31', 'bill_date' => '2026-10-31', 'delivery_type' => 'LOCAL',
            'bill_type' => 'CREDIT', 'customer_id' => 5, 'items' => json_encode([$this->billRow(3000)]),
        ])->assertOk();

        $this->assertEquals(5000, $bill->items()->sole()->price);
        $this->assertEquals(5000, $bill->items()->sole()->line_amount);
        $this->assertEquals(5000, $bill->fresh()->total_amount);
    }

    public static function taxBases(): array
    {
        return [
            'VAT on the rate'         => [0, 750.0],
            'VAT on the rate and AIT' => [1, 765.0],
        ];
    }

    #[DataProvider('taxBases')]
    public function test_tds_ait_and_vat_are_worked_out_again_on_the_corrected_amount(int $vatOnAit, float $vat): void
    {
        $bill = $this->customerBill();
        $this->correct($this->billed)->assertOk();

        // The browser posts figures from before the correction; none of them may be kept.
        $this->putJson(route('nas-freights.customer-bills.update', $bill), [
            'from_date'    => '2026-10-01', 'to_date' => '2026-10-31', 'bill_date' => '2026-10-31', 'delivery_type' => 'LOCAL',
            'bill_type'    => 'CREDIT', 'customer_id' => 5, 'tds_percent' => 5, 'ait_percent' => 2, 'vat_percent' => 15, 'vat_on_ait' => $vatOnAit,
            'tds_amount'   => 150, 'ait_amount' => 60, 'vat_amount' => 450, 'sub_total' => 3510, 'total_amount' => 3660,
            'items'        => json_encode([['ait_amount' => 60, 'vat_amount' => 450, 'line_amount' => 3510] + $this->billRow(3000)]),
        ])->assertOk();

        $row = $bill->items()->sole();
        $this->assertEquals([5000, 100, $vat, 250, 5100 + $vat], [$row->price, $row->ait_amount, $row->vat_amount, $row->tds_amount, $row->line_amount]);

        $bill->refresh();
        $this->assertEquals(
            [100, $vat, 250, 5100 + $vat, 5350 + $vat],
            [$bill->ait_amount, $bill->vat_amount, $bill->tds_amount, $bill->sub_total, $bill->total_amount],
        );
    }

    public function test_the_supplier_bill_saves_the_corrected_amount(): void
    {
        $bill = $this->supplierBill();
        $this->correct($this->billed, ['supplier_rate' => 3500, 'demurrage_days' => 1, 'sup_demurrage_charge' => 200])->assertOk();

        $this->putJson(route('nas-freights.supplier-bills.update', $bill), [
            'from_date' => '2026-10-01', 'to_date' => '2026-10-31', 'bill_date' => '2026-10-31', 'supplier_id' => 7,
            'items'     => [$this->billRow(2900)],
        ])->assertOk();

        $line = $bill->items()->sole();
        $this->assertEquals([3500, 200, 3700], [$line->price, $line->demurrage_amount, $line->line_amount]);
        $this->assertEquals(3700, $bill->fresh()->total_amount);
    }

    public function test_load_items_returns_the_current_amounts_of_the_rows_on_screen(): void
    {
        $this->customerBill();
        $this->correct($this->billed)->assertOk();

        $this->postJson(route('nas-freights.customer-bills.load-items'), [
            'from_date' => '2026-10-01', 'to_date' => '2026-10-31', 'customer_id' => 5, 'rows' => json_encode([$this->billRow(3000)]),
        ])->assertOk()->assertJsonPath('current.0.price', 5000);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function billLists(): array
    {
        return [
            'customer draft'     => ['customer', 'Draft'],
            'customer confirmed' => ['customer', 'Approved'],
            'supplier draft'     => ['supplier', 'Draft'],
        ];
    }

    #[DataProvider('billLists')]
    public function test_the_list_marks_a_bill_whose_booking_changed(string $side, string $status): void
    {
        $bill = $side === 'customer' ? $this->customerBill($status) : $this->supplierBill($status);
        $list = fn () => $this->getJson(route("nas-freights.{$side}-bills.index"), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data.0');

        $this->assertStringNotContainsString('Booking changed', $list()['status_badge']);

        $this->correct($this->billed, ['supplier_rate' => 3500])->assertOk();
        $row = $list();

        $this->assertStringContainsString('Booking changed', $row['status_badge']);
        $this->assertStringContainsString(route("nas-freights.{$side}-bills.edit", $bill), $row['action']);
        $this->assertArrayNotHasKey('items', $row);
    }
}
