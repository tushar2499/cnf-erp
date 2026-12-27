<?php

namespace Tests\Feature\NasFreights;

use App\Models\NasFreights\NasFreightsBooking;
use App\Models\NasFreights\NasFreightsExportMoneyReceipt;
use App\Models\NasFreights\NasFreightsFreightBooking;
use App\Models\NasFreights\NasFreightsFreightBookingExpense;
use App\Models\NasFreights\NasFreightsFreightExportBooking;
use App\Models\NasFreights\NasFreightsFreightExportBookingBill;
use App\Models\NasFreights\NasFreightsFreightExportBookingExpense;
use App\Models\NasFreights\NasFreightsFreightImportBookingBill;
use App\Models\NasFreights\NasFreightsImportMoneyReceipt;
use App\Models\NasFreights\NasFreightsSupplierBill;
use App\Models\NasFreights\NasFreightsSupplierPayment;
use App\Models\NasFreights\NasFreightsTransportMoneyReceipt;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Header totals of the NAS Freights lists. */
class ListTotalsTest extends TestCase
{
    private const BRANCH = 1;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createSchema();

        $user = User::create(['name' => 'boss', 'username' => 'boss', 'email' => 'boss@example.com', 'password' => 'secret']);
        $user->forceFill(['is_super' => true])->save();

