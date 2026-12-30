<?php

namespace Tests\Feature\ActivityLog;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;

/**
 * The imports without a working test of their own. The other imports assert their log entry in their own tests.
 * Not covered: the Dhaka job expense import, which converts the file with /usr/bin/python3.
 */
class ImportActivityLogTest extends ActivityLogTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->schema();

        foreach ([1 => 'chevron-lines', 2 => 'nas-freights', 3 => 'nas-trading'] as $id => $slug) {
            DB::table('companies')->insert(['id' => $id, 'name' => $slug, 'slug' => $slug, 'is_active' => 1]);
        }

        $this->admin = $this->user('boss', super: true);
        $this->actingAs($this->admin);
    }

    /**
     * One table per model with the columns it may fill, plus the pivot tables.
     */
    private function schema(): void
    {
        $columns = [];

        foreach (['', 'Chevron/', 'NasFreights/', 'NasTrading/'] as $folder) {
            foreach (glob(app_path("Models/{$folder}*.php")) as $file) {
                $class = 'App\\Models\\'.str_replace('/', '\\', $folder).basename($file, '.php');
                /** @var Model $model */
                $model = new $class;
                $columns[$model->getTable()] = array_unique([...($columns[$model->getTable()] ?? []), ...$model->getFillable()]);
            }
        }

        $columns['chevron_expense_head_employees'] = ['expense_head_id', 'employee_id'];

        // The base TestCase builds chevron_job_number_changes and the money refund tables already.
        foreach (array_diff_key($columns, ['users' => 1, 'chevron_job_number_changes' => 1, 'chevron_money_refunds' => 1, 'chevron_money_refund_items' => 1]) as $name => $fillable) {
            Schema::create($name, function (Blueprint $table) use ($name, $fillable) {
                $table->id();
                foreach (array_diff($fillable, ['id', 'created_at', 'updated_at']) as $column) {
                    str_ends_with($column, '_id') ? $table->unsignedBigInteger($column)->nullable() : $table->string($column)->nullable();
                }
                if ($name !== 'chevron_expense_head_employees') {
                    $table->timestamps();
                }
            });
        }
    }

    private function onCompanyPage(string $slug, int $companyId, string $branchKey): static
    {
        return $this->withSession([
            'active_company_id'   => $companyId,
            'active_company_slug' => $slug,
            $branchKey            => 1,
        ]);
    }

    /**
     * @param  list<list<list<mixed>>>  $sheets  rows per sheet
     */
    private function xlsx(array $sheets, string $name = 'import.xlsx'): UploadedFile
    {
        $spreadsheet = new Spreadsheet;

        foreach ($sheets as $index => $rows) {
            $sheet = $index === 0 ? $spreadsheet->getActiveSheet() : $spreadsheet->createSheet();
            $sheet->fromArray($rows, null, 'A1');
        }

        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return new UploadedFile($path, $name, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function assertImport(string $module, string $what, ?int $companyId): Activity
    {
        $activity = $this->lastActivity();

        $this->assertSame([$module, 'IMPORT', "Imported: {$what}"], [$activity->log_name, $activity->event, $activity->description]);
        $this->assertSame($companyId, $activity->company_id === null ? null : (int) $activity->company_id);
        $this->assertTrue($activity->causer->is($this->admin));
        $this->assertSame(1, Activity::where('event', 'IMPORT')->count(), 'One entry per run, never one per row.');

        return $activity;
    }

    public function test_chevron_customers_from_confirmed_rows(): void
    {
        $this->postJson('/api/chevron/customers/import', ['rows' => [['name' => 'ABC'], ['name' => 'XYZ']]])->assertOk();

        $this->assertSame(2, $this->assertImport('chevron_customer', 'customers', 1)->properties['attributes']['inserted']);
    }

    public function test_chevron_jobs_from_confirmed_rows(): void
    {
        $this->postJson('/api/chevron/jobs/import', ['rows' => [['job_no' => 'JOB-1'], ['job_no' => 'JOB-2']]])->assertOk();

        $this->assertSame(2, $this->assertImport('chevron_job', 'jobs', 1)->properties['attributes']['inserted']);
    }

    public function test_chevron_job_expenses(): void
    {
        $rows = [
            ['Sl', 'Job No', 'Importer', 'Date', 'Employee', 'Category', 'Head', 'Receiptable', 'Amount'],
            [1, 'CF_IMCTG-2026-000001', 'ABC Co', '2026-11-29', 'Rahim', 'Port', 'Wharf', 'YES', 100],
        ];

        $this->postJson('/api/chevron/job-expenses/import', ['file' => $this->xlsx([$rows])])->assertOk();

        $activity = $this->assertImport('chevron_job_expense', 'job expenses', 1);
        $this->assertSame(1, $activity->properties['attributes']['inserted_expenses']);
        $this->assertSame('import.xlsx', $activity->properties['attributes']['file']);
    }

    public function test_chittagong_job_expenses(): void
    {
        $rows = [
            ['Sl', 'Job No', 'Importer', 'Date', 'Employee', 'Category', 'Head', 'Receiptable', 'Amount'],
            [1, 'CF_IMCTG-2026-000001', 'ABC Co', '2026-11-29', 'Rahim', 'Port', 'Wharf', 'YES', 100],
        ];

        $this->postJson('/api/chevron/job-expenses/ctg/import', ['file' => $this->xlsx([$rows, [['Expense Head'], ['Cartage']]])])->assertOk();

        $this->assertSame(1, $this->assertImport('chevron_job_expense', 'job expenses (Chittagong)', 1)->properties['attributes']['inserted_expenses']);
    }

    public function test_employee_import_records_what_it_removed_and_what_it_imported(): void
    {
        DB::table('employees')->insert(['name' => 'Old one']);
        DB::table('designations')->insert(['name' => 'Old title']);

        $file = $this->xlsx([[['Company', 'Emp. ID', 'Name', 'Designation', 'J. Date'], ['Chevron', 'CL001', 'Mr. New', 'Officer', '1/Dec/2025']]]);

        $this->postJson('/api/admin/employees/import', ['file' => $file])->assertOk();

        $removed = Activity::where('event', 'DELETE')->firstOrFail();
        $this->assertSame('Removed existing records before import: employees and designations', $removed->description);
        $this->assertSame(['employees' => 1, 'designations' => 1, 'branch_access' => 0], $removed->properties['old']);
        $this->assertSame(1, $this->assertImport('employee', 'employees and designations', null)->properties['attributes']['inserted']['employees']);
    }

    public function test_admin_chevron_employee_import(): void
    {
        // The route still validates the fields of the single-employee form, so a rows-only upload is refused.
        $formFields = [
            'employee_prefix' => 'EMP-', 'name' => 'x', 'joining_date' => '2026-11-29', 'type' => 'team_leader',
            'designation_id'  => DB::table('designations')->insertGetId(['name' => 'Officer']),
        ];

        $this->postJson(route('admin.employees.import'), $formFields + ['rows' => [['name' => 'Rafiq', 'employee_id' => 'EMP-1']]])->assertOk();

        $this->assertSame(1, $this->assertImport('chevron_employee', 'employees', 1)->properties['attributes']['inserted']);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function chevronWebImports(): array
    {
        return [
            'categories' => ['chevron.settings.expense-categories.import', 'chevron_expense_category', 'expense categories'],
            'heads'      => ['chevron.settings.expense-heads.import', 'chevron_expense_head', 'expense heads'],
        ];
    }

    #[DataProvider('chevronWebImports')]
    public function test_chevron_expense_master_imports(string $route, string $module, string $what): void
    {
        $categoryId = DB::table('chevron_expense_categories')->insertGetId(['name' => 'General', 'is_bill' => 1, 'is_job' => 1]);

        $this->onCompanyPage('chevron-lines', 1, 'active_branch_id')
            ->postJson(route($route), ['rows' => [['name' => 'First', 'expense_category_id' => $categoryId], ['name' => 'Second', 'expense_category_id' => $categoryId]]])
            ->assertOk();

        $this->assertSame(2, $this->assertImport($module, $what, 1)->properties['attributes']['inserted']);
    }

    /**
     * @return array<string, array{string, string, string, string}>
     */
    public static function freightWebImports(): array
    {
        return [
            'booking updates'       => ['booking-updates', 'nas_freights_booking', 'booking updates', 'updated'],
            'bookings'              => ['bookings', 'nas_freights_booking', 'bookings', 'imported'],
            'customer bills'        => ['customer-bills', 'nas_freights_customer_bill', 'customer bills', 'imported'],
            'customer bill summary' => ['customer-bill-summary', 'nas_freights_customer_bill', 'customer bill summary', 'imported'],
            'supplier payments'     => ['supplier-payments', 'nas_freights_supplier_payment', 'supplier payments', 'imported'],
            'vehicles'              => ['vehicles', 'nas_freights_vehicle', 'vehicles', 'imported'],
        ];
    }

    #[DataProvider('freightWebImports')]
    public function test_nas_freights_web_imports(string $route, string $module, string $what, string $countKey): void
    {
        Storage::fake();
        // A sheet with a heading row only: the run changes nothing but is still the user's action.
        Storage::put('imports/test.xlsx', file_get_contents($this->xlsx([[['Heading']]])->getPathname()));

        $this->onCompanyPage('nas-freights', 2, 'nas_freights_branch_id')
            ->post(route("nas-freights.import.{$route}.import"), ['file_path' => 'imports/test.xlsx'])
            ->assertSessionHas('success');

        $this->assertSame(0, $this->assertImport($module, $what, 2)->properties['attributes'][$countKey]);
    }

    public function test_nas_trading_employee_and_expense_head_import(): void
    {
        $this->onCompanyPage('nas-trading', 3, 'nas_trading_branch_id')
            ->postJson(route('nas-trading.import.chevron'))
            ->assertOk();

        $activity = $this->assertImport('nas_trading_employee', 'employees and expense heads', 3);
        $this->assertGreaterThan(0, $activity->properties['attributes']['employees']);
        $this->assertGreaterThan(0, $activity->properties['attributes']['expense_heads']);
    }
}
