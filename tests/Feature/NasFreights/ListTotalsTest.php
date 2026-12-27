<?php

namespace Tests\Feature\NasFreights;

use App\Models\NasFreights\NasFreightsBooking;
use App\Models\NasFreights\NasFreightsSupplierBill;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Header totals of the transport booking and supplier bill lists. */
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

    public function test_both_lists_show_a_total_in_the_header_and_the_total_row(): void
    {
        foreach (['nas-freights.bookings.index' => ['bookingsTable', 7], 'nas-freights.supplier-bills.index' => ['billsTable', 1]] as $route => [$id, $amounts]) {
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
