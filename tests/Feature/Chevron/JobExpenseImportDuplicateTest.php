<?php

namespace Tests\Feature\Chevron;

use App\Http\Controllers\Api\Chevron\CtgJobExpenseImportController;
use App\Http\Controllers\Api\Chevron\DhkJobExpenseImportController;
use App\Http\Controllers\Api\Chevron\JobExpenseImportController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use Tests\TestCase;

/**
 * The imports tell that an expense is already there by job number + date + employee. The job number is read from the
 * expense's job (context/plans/044), so a file run again still adds nothing.
 */
class JobExpenseImportDuplicateTest extends TestCase
{
    private const TABLES = [
        'activity_log', 'companies', 'chevron_customers', 'chevron_expense_categories', 'chevron_expense_heads', 'chevron_employees',
        'employees', 'chevron_expense_head_employees', 'chevron_jobs', 'chevron_job_expenses', 'chevron_job_expense_items',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createActivityLogTable();
        $this->createSchema();
    }

    protected function tearDown(): void
    {
        foreach (self::TABLES as $name) {
            Schema::dropIfExists($name);
        }

        parent::tearDown();
    }

    /**
     * @return array<string, array{class-string}>
     */
    public static function importers(): array
    {
        return [
            'first import' => [JobExpenseImportController::class],
            'Chattogram'   => [CtgJobExpenseImportController::class],
            'Dhaka'        => [DhkJobExpenseImportController::class],
        ];
    }

    #[Test]
    #[DataProvider('importers')]
    public function an_expense_already_saved_is_known_by_the_number_of_its_job(string $controller): void
    {
        $jobId = DB::table('chevron_jobs')->insertGetId(['job_no' => ' CF_IMDK-2026-000001 ']);
        DB::table('chevron_job_expenses')->insert(['branch_id' => 5, 'job_id' => $jobId, 'employee_id' => 9, 'date' => '2026-04-01']);

        $lookups = (new ReflectionMethod($controller, 'buildLookups'))->invoke(app($controller));

        $this->assertSame(['cf_imdk-2026-000001|2026-04-01|9' => true], $lookups['existingExpenses']);
    }

    /**
     * The Dhaka import has its own run-twice test (DhkJobExpenseImportTest).
     *
     * @return array<string, array{string, string}>
     */
    public static function uploads(): array
    {
        return [
            'first import' => ['/api/chevron/job-expenses/import', 'skipped'],
            'Chattogram'   => ['/api/chevron/job-expenses/ctg/import', 'skipped_expenses'],
        ];
    }

    #[Test]
    #[DataProvider('uploads')]
    public function the_same_file_run_twice_adds_nothing_the_second_time(string $url, string $skippedKey): void
    {
        $this->postJson($url, ['file' => $this->file()])
            ->assertOk()
            ->assertJsonPath('inserted_expenses', 2)
            ->assertJsonPath($skippedKey, 0);

        $this->postJson($url, ['file' => $this->file()])
            ->assertOk()
            ->assertJsonPath('inserted_expenses', 0)
            ->assertJsonPath($skippedKey, 2);

        $this->assertSame(2, DB::table('chevron_job_expenses')->count());
        $this->assertSame(1, DB::table('chevron_jobs')->count());
    }

    /**
     * Two employees' expenses of one job. Both imports read the same columns; the Chattogram one also wants a
     * second sheet of head names.
     */
    private function file(): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([
            ['SL', 'Job No', 'Importer', 'Date', 'Employee', 'Category', 'Head', 'Receiptable', 'Amount'],
            ['1', 'CF_IMCTG-2026-000001', 'RENATA PLC.', '2026-04-19', 'Liton Sen', 'DELIVERY', 'SEAL', 'NO', 40],
            ['2', 'CF_IMCTG-2026-000001', 'RENATA PLC.', '2026-04-19', 'Nurul Huda', 'DELIVERY', 'PHOTOCOPY', 'YES', 30],
        ], null, 'A1');
        $spreadsheet->createSheet()->fromArray([['EXP HEAD'], ['SEAL']], null, 'A1');

        $path = tempnam(sys_get_temp_dir(), 'exp').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return new UploadedFile($path, 'expenses.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function createSchema(): void
    {
        $table = function (string $name, array $columns): void {
            Schema::create($name, function (Blueprint $table) use ($columns) {
                $table->id();
                foreach ($columns as $column) {
                    $table->string($column)->nullable();
                }
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        };

        // Empty: the import log and the customer's ledgers look the company up.
        $table('companies', ['slug', 'name']);
        $table('chevron_customers', ['id_prefix', 'customer_id', 'code', 'prefix', 'name', 'status']);
        $table('chevron_expense_categories', ['name', 'is_bill', 'is_job', 'is_active']);
        $table('chevron_expense_heads', ['name', 'expense_category_id', 'type', 'is_bill', 'is_job', 'is_active', 'amount']);
        $table('chevron_employees', ['employee_prefix', 'employee_id', 'name', 'branch_id', 'is_active', 'type', 'current_status']);
        $table('employees', ['code', 'name']);
        $table('chevron_jobs', ['job_no', 'job_category', 'branch_id', 'service_id', 'status', 'party_name', 'customer_id', 'parent_job_id']);
        $table('chevron_job_expenses', [
            'expense_no', 'branch_id', 'job_id', 'employee_id', 'date', 'total_expense_amount', 'total_approved_amount', 'status',
        ]);
        $table('chevron_job_expense_items', [
            'job_expense_id', 'expense_head_id', 'receiptable', 'expense_amount', 'approved_amount', 'expense_date', 'note',
        ]);
        Schema::create('chevron_expense_head_employees', function (Blueprint $table) {
            $table->unsignedBigInteger('expense_head_id');
            $table->unsignedBigInteger('employee_id');
            $table->unique(['expense_head_id', 'employee_id']);
        });
    }
}
