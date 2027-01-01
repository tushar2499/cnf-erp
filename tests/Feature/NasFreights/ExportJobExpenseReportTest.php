<?php

namespace Tests\Feature\NasFreights;

use App\Http\Middleware\EnsureBranchSelected;
use App\Http\Middleware\EnsureCompanyAccess;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ExportJobExpenseReportTest extends TestCase
{
    private const ROUTE = 'nas-freights.reports.export-job-expense';

    private const ALL_DATES = ['from_date' => '2026-01-01'];

    private const COLUMNS = [
        'DT_RowIndex', 'branch_name', 'job_no', 'party_name', 'expense_date',
        'expense_by', 'expense_category', 'expense_head', 'receiptable_badge', 'expense_amount',
    ];

    private int $expenses = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createCompaniesTable();
        $this->createSchema();
        $this->seedRows();

        (require database_path('migrations/2026_12_31_122818_create_nas_freights_export_job_expense_view.php'))->up();

        $this->actingAs($this->user(super: true))->withSession([
            'active_company_id'        => 2,
            'active_company_slug'      => 'nas-freights',
            'active_company_name'      => 'NAS Freights',
            'active_company_type'      => 'freight',
            'nas_freights_branch_id'   => 1,
            'nas_freights_branch_name' => 'Dhaka',
            'nas_freights_branch_code' => 'DHK',
        ]);
    }

    public function test_a_user_without_the_permission_is_refused(): void
    {
        $this->withoutMiddleware([EnsureCompanyAccess::class, EnsureBranchSelected::class])->actingAs($this->user(super: false));

        foreach (['', '.print', '.search-jobs'] as $page) {
            $this->get(route(self::ROUTE.$page, self::ALL_DATES))->assertForbidden();
        }
    }

    public function test_the_expense_number_is_not_a_column(): void
    {
        $this->get(route(self::ROUTE))->assertOk()->assertDontSee('Expense No');
        $this->get(route(self::ROUTE.'.print', self::ALL_DATES))->assertOk()->assertDontSee('Expense No')->assertDontSee('FBE000001');
    }

    public function test_no_rows_load_before_a_filter(): void
    {
        $this->get(route(self::ROUTE))->assertOk()->assertSee('Select filters above and click Filter.');

        $this->report([])->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('total_expense', '0.00');
        $this->get(route(self::ROUTE.'.print'))->assertOk()->assertSee('No expense records found.');
    }

    public function test_it_lists_the_export_expense_lines_of_the_active_branch(): void
    {
        $response = $this->report(self::ALL_DATES)->assertOk();

        $this->assertSame(['FBE000001', 'FBE000001', 'FBE000002', 'FBE000003'], $this->expenseNumbers($response));
        $response->assertJsonPath('total_expense', '17,500.00')
            ->assertJsonPath('total_rows', 4)
            ->assertJsonPath('total_jobs', 3)
            ->assertJsonPath('data.0.job_no', 'NF_EXDHK-2026-800001')
            ->assertJsonPath('data.0.branch_name', 'Dhaka')
            ->assertJsonPath('data.0.party_name', 'Square  Textiles')
            ->assertJsonPath('data.0.expense_date', '05 Nov 2026')
            ->assertJsonPath('data.0.expense_by', 'Freight Officer')
            ->assertJsonPath('data.0.expense_category', 'Port')
            ->assertJsonPath('data.0.expense_head', 'Trucking')
            ->assertJsonPath('data.0.expense_amount', '1,000.00')
            ->assertJsonPath('data.1.expense_category', '—');
    }

    public function test_a_deleted_job_shows_the_number_saved_on_the_expense(): void
    {
        $this->report(['job_no' => 'OLD-77'])
            ->assertJsonPath('data.0.job_no', 'OLD-77')
            ->assertJsonPath('data.0.party_name', '—')
            ->assertJsonPath('total_expense', '10,000.00');
    }

    public function test_the_date_and_job_filters_narrow_the_rows(): void
    {
        $this->report(['from_date' => '2026-11-20', 'to_date' => '2026-11-25'])
            ->assertJsonPath('total_rows', 2)
            ->assertJsonPath('total_expense', '15,000.00');

        // A contains match, so the partial job comes with its parent.
        $response = $this->report(['job_no' => 'NF_EXDHK-2026-800001']);

        $this->assertSame(['FBE000001', 'FBE000001', 'FBE000002'], $this->expenseNumbers($response));
    }

    public function test_column_searches_and_the_search_box_change_the_rows_and_the_totals(): void
    {
        $this->report(self::ALL_DATES, ['party_name' => 'Square Textiles'])
            ->assertJsonPath('total_rows', 3)
            ->assertJsonPath('recordsFiltered', 3)
            ->assertJsonPath('recordsTotal', 4)
            ->assertJsonPath('total_expense', '7,500.00');

        $this->report(self::ALL_DATES, ['receiptable_badge' => 'Yes'])->assertJsonPath('total_expense', '1,000.00');

        // The date as the table shows it, and as it is saved.
        $this->report(self::ALL_DATES, ['expense_date' => '21 nov'])->assertJsonPath('total_expense', '5,000.00');
        $this->report(self::ALL_DATES, ['expense_date' => '2026-11-21'])->assertJsonPath('total_expense', '5,000.00');

        $this->report(self::ALL_DATES, search: '05 Nov 2026')->assertJsonPath('total_rows', 1)->assertJsonPath('total_expense', '1,000.00');
        $this->report(self::ALL_DATES, search: 'Trucking')->assertJsonPath('total_rows', 3)->assertJsonPath('recordsFiltered', 3);
    }

    public function test_the_totals_cover_every_page(): void
    {
        $this->report(self::ALL_DATES, length: 1)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('total_rows', 4)
            ->assertJsonPath('total_expense', '17,500.00');

        $this->report(self::ALL_DATES, length: -1)->assertJsonCount(4, 'data');
    }

    public function test_the_print_shows_the_rows_and_total_of_the_searched_table(): void
    {
        $this->get(route(self::ROUTE.'.print', self::ALL_DATES + [
            'columns' => [['name' => 'party_name', 'search' => ['value' => 'Square Textiles']]],
        ]))
            ->assertOk()
            ->assertSee('Party Name: Square Textiles')
            ->assertSee('NF_EXDHK-2026-800001_PJ')
            ->assertSee('Total 7,500.00')
            ->assertDontSee('OLD-77');
    }

    public function test_the_job_search_finds_export_jobs_of_the_active_branch(): void
    {
        $numbers = fn (string $typed) => $this->getJson(route(self::ROUTE.'.search-jobs', ['q' => $typed]))
            ->assertOk()->collect()->pluck('id')->sort()->values()->all();

        $this->assertSame(['NF_EXDHK-2026-800001', 'NF_EXDHK-2026-800001_PJ'], $numbers('800001'));
        $this->assertSame(['NF_EXDHK-2026-800001', 'NF_EXDHK-2026-800001_PJ'], $numbers('Square Textiles'));
        $this->assertSame([], $numbers('CTG'));
    }

    /**
     * @param  array<string, string>  $filters
     * @param  array<string, string>  $searches  what is typed under a column heading
     */
    private function report(array $filters, array $searches = [], string $search = '', int $length = 100): TestResponse
    {
        $columns = array_map(fn (string $name) => ['data' => $name, 'name' => $name, 'search' => ['value' => $searches[$name] ?? '']], self::COLUMNS);

        return $this->get(route(self::ROUTE, $filters + [
            'draw'    => 1,
            'start'   => 0,
            'length'  => $length,
            'columns' => $columns,
            'search'  => ['value' => $search],
            'order'   => [['column' => 2, 'dir' => 'asc'], ['column' => 4, 'dir' => 'asc']],
        ]), ['X-Requested-With' => 'XMLHttpRequest']);
    }

    /**
     * @return array<int, string>
     */
    private function expenseNumbers(TestResponse $response): array
    {
        return $response->collect('data')->pluck('expense_no')->sort()->values()->all();
    }

    private function user(bool $super): User
    {
        return (new User)->forceFill(['id' => 1, 'name' => 'Clerk', 'is_super' => $super, 'is_active' => true]);
    }

    private function createSchema(): void
    {
        $tables = [
            'nas_freights_branches'                      => ['name'],
            'nas_freights_customers'                     => ['name'],
            'nas_freights_employees'                     => ['name'],
            'employees'                                  => ['name'],
            'nas_freights_expense_categories'            => ['name'],
            'nas_freights_expense_heads'                 => ['name', 'expense_category_id'],
            'nas_freights_freight_export_bookings'       => ['export_booking_no', 'branch_id', 'customer_id'],
            'nas_freights_freight_booking_expenses'      => ['expense_no', 'booking_type', 'booking_id', 'booking_no', 'employee_id', 'branch_id'],
            'nas_freights_freight_booking_expense_items' => ['freight_booking_expense_id', 'expense_head_id', 'receiptable', 'expense_amount', 'expense_date'],
        ];

        foreach ($tables as $name => $columns) {
            Schema::create($name, function (Blueprint $table) use ($columns) {
                $table->id();
                foreach ($columns as $column) {
                    match (true) {
                        str_ends_with($column, '_id')     => $table->unsignedBigInteger($column)->nullable(),
                        str_ends_with($column, '_amount') => $table->decimal($column, 15, 2)->default(0),
                        default                           => $table->string($column)->nullable(),
                    };
                }
                $table->timestamps();
            });
        }
    }

    private function seedRows(): void
    {
        DB::table('nas_freights_branches')->insert([['id' => 1, 'name' => 'Dhaka'], ['id' => 2, 'name' => 'Chattogram']]);
        DB::table('nas_freights_customers')->insert(['id' => 1, 'name' => 'Square  Textiles']);
        // The same id in both employee tables: the report must take the NAS Freights one.
        DB::table('nas_freights_employees')->insert(['id' => 5, 'name' => 'Freight Officer']);
        DB::table('employees')->insert(['id' => 5, 'name' => 'Central Person']);
        DB::table('nas_freights_expense_categories')->insert(['id' => 1, 'name' => 'Port']);
        DB::table('nas_freights_expense_heads')->insert([
            ['id' => 1, 'name' => 'Trucking', 'expense_category_id' => 1],
            ['id' => 2, 'name' => 'Stamp', 'expense_category_id' => null],
        ]);
        DB::table('nas_freights_freight_export_bookings')->insert([
            ['id' => 1, 'export_booking_no' => 'NF_EXDHK-2026-800001', 'branch_id' => 1, 'customer_id' => 1],
            ['id' => 2, 'export_booking_no' => 'NF_EXDHK-2026-800001_PJ', 'branch_id' => 1, 'customer_id' => 1],
            ['id' => 3, 'export_booking_no' => 'NF_EXCTG-2026-800001', 'branch_id' => 2, 'customer_id' => 1],
        ]);

        $this->expense(bookingId: 1, lines: [[1, 'Yes', 1000, '2026-11-05'], [2, 'No', 1500, '2026-11-10']]);
        $this->expense(bookingId: 2, lines: [[1, 'No', 5000, '2026-11-21']]);
        // Its job was deleted.
        $this->expense(bookingId: 99, lines: [[1, 'No', 10000, '2026-11-25']], savedNo: 'OLD-77');
        $this->expense(bookingId: 3, lines: [[1, 'No', 700, '2026-11-21']], branchId: 2);
        // Import expenses share the tables.
        $this->expense(bookingId: 1, lines: [[1, 'No', 900, '2026-11-21']], type: 'import');
    }

    /**
     * @param  list<array{0: int, 1: string, 2: int, 3: string}>  $lines  head, receiptable, amount, date
     */
    private function expense(int $bookingId, array $lines, int $branchId = 1, string $type = 'export', string $savedNo = 'SAVED'): void
    {
        $id = DB::table('nas_freights_freight_booking_expenses')->insertGetId([
            'expense_no'   => sprintf('FBE%06d', ++$this->expenses),
            'booking_type' => $type,
            'booking_id'   => $bookingId,
            'booking_no'   => $savedNo,
            'employee_id'  => 5,
            'branch_id'    => $branchId,
        ]);

        foreach ($lines as [$head, $receiptable, $amount, $date]) {
            DB::table('nas_freights_freight_booking_expense_items')->insert([
                'freight_booking_expense_id' => $id,
                'expense_head_id'            => $head,
                'receiptable'                => $receiptable,
                'expense_amount'             => $amount,
                'expense_date'               => $date,
            ]);
        }
    }
}
