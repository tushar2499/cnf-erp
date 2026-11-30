<?php

namespace Tests\Feature\Audit;

use App\Models\NasFreights\NasFreightsBooking;
use App\Models\NasFreights\NasFreightsCustomerBill;
use App\Models\NasFreights\NasFreightsSupplierPayment;
use App\Models\NasFreights\NasFreightsVehicle;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * A NAS Freights web import names the importing user on rows it creates or really changes, and
 * leaves the others alone when the same file is uploaded again.
 */
class NasFreightsImportAuditTest extends AuditTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createModelTables('', 'NasFreights');
        Storage::fake();
    }

    private function onFreights(string $username): User
    {
        return $this->signIn($username, 2, 'nas-freights', 'freight', 'nas_freights_branch_id', 1);
    }

    /**
     * @param  list<list<mixed>>  $rows
     */
    private function import(string $name, array $rows): void
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray($rows, null, 'A1', true);

        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);
        Storage::put('imports/test.xlsx', file_get_contents($path));

        $this->post(route("nas-freights.import.{$name}.import"), ['file_path' => 'imports/test.xlsx'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');
    }

    private function assertStamped(Model $record, User $creator, User $updater): void
    {
        $record = $record->fresh();

        $this->assertSame([$creator->id, $updater->id], [(int) $record->created_by, (int) $record->updated_by], $record->getTable());
    }

    /**
     * First run, the same file again by another user, then a changed file by a third user.
     *
     * @param  list<list<mixed>>  $rows
     * @param  list<list<mixed>>  $changedRows
     * @param  class-string<Model>  $model
     */
    private function assertImportStamps(string $name, array $rows, array $changedRows, string $model): void
    {
        $creator = $this->onFreights('karim');
        $this->import($name, $rows);
        $record = $model::query()->sole();
        $this->assertStamped($record, $creator, $creator);

        $this->onFreights('salam');
        $this->import($name, $rows);
        $this->assertStamped($record, $creator, $creator);

        $editor = $this->onFreights('nadia');
        $this->import($name, $changedRows);
        $this->assertStamped($record, $creator, $editor);
    }

    public function test_supplier_payments(): void
    {
        $rows = fn (int $amount) => [
            ['Sl', 'Date', 'Payment No', 'Supplier', 'Branch', 'Amount', 'Status', 'X', 'Comments', 'Y', 'Entry By'],
            [1, '2026-11-01', 'PAY-1', 'Acme', '', $amount, '', '', 'note', '', 'Old User'],
        ];

        $this->assertImportStamps('supplier-payments', $rows(100), $rows(150), NasFreightsSupplierPayment::class);
    }

    public function test_customer_bills(): void
    {
        $rows = fn (int $amount) => [
            ['Sl', 'X', 'Delivery Date', 'Delivery No', 'Customer', 'Address', 'Comments', 'H', 'Total', 'J', 'Status', 'L', 'Entry By'],
            [1, '', '2026-11-01', 'BILL-1', 'Acme', 'Dhaka', 'note', '', $amount, '', 'SUBMITTED', '', 'Old User'],
        ];

        $this->assertImportStamps('customer-bills', $rows(100), $rows(150), NasFreightsCustomerBill::class);
    }

    public function test_vehicles(): void
    {
        $rows = fn (string $name) => [['Number', 'Name', 'UOM', 'Price', 'SO', 'PO'], ['DM-1', $name, 'Trip', 100, 'YES', 'NO']];

        $this->assertImportStamps('vehicles', $rows('Truck'), $rows('Big Truck'), NasFreightsVehicle::class);
    }

    public function test_bookings_with_their_rows(): void
    {
        $rows = fn (int $rate) => [
            ['Job No', 'Job Date', 'Customer', 'Supplier', 'Sales Person', 'Location', 'Cover Van Details', 'Supplier Rate', 'Customer Rate', 'Remarks', 'Entry By'],
            ['JOB-1', '2026-11-01', 'Acme', 'Carrier', 'Rahim', 'Dhaka - Chittagong', 'DM-1', $rate, 200, 'note', 'Old User'],
        ];

        // Only the supplier rate of the row differs the third time; the booking's own values do not.
        $this->assertImportStamps('bookings', $rows(100), $rows(120), NasFreightsBooking::class);
    }

    public function test_customer_bill_summary_with_its_rows(): void
    {
        $creator = $this->onFreights('karim');
        $booking = NasFreightsBooking::create(['job_no' => 'JOB-1', 'status' => 'Draft', 'created_by' => $creator->id, 'updated_by' => $creator->id]);
        $booking->items()->create(['cover_van_no' => 'DM-1', 'customer_rate' => 100]);
        $rows = fn () => [
            ['To,'], ['Acme Limited'], ['Dhaka'],
            ['Bill No', 'Bill Date', 'Job No', 'Net Amount', 'TDS %', 'TDS Amt', 'VAT %', 'VAT Amt', 'Total Amt', 'Remarks'],
            ['SUM-1', '2026-11-30', 'JOB-1', 100, 0, 0, 0, 0, 100, 'note'],
        ];

        $importer = $this->onFreights('salam');
        $this->import('customer-bill-summary', $rows());
        $bill = NasFreightsCustomerBill::sole();
        $this->assertStamped($bill, $importer, $importer);
        $this->assertStamped($booking, $creator, $importer);

        // The same file writes the same rows again.
        $this->onFreights('nadia');
        $this->import('customer-bill-summary', $rows());
        $this->assertStamped($bill, $importer, $importer);

        // A rate changed on the booking gives the bill a different row.
        $booking->items()->update(['customer_rate' => 130]);
        $editor = $this->onFreights('nadia');
        $this->import('customer-bill-summary', $rows());
        $this->assertStamped($bill, $importer, $editor);
    }

    public function test_booking_updates(): void
    {
        $creator = $this->onFreights('karim');
        $booking = NasFreightsBooking::create(['job_no' => 'JOB-1', 'status' => 'Submitted', 'created_by' => $creator->id, 'updated_by' => $creator->id]);
        $rows = fn (string $note) => [
            ['Job No', 'B', 'Delivery Date', 'D', 'E', 'F', 'G', 'Qty', 'Base', 'AIT', 'TDS', 'VAT', 'Total', 'Discount', 'Forfeited', 'Status', 'Delivery', 'Note', 'Type'],
            ['JOB-1', '', '2026-11-02', '', '', '', '', 1, 100, 5, 0, 15, 120, 0, 0, 'APPROVED', 'PENDING', $note, 'DISTRIBUTION'],
        ];

        $editor = $this->onFreights('salam');
        $this->import('booking-updates', $rows('first'));
        $this->assertStamped($booking, $creator, $editor);

        $this->onFreights('nadia');
        $this->import('booking-updates', $rows('first'));
        $this->assertStamped($booking, $creator, $editor);
    }

    public function test_a_decimal_stored_with_more_places_is_not_a_change(): void
    {
        $creator = $this->onFreights('karim');
        $booking = NasFreightsBooking::create(['job_no' => 'JOB-1', 'created_by' => $creator->id, 'updated_by' => $creator->id]);

        // As MySQL returns a decimal(15,2) column.
        $booking->setRawAttributes(['total_amount' => '100.00', 'ait_percent' => '3.33'] + $booking->getAttributes(), true);

        $this->onFreights('salam');
        $booking->saveWithAudit(['total_amount' => 100.0, 'ait_percent' => 3.3333]);
        $this->assertSame($creator->id, (int) $booking->fresh()->updated_by);

        $booking->saveWithAudit(['total_amount' => 100.5]);
        $this->assertSame(auth()->id(), (int) $booking->fresh()->updated_by);
    }
}
