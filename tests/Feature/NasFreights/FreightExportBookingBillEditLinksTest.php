<?php

namespace Tests\Feature\NasFreights;

use App\Models\NasFreights\NasFreightsFreightExportBooking;
use App\Models\NasFreights\NasFreightsFreightExportBookingBill;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class FreightExportBookingBillEditLinksTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        view()->share('errors', new ViewErrorBag);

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
    }

    private function makeUser(bool $isSuper): User
    {
        $user = User::create([
            'name'      => 'Test User',
            'username'  => 'tester',
            'email'     => 'tester@example.com',
            'password'  => bcrypt('secret'),
            'is_active' => true,
        ]);
        $user->forceFill(['is_super' => $isSuper])->save();

        return $user;
    }

    private function makeBill(): NasFreightsFreightExportBookingBill
    {
        $booking = new NasFreightsFreightExportBooking(['export_booking_no' => 'EXP-0001']);
        $booking->id = 77;
        $booking->setRelation('customer', null);
        $booking->setRelation('overseasAgent', null);
        $booking->setRelation('items', collect());
        $booking->setRelation('bills', collect());
        $booking->setRelation('documents', collect());
        $booking->setRelation('expense', null);

        $bill = new NasFreightsFreightExportBookingBill([
            'bill_no'       => 'BILL-0001',
            'bill_type'     => 'Customer',
            'bill_date'     => '2026-11-11',
            'currency'      => 'BDT',
            'exchange_rate' => 1,
        ]);
        $bill->id = 55;
        $bill->export_booking_id = 77;
        $bill->setRelation('exportBooking', $booking);
        $bill->setRelation('items', collect());

        return $bill;
    }

    private function renderEdit(): string
    {
        $bill = $this->makeBill();

        return view('nas-freights.freight-export-booking-bills.create', [
            'bill'              => $bill,
            'booking'           => $bill->exportBooking,
            'existingBillTypes' => [],
            'descriptions'      => collect(),
            'canAddDescription' => false,
            'banks'             => collect(),
        ])->render();
    }

    public function test_edit_page_links_to_bill_view_and_print(): void
    {
        $this->actingAs($this->makeUser(true));

        $html = $this->renderEdit();

        $this->assertStringContainsString('href="'.route('nas-freights.freight-export-booking-bills.show', 55).'"', $html);
        $this->assertStringContainsString('href="'.route('nas-freights.freight-export-booking-bills.print', 55).'"', $html);
        $this->assertMatchesRegularExpression('/<a href="[^"]+\/55\/print" target="_blank" rel="noopener"/', $html);
    }

    public function test_edit_page_hides_links_without_permission(): void
    {
        $this->actingAs($this->makeUser(false));

        $html = $this->renderEdit();

        $this->assertStringNotContainsString('href="'.route('nas-freights.freight-export-booking-bills.show', 55).'"', $html);
        $this->assertStringNotContainsString('href="'.route('nas-freights.freight-export-booking-bills.print', 55).'"', $html);
    }

    public function test_edit_page_has_new_bill_link_to_the_same_booking_for_users_who_can_create(): void
    {
        $this->actingAs($this->makeUser(true));

        $html = $this->renderEdit();

        $this->assertStringContainsString(
            'href="'.route('nas-freights.freight-export-booking-bills.create', ['booking_id' => 77]).'"',
            $html
        );
        $this->assertStringContainsString('id="btnNewBill"', $html);
        $this->assertStringContainsString('<i class="fa fa-plus me-1"></i> New Bill', $html);
    }

    public function test_new_bill_link_sits_in_the_top_bar_after_print_and_before_back_to_list(): void
    {
        $this->actingAs($this->makeUser(true));

        $html = $this->renderEdit();

        $print = strpos($html, '<i class="fa fa-print me-1"></i> Print');
        $newBill = strpos($html, '<i class="fa fa-plus me-1"></i> New Bill');
        $back = strpos($html, 'Back To List');

        $this->assertNotFalse($newBill);
        $this->assertGreaterThan($print, $newBill);
        $this->assertLessThan($back, $newBill);
    }

    public function test_edit_page_hides_new_bill_link_without_create_permission(): void
    {
        $this->actingAs($this->makeUser(false));

        $this->assertStringNotContainsString('id="btnNewBill"', $this->renderEdit());
    }

    public function test_edit_page_has_a_stay_save_and_a_list_save_button_in_that_order(): void
    {
        $this->actingAs($this->makeUser(true));

        $html = $this->renderEdit();

        $stay = strpos($html, 'name="save_action" value="stay"');
        $list = strpos($html, 'name="save_action" value="list"');

        $this->assertNotFalse($stay);
        $this->assertNotFalse($list);
        // The first submit button is the one Enter triggers: it must be the one that stays on the page.
        $this->assertLessThan($list, $stay);
        $this->assertStringContainsString('title="Save and stay on this page"', $html);
        $this->assertStringContainsString('title="Save and go to the bill list"', $html);
        $this->assertStringContainsString('Update Bill', $html);
    }

    public function test_create_page_keeps_the_single_save_bill_button(): void
    {
        $this->actingAs($this->makeUser(true));

        $html = view('nas-freights.freight-export-booking-bills.create', [
            'booking'           => null,
            'existingBillTypes' => [],
            'descriptions'      => collect(),
            'canAddDescription' => false,
            'banks'             => collect(),
        ])->render();

        $this->assertStringNotContainsString('name="save_action"', $html);
        $this->assertStringNotContainsString('id="btnNewBill"', $html);
        $this->assertStringContainsString('Save Bill', $html);
    }

    public function test_edit_page_shows_the_success_message_after_a_save(): void
    {
        $this->actingAs($this->makeUser(true));
        session()->flash('success', 'Bill updated successfully.');

        $this->assertStringContainsString('Bill updated successfully.', $this->renderEdit());
    }

    public function test_create_page_has_no_view_or_print_links(): void
    {
        $this->actingAs($this->makeUser(true));

        $html = view('nas-freights.freight-export-booking-bills.create', [
            'booking'           => null,
            'existingBillTypes' => [],
            'descriptions'      => collect(),
            'canAddDescription' => false,
            'banks'             => collect(),
        ])->render();

        $this->assertStringNotContainsString('fa-print', $html);
        $this->assertStringNotContainsString('<i class="fa fa-eye me-1"></i> View', $html);
    }
}
