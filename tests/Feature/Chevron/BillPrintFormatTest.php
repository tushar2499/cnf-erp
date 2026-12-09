<?php

namespace Tests\Feature\Chevron;

use App\Http\Requests\Chevron\Bill\PrintBillRequest;
use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronExpenseCategory;
use App\Models\Chevron\ChevronExpenseHead;
use App\Models\User;
use App\Services\Chevron\BillFormats;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Audit\AuditTestCase;

/**
 * The print format of a customer's bills (context/plans/035): the customer picks one of the formats, the bill
 * prints in it, and anything else prints in General. Each format is a view of its own.
 */
class BillPrintFormatTest extends AuditTestCase
{
    private const BRANCH = 6;

    private const FORMATS_FOLDER = 'views/chevron/cnf/bills/formats';

    protected function setUp(): void
    {
        parent::setUp();

        $this->createModelTables('', 'Accounting', 'Chevron');
        $this->addAuditColumns();
        Schema::table('chevron_customers', fn (Blueprint $table) => $table->decimal('advance_balance', 15, 2)->default(0));

        DB::table('companies')->insert(['id' => 1, 'name' => 'Chevron Lines', 'slug' => 'chevron-lines', 'type' => 'cnf']);
        DB::table('chevron_branches')->insert(['id' => self::BRANCH, 'name' => 'Chittagong', 'code' => 'CTG']);
        $this->signIn('karim', 1, 'chevron-lines', 'cnf', 'active_branch_id', self::BRANCH);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function formats(): array
    {
        return collect(array_keys(BillFormats::assignable()))->mapWithKeys(fn (string $code) => [$code => [$code]])->all();
    }

    public function test_every_format_in_the_list_has_a_view_and_every_view_is_in_the_list(): void
    {
        $views = collect(glob(resource_path(self::FORMATS_FOLDER.'/*.blade.php')))
            ->map(fn (string $file) => basename($file, '.blade.php'))
            ->reject(fn (string $name) => $name === '_base')
            ->sort()->values()->all();

        foreach (array_keys(BillFormats::assignable()) as $code) {
            $this->assertTrue(view()->exists('chevron.cnf.bills.formats.'.$code), "The format {$code} has no view.");
            $this->assertMatchesRegularExpression('/^[a-z0-9-]{1,30}$/', $code);
        }

        $this->assertSame($views, collect(array_keys(BillFormats::assignable()))->sort()->values()->all());
    }

    /**
     * A change for one company must never reach another, so a format carries all of its own CSS and markup and
     * takes only the base layout.
     */
    public function test_a_format_view_includes_and_extends_nothing_but_the_base_layout(): void
    {
        foreach (glob(resource_path(self::FORMATS_FOLDER.'/*.blade.php')) as $file) {
            if (basename($file) === '_base.blade.php') {
                continue;
            }

            $code = preg_replace('/\{\{--.*?--\}\}/s', '', (string) file_get_contents($file));
            preg_match_all('/@(extends|include\w*|each|component\w*|livewire|inject|use)\b[^\n]*/', $code, $directives);

            $this->assertSame(
                ["@extends('chevron.cnf.bills.formats._base')"],
                array_map('trim', $directives[0]),
                basename($file).' uses more than the base layout.'
            );
        }
    }

    public function test_general_prints_a_bill_with_no_customer_or_no_format(): void
    {
        $noCustomer = $this->bill(null);
        $noFormat = $this->bill(null, customer: true);

        $this->print($noCustomer)->assertOk()->assertViewIs(BillFormats::GENERAL_VIEW);
        $this->print($noFormat)->assertOk()->assertViewIs(BillFormats::GENERAL_VIEW);
    }

    public function test_general_prints_a_bill_whose_format_is_unknown_or_has_no_view(): void
    {
        $bill = $this->bill('nonsense');

        $this->print($bill)->assertOk()->assertViewIs(BillFormats::GENERAL_VIEW);
        $this->assertSame(BillFormats::GENERAL_VIEW, BillFormats::viewFor('nonsense'));
        $this->assertSame(BillFormats::GENERAL_VIEW, BillFormats::viewFor(null));
        $this->assertSame(BillFormats::GENERAL_VIEW, BillFormats::viewFor(''));
        $this->assertSame(BillFormats::GENERAL_VIEW, BillFormats::viewFor('../../secret'));
        $this->assertSame('General', BillFormats::name(null));
        $this->assertSame('General', BillFormats::name('nonsense'));
    }

    #[DataProvider('formats')]
    public function test_a_bill_prints_in_the_format_of_its_customer(string $code): void
    {
        $this->print($this->bill($code))->assertOk()->assertViewIs('chevron.cnf.bills.formats.'.$code);
    }

    #[DataProvider('formats')]
    public function test_the_address_can_ask_for_a_format_for_one_print(string $code): void
    {
        $bill = $this->bill(null, customer: true);

        $this->print($bill, ['format' => $code])->assertOk()->assertViewIs('chevron.cnf.bills.formats.'.$code);
        $this->print($bill)->assertViewIs(BillFormats::GENERAL_VIEW);
    }

    public function test_an_unknown_format_in_the_address_is_ignored(): void
    {
        $bill = $this->bill(array_key_first(BillFormats::assignable()));

        foreach (['nonsense', '../x', '', 'general'] as $format) {
            $this->print($bill, ['format' => $format])->assertOk()
                ->assertViewIs('chevron.cnf.bills.formats.'.array_key_first(BillFormats::assignable()));
        }

        $noFormat = $this->bill(null, customer: true);
        foreach (['nonsense', '../x', '..%2Fx'] as $format) {
            $this->print($noFormat, ['format' => $format])->assertOk()->assertViewIs(BillFormats::GENERAL_VIEW);
        }
    }

    /**
     * Every line prints once, the balance is the bill's, and a format never drops a line of a category it does
     * not know.
     */
    #[DataProvider('formats')]
    public function test_every_line_prints_once_and_the_balance_is_the_bills(string $code): void
    {
        $html = $this->print($this->bill($code, items: true))->assertOk()->getContent();

        foreach (['WELFARE FUND (IMPORT)', 'ASSESSMENT EXPENSE', 'LABOUR CHARGE', 'WHARFRENT CHARGE', 'ODD CHARGE', 'NO CATEGORY CHARGE'] as $head) {
            $this->assertSame(1, substr_count($html, e($head)), "{$code}: {$head} must print once.");
        }
        $columnsPerLine = $code === 'nevian' ? 2 : 1;
        foreach (['111.11', '222.22', '333.33', '444.44', '555.55', '612.34', '777.77'] as $amount) {
            $this->assertSame($columnsPerLine, substr_count($html, $amount), "{$code}: {$amount} must print once per amount column.");
        }

        $this->assertStringContainsString('2,197.51', $html, "{$code}: the balance is the bill's due amount.");
        $this->assertStringContainsString('0001/EXA/CTG/2026', $html);
        $this->assertStringContainsString('913.57', $html, "{$code}: the advance.");
    }

    #[DataProvider('formats')]
    public function test_a_bill_with_no_advance_shows_no_advance(string $code): void
    {
        $html = $this->print($this->bill($code, items: true, bill: ['advance_amount' => 0, 'due_amount' => 3111.08]))->assertOk()->getContent();

        $this->assertStringNotContainsString('913.57', $html);
        $this->assertStringContainsString('3,111.08', $html);
    }

    #[DataProvider('formats')]
    public function test_the_title_follows_the_bill_type(string $code): void
    {
        $transport = $this->print($this->bill($code, bill: ['bill_type' => 'Transport']))->assertOk()->getContent();
        $cnf = $this->print($this->bill($code, bill: ['bill_no' => '0002/EXA/CTG/2026']))->assertOk()->getContent();

        $this->assertStringContainsStringIgnoringCase('Transport Bill', $transport);
        $this->assertStringNotContainsStringIgnoringCase('Transport Bill', $cnf);
        $this->assertMatchesRegularExpression('/C\s*(&|&amp;)\s*F\s*Bill/i', $cnf);
    }

    #[DataProvider('formats')]
    public function test_a_format_keeps_the_page_for_the_company_pad(string $code): void
    {
        $css = $this->print($this->bill($code))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/@page\s*\{[^}]*margin:\s*(\d+(\.\d+)?)mm/', $css);
        preg_match('/@page\s*\{[^}]*margin:\s*(\d+(\.\d+)?)mm/', $css, $top);
        $this->assertGreaterThanOrEqual(15, (float) $top[1], "{$code}: leave room on top for the company pad.");
        $this->assertStringContainsString('class="no-print"', $css);
    }

    public function test_printing_needs_the_print_permission(): void
    {
        $request = PrintBillRequest::create('/', 'GET');

        $request->setUserResolver(fn () => $this->userWith([]));
        $this->assertFalse($request->authorize());

        $request->setUserResolver(fn () => $this->userWith(['cnf.bill.print']));
        $this->assertTrue($request->authorize());
    }

    public function test_a_bill_of_another_branch_is_not_found_in_any_format(): void
    {
        $bill = $this->bill(array_key_first(BillFormats::assignable()), bill: ['branch_id' => 9]);

        $this->print($bill)->assertNotFound();
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function print(ChevronBill $bill, array $query = []): TestResponse
    {
        return $this->get(route('chevron.cnf.bills.print', ['bill' => $bill->id] + $query));
    }

    /**
     * @param  array<string, mixed>  $bill
     */
    private function bill(?string $format, bool $customer = false, bool $items = false, array $bill = []): ChevronBill
    {
        $customerId = null;
        if ($format !== null || $customer) {
            $customerId = ChevronCustomer::create([
                'customer_id' => 'C'.(ChevronCustomer::count() + 1), 'name' => 'Example Co. Ltd '.(ChevronCustomer::count() + 1), 'bill_format' => $format,
            ])->id;
        }

        $saved = ChevronBill::create($bill + [
            'bill_no'        => '0001/EXA/CTG/2026', 'bill_serial' => 1, 'branch_id' => self::BRANCH, 'bill_type' => 'C&F', 'bill_date' => '2026-12-08',
            'customer_id'    => $customerId, 'job_no' => 'JOB-1', 'party_name' => 'Example Co. Ltd', 'party_address' => 'Dhaka',
            'commission_on'  => 'INVOICE VALUE', 'commission_rate' => 0.5, 'commission_amount' => $items ? 777.77 : 0,
            'sub_total'      => $items ? 2333.31 : 0, 'total_payable' => $items ? 3111.08 : 0, 'net_payable' => $items ? 3111.08 : 0,
            'advance_amount' => $items ? 913.57 : 0, 'due_amount' => $items ? 2197.51 : 0,
        ]);

        if ($items) {
            $this->items($saved);
        }

        return $saved;
    }

    private function items(ChevronBill $bill): void
    {
        $category = fn (string $name) => ChevronExpenseCategory::firstOrCreate(['name' => $name])->id;
        $head = fn (string $name, int $categoryId) => ChevronExpenseHead::firstOrCreate(['name' => $name], ['expense_category_id' => $categoryId])->id;

        foreach ([
            ['CUSTOMS', 'WELFARE FUND (IMPORT)', 111.11, 'As per receipt'],
            ['CUSTOMS EXPENSE', 'ASSESSMENT EXPENSE', 222.22, null],
            ['JETTY EXPENSES', 'LABOUR CHARGE', 333.33, null],
            ['PORT & JETTY', 'WHARFRENT CHARGE', 444.44, null, 55.55, 8],
            ['ZZ UNKNOWN CATEGORY', 'ODD CHARGE', 555.55, null],
            [null, 'NO CATEGORY CHARGE', 612.34, null],
        ] as $line) {
            [$categoryName, $headName, $amount, $note] = $line;
            $categoryId = $categoryName ? $category($categoryName) : null;
            $bill->items()->create([
                'expense_category_id' => $categoryId, 'expense_head_id' => $head($headName, (int) $categoryId),
                'amount'              => $amount, 'note' => $note, 'rate' => $line[4] ?? null, 'qty' => $line[5] ?? null,
            ]);
        }
    }

    /**
     * @param  list<string>  $permissions
     */
    private function userWith(array $permissions): User
    {
        $user = new class extends User
        {
            /** @var list<string> */
            public array $granted = [];

            public function hasPermission(string $permission): bool
            {
                return in_array($permission, $this->granted, true);
            }
        };
        $user->granted = $permissions;

        return $user->forceFill(['id' => 99, 'name' => 'Clerk', 'is_active' => true]);
    }
}
