<?php

namespace Tests\Feature\NasFreights;

use App\Models\NasFreights\NasFreightsBooking;
use App\Models\NasFreights\NasFreightsSupplierBill;
use App\Models\NasFreights\NasFreightsSupplierBillItem;
use App\Models\NasFreights\NasFreightsSupplierPayment;
use App\Models\NasFreights\NasFreightsSupplierPaymentAllocation;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SupplierBillShowTest extends TestCase
{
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

        Schema::create('nas_freights_bookings', function (Blueprint $table) {
            $table->id();
            $table->string('job_no')->nullable();
            $table->timestamps();
        });

        $this->createTable('nas_freights_supplier_bills', (new NasFreightsSupplierBill)->getFillable());
        $this->createTable('nas_freights_supplier_bill_items', (new NasFreightsSupplierBillItem)->getFillable());
        // The bill page lists what is paid on the bill.
        $this->createTable('nas_freights_supplier_payments', (new NasFreightsSupplierPayment)->getFillable());
        $this->createTable('nas_freights_supplier_payment_allocations', (new NasFreightsSupplierPaymentAllocation)->getFillable());

        $this->viewMigration()->up();
    }

    private function viewMigration(): object
    {
        return require glob(database_path('migrations/*_create_nas_freights_transport_supplier_payment_order_view.php'))[0];
    }

    /**
     * @param  array<int, string>  $columns
     */
    private function createTable(string $name, array $columns): void
    {
        Schema::create($name, function (Blueprint $table) use ($columns) {
            $table->id();

            foreach ($columns as $column) {
                $table->string($column)->nullable();
            }

            $table->timestamps();
        });
    }

    private function signIn(): void
    {
        $user = User::create([
            'name'      => 'Super User',
            'username'  => 'super',
            'email'     => 'super@example.com',
            'password'  => bcrypt('secret'),
            'is_active' => true,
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

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<string, mixed>  $attributes
     */
    private function seedBill(array $items, array $attributes = []): NasFreightsSupplierBill
    {
        $bill = NasFreightsSupplierBill::create($attributes + [
            'branch_id'     => 1,
            'pay_order_no'  => 'SPO-000197',
            'invoice_no'    => '308/2026',
            'supplier_name' => 'Shahnaz Enterprise',
            'bill_date'     => '2026-09-30',
            'total_amount'  => collect($items)->sum('line_amount'),
            'status'        => 'Draft',
        ]);

        foreach ($items as $item) {
            NasFreightsSupplierBillItem::create($item + ['bill_id' => $bill->id]);
        }

        return $bill;
    }

    /**
     * @return array<string, mixed>
     */
    private function item(?string $jobNo, string $date, float $demurrageDays = 0, float $demurrageAmount = 0): array
    {
        return [
            'booking_id'       => $jobNo ? NasFreightsBooking::forceCreate(['job_no' => $jobNo])->id : null,
            'booking_date'     => $date,
            'item_code'        => 'D/M/TA-13-4117',
            'location'         => 'Bhaluka Site',
            'b_qty'            => 1,
            'price'            => 10000,
            'demurrage_day'    => $demurrageDays,
            'demurrage_amount' => $demurrageAmount,
            'line_amount'      => 10000 + $demurrageAmount,
        ];
    }

    /**
     * The text of each cell, row by row, for the rows the XPath query finds.
     *
     * @return array<int, array<int, string>>
     */
    private function cells(string $html, string $rowQuery): array
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new DOMXPath($document);
        $rows = [];

        foreach ($xpath->query($rowQuery) as $row) {
            $rows[] = array_map(
                fn ($cell) => trim($cell->textContent),
                iterator_to_array($xpath->query('./th|./td', $row), false),
            );
        }

        return $rows;
    }

    private function viewPage(NasFreightsSupplierBill $bill): string
    {
        return $this->get(route('nas-freights.supplier-bills.show', $bill))->assertOk()->getContent();
    }

    public function test_view_table_shows_supplier_name_and_payment_order_no_before_job_no(): void
    {
        $bill = $this->seedBill([
            $this->item('TMS-DK-2026-0000683', '2026-09-01'),
            $this->item('TMS-DK-2026-0000690', '2026-09-02', demurrageDays: 2, demurrageAmount: 2500),
        ]);

        $html = $this->viewPage($bill);

        $this->assertStringContainsString('Supplier Payment Order (2)', $html);
        $this->assertSame([[
            'SL', 'Supplier Name', 'Payment Order No', 'Job No', 'Delivery Date', 'Cover Van No',
            'Location', 'Rate', 'Dem. Days', 'Dem. Amount', 'Total Amount',
        ]], $this->cells($html, '//table[@id="itemsTable"]/thead/tr'));
        $this->assertSame([
            ['1', 'Shahnaz Enterprise', 'SPO-000197', 'TMS-DK-2026-0000683', '01 Sep 2026', 'D/M/TA-13-4117', 'Bhaluka Site', '10,000.00', '0.00', '0.00', '10,000.00'],
            ['2', 'Shahnaz Enterprise', 'SPO-000197', 'TMS-DK-2026-0000690', '02 Sep 2026', 'D/M/TA-13-4117', 'Bhaluka Site', '10,000.00', '2.00', '2,500.00', '12,500.00'],
        ], $this->cells($html, '//table[@id="itemsTable"]/tbody/tr'));
        $this->assertSame(
            [['Total', '20,000.00', '2', '2,500.00', '22,500.00']],
            $this->cells($html, '//table[@id="itemsTable"]/tfoot/tr'),
        );
    }

    public function test_view_table_shows_a_dash_for_a_blank_supplier_name_and_a_row_without_a_job(): void
    {
        $bill = $this->seedBill([$this->item(null, '2026-09-01')], ['supplier_name' => null]);

        [$row] = $this->cells($this->viewPage($bill), '//table[@id="itemsTable"]/tbody/tr');

        $this->assertSame(['—', 'SPO-000197', '—'], array_slice($row, 1, 3));
    }

    public function test_database_view_gives_one_row_per_bill_row_with_the_bill_and_job_values(): void
    {
        $bill = $this->seedBill([$this->item('TMS-DK-2026-0000683', '2026-09-01')]);
        $this->seedBill([$this->item('TMS-DK-2026-0000690', '2026-09-02')], ['pay_order_no' => 'SPO-000198']);

        $rows = DB::table('nas_freights_transport_supplier_payment_order_view')->where('bill_id', $bill->id)->get();

        $this->assertCount(1, $rows);
        $this->assertSame(
            ['Shahnaz Enterprise', 'SPO-000197', 'TMS-DK-2026-0000683', '2026-09-01', 'D/M/TA-13-4117'],
            [$rows[0]->supplier_name, $rows[0]->pay_order_no, $rows[0]->job_no, $rows[0]->delivery_date, $rows[0]->cover_van_no],
        );
    }

    public function test_view_migration_can_be_rolled_back_and_run_again(): void
    {
        $this->viewMigration()->down();
        $this->assertFalse(Schema::hasView('nas_freights_transport_supplier_payment_order_view'));

        $this->viewMigration()->up();
        $this->assertTrue(Schema::hasView('nas_freights_transport_supplier_payment_order_view'));
    }

    public function test_print_table_keeps_its_own_columns(): void
    {
        $bill = $this->seedBill([$this->item('TMS-DK-2026-0000683', '2026-09-01')]);

        $html = $this->get(route('nas-freights.supplier-bills.print', $bill))->assertOk()->getContent();

        $this->assertSame([[
            'SL', 'Job No', 'Delivery Date', 'Cover Van No', 'Location',
            'Rate', 'Dem. Days', 'Dem. Amount', 'Total Amount',
        ]], $this->cells($html, '//table[contains(@class, "items")]/thead/tr'));
    }

    public function test_bill_form_pages_lock_booking_fields_and_give_notes_a_placeholder(): void
    {
        $bill = $this->seedBill([$this->item(null, '2026-09-01')]);

        foreach ([route('nas-freights.supplier-bills.create'), route('nas-freights.supplier-bills.edit', $bill)] as $page) {
            $html = $this->get($page)->assertOk()->getContent();

            foreach (['bdate', 'icode', 'iname', 'loc', 'price'] as $field) {
                $this->assertMatchesRegularExpression('/row-'.$field.'[^>]* readonly /', $html);
            }

            foreach (['edate', 'demday', 'notes'] as $field) {
                $this->assertDoesNotMatchRegularExpression('/row-'.$field.'"[^>]* readonly/', $html);
            }

            $this->assertMatchesRegularExpression('/row-notes"[^>]* placeholder="/', $html);
        }
    }

    public function test_bill_saved_without_quantity_fields_stores_a_quantity_of_one(): void
    {
        $this->createActivityLogTable();
        $row = $this->item(null, '2026-09-01');
        unset($row['b_qty']);

        $this->post(route('nas-freights.supplier-bills.store'), [
            'from_date'     => '2026-09-01',
            'to_date'       => '2026-09-30',
            'bill_date'     => '2026-09-30',
            'supplier_name' => 'Shahnaz Enterprise',
            'items'         => [$row + ['booking_item_id' => null, 'entry_date' => null]],
        ])->assertOk();

        $item = NasFreightsSupplierBillItem::firstOrFail();
        $this->assertEquals([1, 1, 0], [$item->b_qty, $item->d_qty, $item->due_qty]);
        $this->assertEquals(10000, NasFreightsSupplierBill::firstOrFail()->total_amount);
    }
}