        $this->actingAs($user)->withSession([
            'active_company_id'        => 2,
            'active_company_slug'      => 'nas-freights',
            'active_company_name'      => 'NAS Freights',
            'active_company_type'      => 'freight',
            'nas_freights_branch_id'   => self::BRANCH,
            'nas_freights_branch_name' => 'Corporate',
            'nas_freights_branch_code' => 'COR',
        ]);
    }

    /** Each NAS Freights table gets the columns its model may fill (the full migration chain is MySQL-only). */
    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->nullable();
            $table->string('email')->nullable();
            $table->string('password');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_super')->default(false);
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->unsignedBigInteger('role_id')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        $columns = ['employees' => ['name'], 'companies' => ['name', 'slug', 'address', 'phone']];

        foreach (glob(app_path('Models/NasFreights/*.php')) as $file) {
            $class = 'App\\Models\\NasFreights\\'.basename($file, '.php');
            /** @var Model $model */
            $model = new $class;
            $columns[$model->getTable()] = array_unique([...($columns[$model->getTable()] ?? []), ...$model->getFillable()]);
        }

        foreach ($columns as $name => $fillable) {
            Schema::create($name, function (Blueprint $table) use ($fillable) {
                $table->id();
                foreach (array_diff($fillable, ['id', 'created_at', 'updated_at']) as $column) {
                    str_ends_with($column, '_id') ? $table->unsignedBigInteger($column)->nullable() : $table->string($column)->nullable();
                }
                $table->timestamps();
            });
        }

        // Money receipts keep the collected amounts, so they are not fillable.
        foreach (['nas_freights_freight_import_booking_bills', 'nas_freights_freight_export_booking_bills'] as $bills) {
            Schema::table($bills, function (Blueprint $table) {
                foreach (['received_amount', 'received_ait', 'received_vat', 'settled_amount', 'excess_amount'] as $column) {
                    $table->decimal($column, 15, 2)->default(0);
                }
            });
        }
    }

    /**
     * @param  class-string<Model>  $model
     * @param  array<string, mixed>  $attributes
     */
    private function row(string $model, array $attributes): Model
    {
        $row = (new $model)->forceFill($attributes + ['branch_id' => self::BRANCH]);
        $row->save();

        return $row;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function listOf(string $route, array $params = []): TestResponse
    {
        $this->app->forgetInstance('datatables.request');

        return $this->getJson(route($route, $params + ['draw' => 1, 'start' => 0, 'length' => 1]), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
    }

    /**
     * @param  list<float>  $itemAmounts
     * @param  array<string, mixed>  $attributes
     */
    private function booking(array $itemAmounts, array $attributes = []): void
    {
        $booking = NasFreightsBooking::create($attributes + [
            'job_no'     => sprintf('JOB-%04d', ++$this->sequence), 'branch_id' => self::BRANCH, 'job_date' => '2026-12-05',
            'ait_amount' => 10, 'tds_amount' => 20, 'vat_amount' => 30, 'total_amount' => 1000, 'discount' => 5, 'forfeited_amount' => 1,
        ]);

        foreach ($itemAmounts as $amount) {
            $booking->items()->create(['amount' => $amount]);
        }
    }

    public function test_the_booking_list_totals_every_amount_of_the_filtered_bookings(): void
    {
        $this->booking([400, 600]);
        $this->booking([250]);
        $this->booking([], ['job_date' => '2026-11-01']);
        $this->booking([999], ['branch_id' => self::BRANCH + 1]);

        $this->assertSame(
            ['item_amount' => '1,250.00', 'ait_amount' => '30.00', 'tds_amount' => '60.00', 'vat_amount' => '90.00', 'total_amount' => '3,000.00', 'discount' => '15.00', 'forfeited_amount' => '3.00'],
            $this->listOf('nas-freights.bookings.index')->json('totals'),
        );
        $this->assertSame('2,000.00', $this->listOf('nas-freights.bookings.index', ['from_date' => '2026-12-01'])->json('totals.total_amount'));

        $columns = [['data' => 'job_no', 'name' => 'job_no', 'searchable' => 'true', 'search' => ['value' => 'JOB-0001']]];
        $this->assertSame('1,000.00', $this->listOf('nas-freights.bookings.index', ['columns' => $columns])->json('totals.item_amount'));
    }

    public function test_the_supplier_bill_list_totals_the_amount_of_the_filtered_bills(): void
    {
        foreach ([[1500.5, self::BRANCH, '2026-12-05'], [500, self::BRANCH, '2026-11-01'], [900, self::BRANCH + 1, '2026-12-05']] as [$total, $branch, $date]) {
            NasFreightsSupplierBill::create(['pay_order_no' => 'SPO-'.++$this->sequence, 'branch_id' => $branch, 'bill_date' => $date, 'total_amount' => $total, 'status' => 'Approved']);
        }

        $this->assertSame(['total_amount' => '2,000.50'], $this->listOf('nas-freights.supplier-bills.index')->json('totals'));
        $this->assertSame('1,500.50', $this->listOf('nas-freights.supplier-bills.index', ['from_date' => '2026-12-01'])->json('totals.total_amount'));
    }

    public function test_the_one_currency_receipt_and_payment_lists_total_the_amount_column(): void
    {
        $lists = [
            'transport-money-receipts' => [NasFreightsTransportMoneyReceipt::class, 'receipt_date', 'total_amount'],
            'supplier-payments'        => [NasFreightsSupplierPayment::class, 'payment_date', 'amount_paid'],
        ];

        foreach ($lists as $list => [$model, $date, $amount]) {
            $route = "nas-freights.{$list}.index";
            $this->assertSame([$amount => '0.00'], $this->listOf($route)->json('totals'), $list);

            $this->row($model, [$date => '2026-12-05', $amount => 1500.5]);
            $this->row($model, [$date => '2026-11-01', $amount => 500]);
            $this->row($model, [$date => '2026-12-05', $amount => 900, 'branch_id' => self::BRANCH + 1]);

            $this->assertSame([$amount => '2,000.50'], $this->listOf($route)->json('totals'), $list);
            $this->assertSame('1,500.50', $this->listOf($route, ['from_date' => '2026-12-01'])->json("totals.{$amount}"), $list);
        }
    }

    public function test_the_currency_receipt_lists_total_each_currency_on_its_own_line(): void
    {
        foreach (['import-money-receipts' => NasFreightsImportMoneyReceipt::class, 'export-money-receipts' => NasFreightsExportMoneyReceipt::class] as $list => $model) {
            $route = "nas-freights.{$list}.index";
            $receipt = fn (string $currency, float $amount, array $attributes = []) => $this->row($model, $attributes + [
                'receipt_date' => '2026-12-05', 'currency' => $currency, 'total_amount' => $amount,
            ] + ($model === NasFreightsExportMoneyReceipt::class ? ['party_type' => 'customer'] : []));

            $this->assertSame('0.00', $this->listOf($route)->json('totals.total_amount'), $list);

            $receipt('BDT', 100);
            $receipt('BDT', 200);
            $receipt('BDT', 900, ['branch_id' => self::BRANCH + 1]);
            $this->assertSame('300.00', $this->listOf($route)->json('totals.total_amount'), $list);

            // One row a page: the page limit must not drop a currency.
            $receipt('USD', 50, ['receipt_date' => '2026-11-01']);
            $this->assertSame("BDT 300.00\nUSD 50.00", $this->listOf($route)->json('totals.total_amount'), $list);
            $this->assertSame('USD 50.00', $this->listOf($route, ['to_date' => '2026-11-30'])->json('totals.total_amount'), $list);
        }
    }

    public function test_the_freight_bill_lists_total_the_amount_columns(): void
    {
        $lists = [
            'freight-import-booking-bills' => [NasFreightsFreightImportBookingBill::class, 'freight_booking_id'],
            'freight-export-booking-bills' => [NasFreightsFreightExportBookingBill::class, 'export_booking_id'],
        ];

        foreach ($lists as $list => [$model, $booking]) {
            $route = "nas-freights.{$list}.index";
            $bill = fn (array $attributes) => $this->row($model, $attributes + [
                'bill_no' => 'B-'.++$this->sequence, $booking => 1, 'bill_date' => '2026-12-05', 'currency' => 'BDT', 'vat_amount' => 0,
            ]);

            // A BDT bill counts as it is, whatever rate it holds. A USD bill counts at its rate.
            $bill(['total_amount' => 1000, 'total_bdt_amount' => 1000, 'exchange_rate' => 110, 'vat_amount' => 150, 'received_amount' => 400, 'received_ait' => 50]);
            $bill(['total_amount' => 100, 'total_bdt_amount' => 11000, 'exchange_rate' => 110, 'currency' => 'USD', 'received_amount' => 20, 'bill_date' => '2026-11-01']);
            // Nothing collected: the stored BDT amounts count, not the amount times the rate.
            $bill(['total_amount' => 10, 'total_bdt_amount' => 1000.01, 'vat_amount' => 1, 'vat_amount_bdt' => 100.01, 'exchange_rate' => 100, 'currency' => 'USD', 'bill_date' => '2026-11-01']);
            $bill(['total_amount' => 999, 'total_bdt_amount' => 999, 'branch_id' => self::BRANCH + 1]);

            $this->assertEquals(
                ['total_amount' => '13,000.01', 'total_bdt_amount' => '13,000.01', 'received_amount' => '2,600.00', 'balance' => '10,600.02'],
                $this->listOf($route)->json('totals'),
                $list,
            );
            $this->assertEquals(
                ['total_amount' => '1,000.00', 'total_bdt_amount' => '1,000.00', 'received_amount' => '400.00', 'balance' => '700.00'],
                $this->listOf($route, ['from_date' => '2026-12-01'])->json('totals'),
                $list,
            );
        }
    }

    public function test_the_export_booking_list_totals_billed_transport_and_expense_amounts(): void
    {
        $booking = fn (array $attributes) => $this->row(NasFreightsFreightExportBooking::class, $attributes + [
            'export_booking_no' => 'EXP-'.++$this->sequence, 'booking_date' => '2026-12-05', 'status' => 'Confirmed',
        ]);
        $current = $booking(['transport_amount' => 500]);
        $old = $booking(['transport_amount' => 250, 'booking_date' => '2026-11-01']);
        $other = $booking(['transport_amount' => 999, 'branch_id' => self::BRANCH + 1]);

        foreach ([[$current, 1000, 150], [$current, 200, 0], [$other, 999, 0]] as [$billed, $total, $vat]) {
            $this->row(NasFreightsFreightExportBookingBill::class, ['export_booking_id' => $billed->id, 'total_bdt_amount' => $total, 'vat_amount_bdt' => $vat]);
        }

        // An import expense shares the table and can share the booking id.
        DB::table('nas_freights_freight_booking_expenses')->insert(['booking_type' => 'import', 'booking_id' => $current->id, 'total_expense_amount' => 5000]);

        // The cell of the current booking shows its first expense row only.
        foreach ([[$current, 300], [$current, 400], [$old, 100], [$other, 777]] as [$spentOn, $total]) {
            $this->row(NasFreightsFreightExportBookingExpense::class, ['booking_id' => $spentOn->id, 'total_expense_amount' => $total]);
        }

        $route = 'nas-freights.freight-export-bookings.index';
        $this->assertEquals(['bill_amount' => '1,350.00', 'transport_amount' => '750.00', 'expense_amount' => '400.00'], $this->listOf($route)->json('totals'));

        $filtered = $this->listOf($route, ['from_date' => '2026-12-01']);
        $this->assertEquals(['bill_amount' => '1,350.00', 'transport_amount' => '500.00', 'expense_amount' => '300.00'], $filtered->json('totals'));
        $this->assertSame('300.00', $filtered->json('data.0.expense_amount'));

        $this->assertEquals(['bill_amount' => '0.00', 'transport_amount' => '250.00', 'expense_amount' => '100.00'], $this->listOf($route, ['to_date' => '2026-11-30'])->json('totals'));
    }

    public function test_the_import_booking_list_totals_billed_and_expense_amounts(): void
    {
        $booking = fn (array $attributes = []) => $this->row(NasFreightsFreightBooking::class, $attributes + [
            'freight_booking_no' => 'FIB-'.++$this->sequence, 'booking_date' => '2026-12-05', 'status' => 'Confirmed',
        ]);
        $current = $booking();
        $old = $booking(['booking_date' => '2026-11-01']);
        $other = $booking(['branch_id' => self::BRANCH + 1]);

        foreach ([[$current, 1000, 150], [$current, 200, 0], [$old, 50, 0], [$other, 999, 0]] as [$billed, $total, $vat]) {
            $this->row(NasFreightsFreightImportBookingBill::class, ['freight_booking_id' => $billed->id, 'total_bdt_amount' => $total, 'vat_amount_bdt' => $vat]);
        }

        // Every import expense of a booking counts. An export expense can share the booking id and does not.
        foreach ([['import', $current, 300], ['import', $current, 400], ['export', $current, 5000], ['import', $old, 100], ['import', $other, 777]] as [$type, $spentOn, $total]) {
            DB::table((new NasFreightsFreightBookingExpense)->getTable())->insert(['booking_type' => $type, 'booking_id' => $spentOn->id, 'total_expense_amount' => $total]);
        }

        $route = 'nas-freights.freight-import-bookings.index';
        $this->assertEquals(['bill_amount' => '1,400.00', 'expense_amount' => '800.00'], $this->listOf($route)->json('totals'));
        $this->assertEquals(['bill_amount' => '1,350.00', 'expense_amount' => '700.00'], $this->listOf($route, ['from_date' => '2026-12-01'])->json('totals'));
    }

    public function test_every_list_shows_a_total_in_the_header_and_the_total_row(): void
    {
        $lists = [
            'bookings'                     => ['bookingsTable', 7],
            'supplier-bills'               => ['billsTable', 1],
            'transport-money-receipts'     => ['mrTable', 1],
            'supplier-payments'            => ['mrTable', 1],
            'import-money-receipts'        => ['mrTable', 1],
            'export-money-receipts'        => ['mrTable', 1],
            'freight-import-booking-bills' => ['billsTable', 4],
            'freight-export-booking-bills' => ['billsTable', 4],
            'freight-export-bookings'      => ['exportBookingsTable', 3],
            'freight-import-bookings'      => ['freightBookingsTable', 2],
        ];

        foreach ($lists as $list => [$id, $amounts]) {
            $route = "nas-freights.{$list}.index";
            $table = Str::betweenFirst($this->get(route($route))->assertOk()->getContent(), 'id="'.$id.'"', '</table>');
            [$titles, $searches] = array_slice(explode('<tr>', Str::before($table, '</thead>')), 1);
            $totalRow = Str::after($table, '<tfoot>');

            $columns = preg_match_all('/<th[\s>]/', $titles);
            preg_match_all('/colspan="(\d+)"/', $totalRow, $spans);

            $this->assertSame($columns, preg_match_all('/<th[\s>]/', $searches), $route);
            $this->assertSame($columns, array_sum($spans[1]) + substr_count($totalRow, 'data-total='), $route);
            $this->assertSame($amounts, substr_count($titles, 'class="head-total"'), $route);
        }
    }
}
