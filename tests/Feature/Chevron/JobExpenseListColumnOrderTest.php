<?php

namespace Tests\Feature\Chevron;

use App\Http\Controllers\Chevron\JobExpenseController;
use App\Http\Requests\Chevron\JobExpense\IndexJobExpenseRequest;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class JobExpenseListColumnOrderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The list reads it: only the main branch has a Branch column.
        Schema::create('chevron_branches', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_main')->default(false);
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('chevron_branches');

        parent::tearDown();
    }

    public function test_job_expense_list_places_voucher_after_action(): void
    {
        auth()->setUser(new User);
        $html = app(JobExpenseController::class)->index(IndexJobExpenseRequest::create('/', 'GET'))->render();
        $table = strstr($html, '<table id="expTable"');
        $this->assertNotFalse($table);

        $thead = substr($table, strpos($table, '<thead>'), strpos($table, '</thead>') - strpos($table, '<thead>'));
        preg_match_all('/<tr>(.*?)<\/tr>/s', $thead, $headerRows);
        $this->assertCount(2, $headerRows[1]);
        $this->assertSame(16, substr_count($headerRows[1][0], '<th'));
        $this->assertSame(16, substr_count($headerRows[1][1], '<th'));

        // Customer sits between Job No and Employee, and its search box is in the same position.
        $this->assertMatchesRegularExpression('/<th>Job No<\/th>\s*<th>Customer<\/th>\s*<th>Employee<\/th>/', $thead);
        $this->assertMatchesRegularExpression("/data: 'job_no'.*?data: 'customer_name'.*?data: 'employee_name'/s", $table);
        preg_match_all('/<th[ >].*?<\/th>|<th><\/th>/s', $headerRows[1][1], $filterCells);
        $this->assertStringContainsString('aria-label="Search customer"', $filterCells[0][5]);

        $actionHeader = strpos($table, '<th>Action</th>');
        $voucherHeader = strpos($table, '<th>Voucher</th>');
        $expenseNoHeader = strpos($table, '<th>Expense No</th>');
        $voucherFilter = strpos($table, 'aria-label="Filter by voucher"');
        $firstSearch = strpos($table, 'placeholder="Search..."');
        $actionColumn = strpos($table, "data: 'action'");
        $voucherColumn = strpos($table, "data: 'voucher'");
        $expenseNoColumn = strpos($table, "data: 'expense_no'");

        $this->assertNotFalse($actionHeader);
        $this->assertNotFalse($voucherHeader);
        $this->assertNotFalse($expenseNoHeader);
        $this->assertNotFalse($voucherFilter);
        $this->assertNotFalse($firstSearch);
        $this->assertNotFalse($actionColumn);
        $this->assertNotFalse($voucherColumn);
        $this->assertNotFalse($expenseNoColumn);
        $this->assertLessThan($voucherHeader, $actionHeader);
        $this->assertLessThan($expenseNoHeader, $voucherHeader);
        $this->assertLessThan($firstSearch, $voucherFilter);
        $this->assertLessThan($voucherColumn, $actionColumn);
        $this->assertLessThan($expenseNoColumn, $voucherColumn);
    }
}
