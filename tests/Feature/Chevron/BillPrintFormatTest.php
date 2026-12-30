<?php

namespace Tests\Feature\Chevron;

use App\Http\Requests\Chevron\Bill\PrintBillRequest;
use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronCargoType;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronExpenseCategory;
use App\Models\Chevron\ChevronExpenseHead;
use App\Models\Chevron\ChevronJob;
use App\Models\Chevron\ChevronSupplier;
use App\Models\User;
use App\Services\Chevron\BillFormats;
use App\Services\Chevron\BillHeaderFields;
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
        // The app sets the parent link itself, so the model does not list it as fillable.
        Schema::table('chevron_jobs', fn (Blueprint $table) => $table->unsignedBigInteger('parent_job_id')->nullable());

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

    #[DataProvider('formats')]
    public function test_every_format_says_the_goods_name_of_the_job(string $code): void
    {
        $bill = $this->bill($code, job: ['goods_name' => 'OLD-GOODS']);

        $bill->job->update(['goods_name' => 'COMPRI SUGAR (SUCROSE)']);

        $this->print($bill)->assertOk()->assertSee('COMPRI SUGAR (SUCROSE)')->assertDontSee('OLD-GOODS');
    }

    public function test_an_unknown_format_in_the_address_is_ignored(): void
    {
        $bill = $this->bill(array_key_first(BillFormats::assignable()));

        foreach (['nonsense', '../x', '', 'GENERAL'] as $format) {
            $this->print($bill, ['format' => $format])->assertOk()
                ->assertViewIs('chevron.cnf.bills.formats.'.array_key_first(BillFormats::assignable()));
        }

        $noFormat = $this->bill(null, customer: true);
        foreach (['nonsense', '../x', '..%2Fx'] as $format) {
            $this->print($noFormat, ['format' => $format])->assertOk()->assertViewIs(BillFormats::GENERAL_VIEW);
        }
        $this->print($noFormat, ['format' => [array_key_first(BillFormats::assignable())]])->assertOk()->assertViewIs(BillFormats::GENERAL_VIEW);
    }

    public function test_the_address_can_ask_for_general_for_one_print(): void
    {
        $code = array_key_first(BillFormats::assignable());
        $withFormat = $this->bill($code);
        $noCustomer = $this->bill(null, bill: ['bill_no' => '0003/EXA/CTG/2026', 'bill_serial' => 3]);

        $this->print($withFormat, ['format' => BillFormats::GENERAL])->assertOk()->assertViewIs(BillFormats::GENERAL_VIEW);
        $this->print($noCustomer, ['format' => BillFormats::GENERAL])->assertOk()->assertViewIs(BillFormats::GENERAL_VIEW);
        $this->print($withFormat)->assertViewIs('chevron.cnf.bills.formats.'.$code);
    }

    public function test_the_prints_to_choose_from_are_general_then_every_format(): void
    {
        $this->assertSame(['general' => 'General'] + BillFormats::assignable(), BillFormats::options());
        $this->assertSame(1 + count(BillFormats::assignable()), count(BillFormats::options()));
        $this->assertSame(BillFormats::GENERAL, array_key_first(BillFormats::options()));

        $this->assertArrayNotHasKey(BillFormats::GENERAL, BillFormats::assignable(), 'general is a reserved word, never a format code.');
        $this->assertFalse(view()->exists('chevron.cnf.bills.formats.'.BillFormats::GENERAL));

        foreach ([null, '', 'nonsense', '../../secret', 'general', 'GENERAL'] as $code) {
            $this->assertSame(BillFormats::GENERAL, BillFormats::printedCode($code));
        }
        foreach (array_keys(BillFormats::assignable()) as $code) {
            $this->assertSame($code, BillFormats::printedCode($code));
        }
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function prints(): array
    {
        return collect(array_keys(BillFormats::options()))->mapWithKeys(fn (string $code) => [$code => [$code]])->all();
    }

    #[DataProvider('prints')]
    public function test_every_print_has_the_format_dropdown_with_the_print_on_screen_selected(string $code): void
    {
        $bill = $this->bill(null, customer: true);
        $html = $this->print($bill, ['format' => $code])->assertOk()->getContent();

        $this->assertStringContainsString('<label for="printFormat">Print format</label>', $html);
        $this->assertStringContainsString('<select id="printFormat" name="format"', $html);
        $this->assertStringContainsString('<form method="get" action="'.route('chevron.cnf.bills.print', $bill->id).'" class="format-picker">', $html);
        $this->assertSame(count(BillFormats::options()), substr_count($html, '<option value='), "{$code}: one option for General and each format.");
        $this->assertSame(1, substr_count($html, ' selected>'), "{$code}: exactly one option is selected.");
        $this->assertMatchesRegularExpression(
            '/<option value="'.preg_quote($code, '/').'" selected>'.preg_quote(e(BillFormats::options()[$code]), '/').'( \(customer\'s format\))?<\/option>/',
            $html
        );

        foreach (BillFormats::options() as $optionCode => $name) {
            $this->assertStringContainsString('<option value="'.$optionCode.'"', $html);
        }
    }

    #[DataProvider('prints')]
    public function test_the_dropdown_opens_on_the_format_of_the_customer_and_marks_it(string $code): void
    {
        $bill = $code === BillFormats::GENERAL ? $this->bill(null, customer: true) : $this->bill($code);
        $html = $this->print($bill)->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '/<option value="'.preg_quote($code, '/').'" selected>'.preg_quote(e(BillFormats::options()[$code]), '/').' \(customer\'s format\)<\/option>/',
            $html
        );
        $this->assertSame(1, substr_count($html, "(customer's format)"));
    }

    public function test_the_dropdown_follows_the_address_and_still_marks_the_format_of_the_customer(): void
    {
        $html = $this->print($this->bill('beximco'), ['format' => 'smc'])->assertOk()->getContent();

        $this->assertStringContainsString('<option value="smc" selected>SMC</option>', $html);
        $this->assertMatchesRegularExpression('/<option value="beximco"\s*>Beximco \(customer\'s format\)<\/option>/', $html);
        $this->assertSame(1, substr_count($html, ' selected>'));
        $this->assertSame(1, substr_count($html, "(customer's format)"));
    }

    public function test_a_bill_with_no_customer_or_no_format_marks_general_as_the_format_of_the_customer(): void
    {
        $noCustomer = $this->bill(null, bill: ['bill_no' => '0004/EXA/CTG/2026', 'bill_serial' => 4]);

        foreach ([$noCustomer, $this->bill(null, customer: true)] as $bill) {
            $html = $this->print($bill)->assertOk()->getContent();

            $this->assertStringContainsString('<option value="general" selected>General (customer\'s format)</option>', $html);
            $this->assertSame(1, substr_count($html, "(customer's format)"));
        }
    }

    public function test_a_stored_format_with_no_view_shows_general_in_the_dropdown(): void
    {
        $html = $this->print($this->bill('nonsense'))->assertOk()->assertViewIs(BillFormats::GENERAL_VIEW)->getContent();

        $this->assertStringContainsString('<option value="general" selected>General (customer\'s format)</option>', $html);
        $this->assertStringNotContainsString('nonsense', $html);
    }

    #[DataProvider('prints')]
    public function test_the_dropdown_is_in_the_toolbar_that_is_hidden_when_printing(string $code): void
    {
        $html = $this->print($this->bill(null, customer: true), ['format' => $code])->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'id="printFormat"'));
        $this->assertSame(1, preg_match('/<div class="no-print">(.*?)<\/div>/s', $html, $toolbar), "{$code}: the toolbar is one block.");
        $this->assertStringContainsString('class="btn-print"', $toolbar[1]);
        $this->assertStringContainsString('class="btn-back"', $toolbar[1]);
        $this->assertStringContainsString('id="printFormat"', $toolbar[1]);
        $this->assertMatchesRegularExpression('/@media print\s*\{[^}]*\.no-print\s*\{\s*display:\s*none\s*!important/', $html);
    }

    #[DataProvider('prints')]
    public function test_the_dropdown_is_a_select2_that_opens_inside_the_toolbar(string $code): void
    {
        $html = $this->print($this->bill(null, customer: true), ['format' => $code])->assertOk()->getContent();

        $jquery = strpos($html, 'jquery-3.7.1.min.js');
        $select2 = strpos($html, 'select2.min.js');

        $this->assertNotFalse($jquery, "{$code}: jQuery is loaded.");
        $this->assertGreaterThan($jquery, $select2, "{$code}: Select2 is loaded after jQuery.");
        $this->assertSame(1, substr_count($html, 'select2.min.js'), "{$code}: Select2 is loaded once.");
        $this->assertStringContainsString('dropdownParent: $picker', $html, "{$code}: the open list stays off the paper.");
    }

    public function test_the_dropdown_adds_no_page_rule_and_no_script_that_prints(): void
    {
        $partial = (string) file_get_contents(resource_path('views/chevron/cnf/bills/_format-picker.blade.php'));
        $code = preg_replace('/\{\{--.*?--\}\}/s', '', $partial);

        $this->assertStringNotContainsString('@page', $code);
        $this->assertStringNotContainsString('window.print', $code);
        $this->assertStringNotContainsString('onload', $code);
        $this->assertStringNotContainsString('afterprint', $code);
    }

    public function test_the_dropdown_takes_the_focus_only_after_a_format_was_chosen(): void
    {
        $bill = $this->bill('beximco');

        $this->assertStringNotContainsString('autofocus', $this->print($bill)->assertOk()->getContent());
        $this->assertStringContainsString('autofocus', $this->print($bill, ['format' => 'smc'])->assertOk()->getContent());

        // Select2 hides the select, so the script has to move the focus to the Select2 box.
        $focusScript = "reloaded because of a choice: the keyboard stays on the dropdown.\n    \$selection.trigger('focus');";
        $normalise = fn (string $html) => str_replace("\r\n", "\n", $html);
        $this->assertStringNotContainsString($focusScript, $normalise($this->print($bill)->getContent()));
        $this->assertStringContainsString($focusScript, $normalise($this->print($bill, ['format' => 'smc'])->getContent()));
        $this->assertStringContainsString('autofocus', $this->print($bill, ['format' => 'general'])->assertOk()->getContent());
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

    /**
     * A bill saved by its sub total has no lines. Every print still shows the money and totals no part of it at zero.
     */
    #[DataProvider('prints')]
    public function test_a_bill_without_rows_prints_its_totals_and_no_zero(string $code): void
    {
        foreach (['C&F' => '0001', 'Transport' => '0002'] as $type => $number) {
            $bill = $this->bill(null, customer: true, bill: [
                'bill_no'   => $number.'/EXA/CTG/2026', 'bill_type' => $type,
                'sub_total' => 4321.09, 'total_payable' => 4321.09, 'net_payable' => 4321.09, 'due_amount' => 4321.09,
            ]);

            $html = $this->print($bill, ['format' => $code])->assertOk()->getContent();

            $this->assertStringContainsString('4,321.09', $html, "{$code} {$type}: the total.");
            $this->assertDoesNotMatchRegularExpression('/>\s*0\.00\s*</', $html, "{$code} {$type}: no part totals zero.");
        }
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function generalTitles(): array
    {
        return [
            'C&F'       => ['C&F', 'C &amp; F BILL'],
            'Transport' => ['Transport', 'TRANSPORT BILL'],
            'Advance'   => ['Advance', 'ADVANCE BILL'],
            'Others'    => ['Others', 'OTHERS BILL'],
        ];
    }

    #[DataProvider('generalTitles')]
    public function test_the_general_title_follows_the_bill_type(string $type, string $title): void
    {
        $html = $this->print($this->bill(null, bill: ['bill_type' => $type]))->assertOk()->assertViewIs(BillFormats::GENERAL_VIEW)->getContent();

        $this->assertStringContainsString('<div class="bill-title">'.$title.'</div>', $html);
        $this->assertStringContainsString('<title>'.$title.' — 0001/EXA/CTG/2026</title>', $html);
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

    /**
     * Plan 089: the page setup of the Renata print is the page setup of every print.
     */
    #[DataProvider('prints')]
    public function test_every_print_uses_the_page_setup_of_the_renata_print(string $code): void
    {
        $html = $this->print($this->bill(null, customer: true), ['format' => $code])->assertOk()->getContent();

        $this->assertSame(1, preg_match_all('/@page\s*\{[^}]*\}/', $html, $pages), "{$code}: one page rule.");
        $this->assertStringContainsString('size: A4 portrait; margin: 44mm 5.6mm 19mm 8.4mm;', $pages[0][0]);
        $this->assertStringContainsString('<div class="on-pad">', $html);

        $this->assertSame(1, preg_match('/\.on-pad\s*\{\s*width:\s*([\d.]+)pt;\s*zoom:\s*([\d.]+);/', $html, $sheet), "{$code}: the sheet is fitted to the page.");
        $this->assertEqualsWithDelta(527.34, $sheet[1] * $sheet[2], 0.5, "{$code}: as wide on paper as the Renata print.");

        // The declared sheet width is the width of the columns, else the sheet would be squeezed or spill over
        if (preg_match('/<colgroup>(.*?)<\/colgroup>/s', $html, $columns)) {
            preg_match_all('/<col style="width:([\d.]+)pt">/', $columns[1], $widths);
            $this->assertEqualsWithDelta((float) $sheet[1], array_sum($widths[1]), 0.5, "{$code}: the columns add up to the sheet width.");
        }
    }

    public function test_no_print_view_sets_the_page_or_a_zoom_of_its_own(): void
    {
        $views = [
            resource_path('views/chevron/cnf/bills/print.blade.php'),
            ...glob(resource_path(self::FORMATS_FOLDER.'/*.blade.php')),
        ];

        foreach ($views as $file) {
            if (basename($file) === '_base.blade.php') {
                continue;
            }

            $code = preg_replace('/\{\{--.*?--\}\}/s', '', (string) file_get_contents($file));

            $this->assertStringContainsString("@extends('chevron.cnf.bills.formats._base')", $code, basename($file));
            $this->assertStringNotContainsString('@page', $code, basename($file).' sets the page.');
            $this->assertDoesNotMatchRegularExpression('/\bzoom\s*:/', $code, basename($file).' sets a zoom.');
        }
    }

    #[DataProvider('prints')]
    public function test_a_slash_prints_only_when_the_value_before_it_is_there(string $code): void
    {
        $lone = $this->bill(null, customer: true, job: ['mbl_mawb_no' => 'HBL-7788', 'lca_no' => 'LCAF-9911']);

        $html = $this->print($lone, ['format' => $code])->assertOk()->getContent();

        $this->assertStringContainsString('HBL-7788', $html);
        $this->assertDoesNotMatchRegularExpression('#/\s*(HBL-7788|LCAF-9911)#', $html);

        $lone->job->update(['bl_no' => 'MBL-1122', 'lc_no' => 'LC-3344']);

        $html = $this->print($lone, ['format' => $code])->assertOk()->getContent();

        // One number only: the B/L No, but Renata's M.A.W. row takes the MBL/MAWB No
        [$shown, $hidden] = $code === 'renata' ? ['HBL-7788', 'MBL-1122'] : ['MBL-1122', 'HBL-7788'];
        $this->assertStringContainsString($shown, $html);
        $this->assertStringNotContainsString($hidden, $html);
        $this->assertStringContainsString('LC-3344 / LCAF-9911', $html);
    }

    public function test_renata_prints_the_mbl_mawb_no_of_the_job(): void
    {
        $bill = $this->bill('renata', job: ['mbl_mawb_no' => 'OLD-MAWB', 'bl_no' => 'BL-1122']);

        $this->print($bill)->assertOk()->assertSee('OLD-MAWB')->assertDontSee('BL-1122');

        $bill->job->update(['mbl_mawb_no' => 'MAWB-4455']);

        $this->print($bill)->assertOk()->assertSee('MAWB-4455')->assertDontSee('OLD-MAWB');
    }

    public function test_healthcare_prints_the_original_doc_received_date_and_never_the_copy_date(): void
    {
        $job = ChevronJob::create(['job_no' => 'JOB-DOC', 'branch_id' => self::BRANCH, 'copy_doc_received_date' => '2026-11-02']);
        $bill = $this->bill('healthcare-group', bill: ['job_id' => $job->id]);

        $this->print($bill)->assertOk()->assertDontSee('02 Nov 2026');

        $job->update(['original_doc_received_date' => '2026-11-05']);

        $this->print($bill)->assertOk()->assertSee('05 Nov 2026')->assertDontSee('02 Nov 2026');
    }

    public function test_renata_totals_the_transport_lines_before_the_vat_line(): void
    {
        $bill = $this->bill('renata', bill: ['bill_type' => 'Transport']);

        // Imported bills hold transport lines under other categories, "General" and "DELIVERY SECTION".
        foreach ([
            ['DELIVERY SECTION', 'VAT ON', 26250],
            ['General', 'CTG PORT TO VATIARY', 175000],
        ] as [$categoryName, $headName, $amount]) {
            $category = ChevronExpenseCategory::firstOrCreate(['name' => $categoryName])->id;
            $head = ChevronExpenseHead::firstOrCreate(['name' => $headName], ['expense_category_id' => $category])->id;
            $bill->items()->create(['expense_category_id' => $category, 'expense_head_id' => $head, 'amount' => $amount]);
        }

        $this->print($bill)->assertOk()->assertSeeInOrder([
            'TRANSPORTATION', 'CTG PORT TO VATIARY', 'TOTAL=', '175,000.00', 'VAT ON', '26,250.00', 'TOTAL TK.',
        ])->assertDontSee('>OTHER<', false);
    }

    public function test_smc_prints_its_blocks_in_order_with_miscellaneous_last(): void
    {
        $bill = $this->bill('smc', bill: ['commission_amount' => 777.77]);

        // Saved in the reverse order. Imported bills hold trips and trailer charges under "General".
        foreach ([
            ['General', 'DETENTION CHARGE FOR TRAILER'],
            ['General', 'CTG PORT  TO VALUKA BY COVERVAN'],
            ['TRANSPORTATION', 'COVERVAN FARE'],
            ['MISCELLENEOUS', 'SURVEY CHARGE'],
            ['General', 'B L CHARGE'],
            ['JETTY EXPENSES', 'STAMP CHARGE'],
            ['PORT & JETTY', 'WHARFRENT CHARGE'],
            ['CUSTOMS EXPENSE', 'ASSESSMENT EXPENSE'],
            ['CUSTOMS', 'WELFARE FUND (IMPORT)'],
        ] as [$categoryName, $headName]) {
            $category = ChevronExpenseCategory::firstOrCreate(['name' => $categoryName])->id;
            $head = ChevronExpenseHead::firstOrCreate(['name' => $headName], ['expense_category_id' => $category])->id;
            $bill->items()->create(['expense_category_id' => $category, 'expense_head_id' => $head, 'amount' => 100]);
        }

        $block = fn (string $name) => 'class="pl b u">'.e($name).'<';

        $this->print($bill)->assertOk()->assertSeeInOrder([
            $block('CUSTOMS'), 'WELFARE FUND (IMPORT)',
            $block('CUSTOMS EXPENSES'), 'ASSESSMENT EXPENSE',
            $block('PORT & JETTY'), 'WHARFRENT CHARGE',
            $block('JETTY EXPENSES'), 'STAMP CHARGE',
            $block('OTHER'), 'B L CHARGE',
            $block('TRANSPORTATION'), 'DETENTION CHARGE FOR TRAILER', 'CTG PORT  TO VALUKA BY COVERVAN', 'COVERVAN FARE',
            $block('MISCELLENEOUS'), 'SURVEY CHARGE', 'AGENCY COMMISSION',
            'TOTAL TK.',
        ], false);
    }

    public function test_smc_starts_the_commission_label_at_the_left_like_the_other_lines(): void
    {
        $html = $this->print($this->bill('smc', bill: ['commission_amount' => 777.77]))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/\.commission td\.pl \{[^}]*text-align: left;/', $html);
    }

    public function test_renata_prints_no_minimum_when_the_commission_has_no_base(): void
    {
        $bill = $this->bill('renata', items: true);

        $this->print($bill)->assertOk()->assertDontSee('MINIMUM');
    }

    public function test_padma_prints_its_boxes_and_the_commission_limit(): void
    {
        $bill = $this->bill('padma', items: true, bill: ['remarks' => 'URGENT DELIVERY'], job: ['mate_code' => 'MATE-5566', 'invoice_value_2' => 100000]);

        foreach (['MINIMUM' => 777.77, 'MAXIMUM' => 300] as $limit => $commission) {
            $bill->update(['commission_on' => $limit, 'commission_amount' => $commission]);

            $this->print($bill)->assertOk()->assertSee('MATE-5566')->assertSee('URGENT DELIVERY')
                ->assertSee('AGENCY COMMISSION @'.$limit)->assertDontSee('@ 0.50%');
        }

        $bill->update(['commission_on' => 'INVOICE VALUE', 'commission_amount' => 500]);

        $this->print($bill)->assertOk()->assertSee('AGENCY COMMISSION @ 0.50% ON INVOICE VALUE')
            ->assertDontSee('MINIMUM')->assertDontSee('MAXIMUM');
    }

    public function test_padma_prints_transport_above_miscellaneous_with_the_commission_first(): void
    {
        $bill = $this->bill('padma', bill: ['commission_amount' => 777.77]);

        foreach ([
            ['General', 'B L CHARGE', null],
            ['TRANSPORTATION', 'DHAKA AIRPORT TO', 'FACTORY, SAVAR'],
            ['JETTY EXPENSES', 'STAMP CHARGE', null],
        ] as [$categoryName, $headName, $note]) {
            $category = ChevronExpenseCategory::firstOrCreate(['name' => $categoryName])->id;
            $head = ChevronExpenseHead::firstOrCreate(['name' => $headName], ['expense_category_id' => $category])->id;
            $bill->items()->create(['expense_category_id' => $category, 'expense_head_id' => $head, 'amount' => 100, 'note' => $note]);
        }

        $block = fn (string $name) => 'class="b u">'.e($name).'<';

        $this->print($bill)->assertOk()->assertSeeInOrder([
            $block('JETTY EXPENSES'), 'STAMP CHARGE',
            $block('TRANSPORTATION'), 'DHAKA AIRPORT TO', 'FACTORY, SAVAR',
            $block('MISCELLENEOUS.'), '<td colspan="2">AGENCY COMMISSION', 'B L CHARGE',
            'TOTAL TK.',
        ], false);
    }

    #[DataProvider('prints')]
    public function test_every_print_names_the_commission_limit(string $code): void
    {
        $bill = $this->bill($code === BillFormats::GENERAL ? null : $code, items: true, job: ['invoice_value_2' => 100000]);

        foreach (['minimum' => 777.77, 'maximum' => 300] as $limit => $commission) {
            $bill->update(['commission_on' => strtoupper($limit), 'commission_amount' => $commission]);

            $html = $this->print($bill)->assertOk()->getContent();

            $this->assertMatchesRegularExpression("/commission @{$limit}/i", $html);
            $this->assertDoesNotMatchRegularExpression('/0\.50?\s*%/', $html);
        }

        $bill->update(['commission_on' => 'INVOICE VALUE', 'commission_amount' => 500]);

        $this->assertDoesNotMatchRegularExpression('/commission @?(minimum|maximum)/i', $this->print($bill)->assertOk()->getContent());

        // The commission stays as billed when the job's value changes later, so it is not named a limit
        $bill->job->update(['invoice_value_2' => 900000]);

        $this->assertDoesNotMatchRegularExpression('/commission @?(minimum|maximum)/i', $this->print($bill)->assertOk()->getContent());
    }

    #[DataProvider('commissionValueFormats')]
    public function test_the_commission_line_shows_its_value_for_every_commission(string $code): void
    {
        $bill = $this->bill($code, items: true, job: ['assessable_value' => 654321, 'invoice_value_2' => 123456]);
        $row = function () use ($bill): string {
            preg_match('#<tr[^>]*>(?:(?!</tr>).)*?agency commission(?:(?!</tr>).)*</tr>#is', $this->print($bill)->assertOk()->getContent(), $found);

            return $found[0] ?? '';
        };

        foreach (['FIXED', 'MINIMUM', 'MAXIMUM', 'SLAB'] as $mode) {
            $bill->update(['commission_on' => $mode, 'commission_rate' => 0]);
            // Renata and Reckitt show the invoice value in BDT under a minimum or maximum
            $invoice = in_array($code, ['renata', 'reckitt'], true) && in_array($mode, ['MINIMUM', 'MAXIMUM'], true);
            $this->assertStringContainsString($invoice ? '123,456.00' : '654,321.00', $row(), $mode);
        }

        // The customer's rule says which value a commission is based on
        $bill->customer->commissionRules()->create(['base' => 'INVOICE VALUE', 'fixed_amount' => 5000, 'sort_order' => 1]);
        $this->assertStringContainsString('123,456.00', $row());
    }

    /**
     * The formats whose commission line has a cell for the value.
     *
     * @return array<string, array{string}>
     */
    public static function commissionValueFormats(): array
    {
        $codes = ['aristopharma', 'dbl-pharma', 'dhaka-ice-cream', 'healthcare-group', 'padma', 'radiant', 'reckitt', 'renata', 'smc'];

        return array_combine($codes, array_map(fn (string $code) => [$code], $codes));
    }

    /**
     * A cell that hides its overflow cuts a long number off the printed bill. A format lets it wrap instead.
     */
    #[DataProvider('prints')]
    public function test_no_print_hides_text_that_does_not_fit(string $code): void
    {
        $html = $this->print($this->bill($code === BillFormats::GENERAL ? null : $code, items: true))->assertOk()->getContent();

        $this->assertDoesNotMatchRegularExpression('/\.(sheet|info|foot|lines|totals|ref)\b[^{}]*\{[^}]*(overflow:\s*hidden|text-overflow)/', $html);
    }

    // ── VAT (context/plans/079) ──

    #[DataProvider('prints')]
    public function test_a_bill_with_vat_prints_it_with_the_total_and_balance(string $code): void
    {
        $html = $this->print($this->vatBill($code))->assertOk()->getContent();

        // 15% of the lines 111.11 and 333.33. Nevian prints it by line.
        $vat = $code === 'nevian' ? ['16.67', '50.00', '66.67'] : ['66.67'];

        foreach ([...$vat, 'VAT', '3,177.75', '2,264.18'] as $text) {
            $this->assertStringContainsString($text, $html, "{$code}: {$text} is missing.");
        }
    }

    #[DataProvider('prints')]
    public function test_a_bill_without_vat_prints_no_vat_row(string $code): void
    {
        $html = $this->print($this->bill($code === BillFormats::GENERAL ? null : $code, items: true))->assertOk()->getContent();

        $this->assertStringNotContainsString('VAT @', $html);
        $this->assertStringNotContainsString('ADD VAT', $html);
    }

    public function test_reckitt_keeps_its_blocks_with_the_vat_in_their_add_vat_rows(): void
    {
        $html = $this->print($this->vatBill('reckitt'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/A\. C & F SERVICES.*666\.66.*ADD VAT 15%.*66\.67.*733\.33.*C\. REIMBURSEMENT/s', str_replace('&amp;', '&', $html));
        $this->assertStringNotContainsString('ADD VAT 15% ON', $html);
    }

    public function test_reckitt_prints_the_vat_of_a_ticked_reimbursement_line_under_that_block(): void
    {
        $bill = $this->vatBill('reckitt', ['vat_amount' => 133.33, 'total_payable' => 3244.41, 'due_amount' => 2330.84]);
        $bill->items()->where('amount', 444.44)->update(['apply_vat' => true]);

        $html = $this->print($bill)->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/C\. REIMBURSEMENT.*ADD VAT 15% ON REIMBURSEMENT.*66\.66.*AGENCY COMMISSION/s', $html);
    }

    public function test_a_transport_bill_prints_its_vat_under_the_lines(): void
    {
        foreach (['bat', 'renata'] as $code) {
            $html = $this->print($this->vatBill($code, ['bill_type' => 'Transport']))->assertOk()->getContent();

            $this->assertStringContainsString('66.67', $html, "{$code}: the VAT of a transport bill.");
        }
    }

    // ── BAT: VAT on each line, containers in the subject (context/plans/093) ──

    public function test_bat_prints_each_agreement_line_with_its_rate_vat_percentage_and_amount_with_vat(): void
    {
        // The C & F bill of 5 x 40 ft FCL on the sheet.
        $bill = $this->batBill([
            ['AGENCY', 10000.00], ['AFTER ONE', 13217.40], ['EXAMINATION', 5956.52],
            ['AFTER THREE', 6956.52], ['CHASSIS PERMISSION', 5700.00], ['STAMP', 880.00],
        ], vat: 6406.57);

        $html = $this->print($bill)->assertOk()->getContent();

        foreach ([
            ['10,000.00', '11,500.00'], ['13,217.40', '15,200.01'], ['5,956.52', '6,850.00'],
            ['6,956.52', '8,000.00'], ['5,700.00', '6,555.00'], ['880.00', '1,012.00'],
        ] as [$rate, $taka]) {
            $this->assertMatchesRegularExpression($this->batRow($rate, '15%', $taka), $html);
        }
        // Part A adds up to the saved bill, with no VAT line of its own.
        $this->assertStringContainsString('TOTAL TK=</td><td class="last">49,117.01</td>', $html);
        $this->assertStringNotContainsString('>VAT</td>', $html);
    }

    public function test_bat_gives_the_rounding_difference_to_the_last_line_with_vat(): void
    {
        // 15% of 100.03 is 15.00, of both together 30.01.
        $html = $this->print($this->batBill([['FIRST', 100.03], ['SECOND', 100.03]], vat: 30.01, plain: [['PLAIN', 50.00]]))->assertOk()->getContent();

        $this->assertMatchesRegularExpression($this->batRow('100.03', '15%', '115.03'), $html);
        $this->assertMatchesRegularExpression($this->batRow('100.03', '15%', '115.04'), $html);
        $this->assertMatchesRegularExpression($this->batRow('', '', '50.00'), $html);
        $this->assertStringContainsString('TOTAL TK=</td><td class="last">280.07</td>', $html);
    }

    public function test_bat_subject_says_the_containers_of_the_job_by_size(): void
    {
        $job = ChevronJob::create(['job_no' => 'JOB-BOX', 'branch_id' => self::BRANCH, 'no_of_container' => '7']);
        $bill = $this->bill('bat', bill: ['job_id' => $job->id]);

        // No container lines: the count typed on the job.
        $this->print($bill)->assertOk()->assertSee('Sub: Bill for Import Clearance of (7 Container)');

        foreach ([['40HC', 3], ['40GP', 2], ['20GP', 1]] as [$type, $quantity]) {
            $typeId = ChevronCargoType::create(['load_type' => 'container', 'name' => $type])->id;
            $job->cargoLines()->create(['load_type' => 'container', 'cargo_type_id' => $typeId, 'quantity' => $quantity]);
        }

        $this->print($bill)->assertOk()->assertSee('Sub: Bill for Import Clearance of (5X40 Feet DRY + 1X20 Feet DRY) Container');
    }

    /**
     * A BAT bill with VAT on the `$taxed` lines only.
     *
     * @param  list<array{0: string, 1: float}>  $taxed
     * @param  list<array{0: string, 1: float}>  $plain
     */
    private function batBill(array $taxed, float $vat, array $plain = []): ChevronBill
    {
        $subTotal = round(array_sum(array_column([...$taxed, ...$plain], 1)), 2);
        $total = round($subTotal + $vat, 2);
        $bill = $this->bill('bat', bill: [
            'sub_total'     => $subTotal, 'vat_rate' => 15, 'vat_amount' => $vat,
            'total_payable' => $total, 'net_payable' => $total, 'due_amount' => $total,
        ]);

        foreach ([...array_map(fn (array $line) => [...$line, true], $taxed), ...array_map(fn (array $line) => [...$line, false], $plain)] as [$head, $amount, $hasVat]) {
            $bill->items()->create([
                'expense_head_id' => ChevronExpenseHead::firstOrCreate(['name' => $head])->id, 'amount' => $amount, 'apply_vat' => $hasVat,
            ]);
        }

        return $bill;
    }

    private function batRow(string $rate, string $quantity, string $taka): string
    {
        $cell = fn (string $class, string $value) => '<td class="cell '.$class.'">'.preg_quote($value, '/').'<\/td>';

        return '/'.$cell('rate', $rate).'\s*'.$cell('qty', $quantity).'\s*'.$cell('last', $taka).'/';
    }

    public function test_the_bill_page_shows_the_vat_and_marks_the_lines_with_it(): void
    {
        $bill = $this->vatBill(BillFormats::GENERAL);

        $this->get(route('chevron.cnf.bills.show', $bill->id))->assertOk()
            ->assertSee('VAT @ 15%')->assertSee('66.67')->assertSee('(VAT)');
    }

    /**
     * The bill of bill() with VAT on the welfare and labour lines.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function vatBill(string $code, array $overrides = []): ChevronBill
    {
        $bill = $this->bill($code === BillFormats::GENERAL ? null : $code, items: true);
        $bill->update($overrides + [
            'vat_rate'      => 15, 'vat_amount' => 66.67,
            'total_payable' => 3177.75, 'net_payable' => 3177.75, 'due_amount' => 2264.18,
        ]);
        $bill->items()->whereIn('amount', [111.11, 333.33])->update(['apply_vat' => true]);

        return $bill;
    }

    #[DataProvider('prints')]
    public function test_every_print_writes_the_note_and_the_rate_of_a_line_like_its_head(string $code): void
    {
        $html = $this->print($this->bill($code === BillFormats::GENERAL ? null : $code, items: true))->assertOk()->getContent();

        $this->assertDoesNotMatchRegularExpression('/\.rq\b[^{}]*\{/', $html, "{$code}: the rate has a style of its own.");
        $this->assertDoesNotMatchRegularExpression('/<span style="[^"]*">[^<]*(As per receipt|55\.55)/', $html, "{$code}: the note or the rate has a style of its own.");
    }

    /**
     * @return array<string, array{0: ?string, 1: ?string, 2: list<array{0: string, 1: ?int}>, 3: string}>
     */
    public static function beximcoContainers(): array
    {
        return [
            'a count over LCL quantity'          => ['CASES-LCL.', '2', [], '2'],
            'container lines over LCL quantity'  => ['CASES-LCL.', null, [['container', 2]], '2'],
            'container lines over LCL lines'     => ['CASES', null, [['container', 2], ['lcl', 5]], '2'],
            'LCL quantity without containers'    => ['CASES-LCL.', null, [], 'LCL'],
            'LCL cargo lines only'               => ['CASES', null, [['lcl', 5]], 'LCL'],
            'container lines'                    => ['PLTS', null, [['container', 2], ['container', 1]], '3'],
            'count typed on the job'             => ['PLTS', '4', [], '4'],
            'count typed as text'                => ['PLTS', '2x40', [], '2x40'],
            'neither'                            => ['PLTS', null, [], ''],
        ];
    }

    /**
     * @param  list<array{0: string, 1: ?int}>  $lines
     */
    #[DataProvider('beximcoContainers')]
    public function test_beximco_no_of_cont_says_the_containers_of_the_job_else_lcl(?string $unit, ?string $count, array $lines, string $expected): void
    {
        $bill = $this->bill('beximco', job: ['no_of_container' => $count, 'pack_quantity' => 5, 'pack_unit' => $unit]);
        foreach ($lines as [$loadType, $quantity]) {
            $bill->job->cargoLines()->create(['load_type' => $loadType, 'quantity' => $quantity]);
        }

        $html = $this->print($bill)->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/No\. of Cont\.<\/td>\s*<td class="v2">'.$expected.'<\/td>/', $html);
    }

    /**
     * The job's Pack Unit, its typed container count, its container lines by cargo type, and what prints.
     *
     * @return array<string, array{0: ?string, 1: ?string, 2: list<array{0: string, 1: int}>, 3: string}>
     */
    public static function beximcoContainerSizes(): array
    {
        return [
            'one typed line'                       => ['PLTS', null, [['40GP', 1]], "1X40'"],
            'sizes, smallest first, kinds added'   => ['PLTS', null, [['40HC', 1], ['20GP', 2], ['40RF', 1]], "2X20' + 2X40'"],
            'the line before the Pack Unit note'   => ['PLTS-1X20,FCL.', null, [['40GP', 1]], "1X40'"],
            'the Pack Unit note'                   => ['PLTS-1X40,FCL.', null, [], "1X40'"],
            'a note with two sizes'                => ['PKGS-1X20/1X40,FCL.', null, [], "1X20' + 1X40'"],
            'a note with an inch mark'             => ['PLTS-10X40" FCL', null, [], "10X40'"],
            'a note that agrees with the count'    => ['DRUMS-5X20,FCL.', '5', [], "5X20'"],
            'a note that differs from the count'   => ['DRUMS-5X20,FCL.', '1', [], '1'],
            'a note that differs from typed text'  => ['DRUMS-1X40,FCL.', '2x40', [], '2x40'],
        ];
    }

    /**
     * @param  list<array{0: string, 1: int}>  $lines
     */
    #[DataProvider('beximcoContainerSizes')]
    public function test_beximco_no_of_cont_says_the_container_sizes(?string $unit, ?string $count, array $lines, string $expected): void
    {
        $job = ChevronJob::create(['job_no' => 'JOB-SIZE', 'branch_id' => self::BRANCH, 'pack_unit' => $unit, 'no_of_container' => $count]);
        foreach ($lines as [$type, $quantity]) {
            $typeId = ChevronCargoType::create(['load_type' => 'container', 'name' => $type])->id;
            $job->cargoLines()->create(['load_type' => 'container', 'cargo_type_id' => $typeId, 'quantity' => $quantity]);
        }

        $html = $this->print($this->bill('beximco', bill: ['job_id' => $job->id]))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/No\. of Cont\.<\/td>\s*<td class="v2">'.preg_quote(e($expected), '/').'<\/td>/', $html);
    }

    /**
     * @return array<string, array{0: ?string, 1: string}>
     */
    public static function beximcoPackUnits(): array
    {
        return [
            'the LCL note is cut'    => ['PLT-LCL.', '4.00 PLT'],
            'the FCL note is cut'    => ['PLTS-1X40,FCL.', '4.00 PLTS'],
            'a plain unit'           => ['BAGS', '4.00 BAGS'],
            'the job without a unit' => [null, '4.00 '],
        ];
    }

    #[DataProvider('beximcoPackUnits')]
    public function test_beximco_quantity_says_the_pack_unit_of_the_job(?string $packUnit, string $expected): void
    {
        $bill = $this->bill('beximco', bill: ['quantity_remark' => 'OLD-REMARK'], job: ['pack_quantity' => 4, 'pack_unit' => $packUnit]);

        $html = $this->print($bill)->assertOk()->getContent();

        $this->assertStringContainsString('<td class="v1">'.$expected.'</td>', $html);
        $this->assertStringNotContainsString('OLD-REMARK', $html);
    }

    /**
     * The job's HBL/HAWB No, the parent job's (null: not a part job, empty: a parent without one), and what prints.
     *
     * @return array<string, array{0: ?string, 1: ?string, 2: string}>
     */
    public static function beximcoHouseNumbers(): array
    {
        return [
            'the job HBL'                        => ['HBL-1', null, 'HBL-1'],
            'no HBL prints the B/L No'           => [null, null, 'JOB-BL'],
            'a _PJ number shows the parent HBL'  => ['HBL-2_PJ', 'HBL-9', 'HBL-9'],
            'a parent without HBL cuts the _PJ'  => ['HBL-2_PJ1', '', 'HBL-2'],
            'a part job without its own HBL'     => [null, 'HBL-9', 'HBL-9'],
            'a _PJ number without a parent link' => ['HBL-3_PJ', null, 'HBL-3'],
        ];
    }

    #[DataProvider('beximcoHouseNumbers')]
    public function test_beximco_bill_of_lading_no_is_the_hbl_hawb_no_of_the_job(?string $own, ?string $parent, string $expected): void
    {
        $bill = $this->bill('beximco', job: ['job_no' => 'JOB-HBL', 'hbi_hawb_no' => $own, 'bl_no' => 'JOB-BL']);
        $job = $bill->job;
        if ($parent !== null) {
            $parentJob = ChevronJob::create(['job_no' => 'JOB-MAIN', 'branch_id' => self::BRANCH, 'hbi_hawb_no' => $parent ?: null]);
            $job->forceFill(['parent_job_id' => $parentJob->id])->save();
        }

        $html = $this->print($bill)->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/Bill of Lading No:<\/td>\s*<td class="v1">'.$expected.'<\/td>/', $html);
        $this->assertStringContainsString('JOB-BL', $this->print($bill, ['format' => 'nuvista'])->getContent(), 'Only Beximco takes the HBL.');

        // The header check of the bill form says the same number, for the saved bill and for a new one.
        $saved = collect(BillHeaderFields::check($job->fresh(), $bill, $bill->customer))->keyBy('key');
        $new = collect(BillHeaderFields::check($job->fresh(), null, $bill->customer))->keyBy('key');

        $this->assertSame([$expected, $expected], [$saved['bl_no']['value'], $new['bl_no']['value']]);
    }

    public function test_printing_needs_the_print_permission(): void
    {
        $request = PrintBillRequest::create('/', 'GET');

        $request->setUserResolver(fn () => $this->userWith([]));
        $this->assertFalse($request->authorize());

        $request->setUserResolver(fn () => $this->userWith(['cnf.bill.print']));
        $this->assertTrue($request->authorize());
    }

    #[DataProvider('prints')]
    public function test_every_print_writes_the_amount_in_words_after_bdt_with_a_full_stop(string $code): void
    {
        $bill = $this->bill(null, customer: true, items: true);

        $this->print($bill, ['format' => $code])->assertOk()->assertSee('BDT. TWO THOUSAND')->assertDontSee('BDT TWO THOUSAND');
    }

    public function test_a_bill_of_another_branch_is_not_found_in_any_format(): void
    {
        $bill = $this->bill(array_key_first(BillFormats::assignable()), bill: ['branch_id' => 9]);

        $this->print($bill)->assertNotFound();
    }

    /**
     * @param  array<string, mixed>  $query
     */
    public function test_general_print_names_a_fixed_commission_agency_commission(): void
    {
        $bill = $this->bill(null, items: true, bill: ['commission_on' => 'FIXED', 'commission_rate' => null]);

        $this->print($bill)->assertOk()->assertSee('Agency Commission')->assertDontSee('FIXED Commission');
    }

    /**
     * Plan 114: every print leaves 25 mm of blank paper to sign, in one block that never splits over two pages.
     */
    #[DataProvider('prints')]
    public function test_every_print_leaves_the_signing_space_in_a_block_that_does_not_split(string $code): void
    {
        $html = $this->print($this->bill(null, customer: true), ['format' => $code])->assertOk()->getContent();

        $this->assertSame(1, preg_match('/\.on-pad\s*\{[^}]*zoom:\s*([\d.]+);\s*--sign-space:\s*([\d.]+)pt;/', $html, $sheet), "{$code}: the signing space is set.");
        $this->assertEqualsWithDelta(70.87, $sheet[1] * $sheet[2], 0.5, "{$code}: 25 mm on paper.");
        $this->assertStringContainsString('.sign-block { break-inside: avoid;', $html);
        $this->assertSame(1, preg_match_all('/class="[^"]*\bsign-block\b[^"]*"/', $html), "{$code}: one signature block.");
        $this->assertStringContainsString('var(--sign-space)', $this->signatureBlock($html));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function formatsThatGainedSignatureLines(): array
    {
        return ['beximco' => ['beximco'], 'nuvista' => ['nuvista'], 'everest' => ['everest'], 'bat' => ['bat']];
    }

    #[DataProvider('formatsThatGainedSignatureLines')]
    public function test_each_signatory_has_a_line(string $code): void
    {
        $block = $this->signatureBlock($this->print($this->bill($code))->assertOk()->getContent());

        $this->assertSame(2, substr_count($block, 'class="rule"'));
    }

    public function test_beximco_and_nuvista_sign_in_one_row(): void
    {
        foreach (['beximco', 'nuvista'] as $code) {
            $block = $this->signatureBlock($this->print($this->bill($code))->assertOk()->getContent());

            $this->assertMatchesRegularExpression('/CHECKED BY(?:(?!<\/tr>).)*FOR CHEVRON LINES/s', $block, $code);
        }
    }

    public function test_general_writes_both_signature_labels_in_capitals(): void
    {
        $block = $this->signatureBlock($this->print($this->bill(null))->assertOk()->getContent());

        $this->assertStringContainsString('PREPARED BY', $block);
        $this->assertStringContainsString('CHECKED BY', $block);
        $this->assertStringNotContainsString('Prepared By', $block);
    }

    private function signatureBlock(string $html): string
    {
        $this->assertSame(1, preg_match('/<\w+[^>]*class="[^"]*\bsign-block\b/', $html, $start, PREG_OFFSET_CAPTURE), 'The print has no signature block.');

        return substr($html, $start[0][1]);
    }

    public function test_the_edit_page_has_a_view_button_and_one_print_button_without_a_format_list(): void
    {
        $bill = $this->bill('bat');

        $html = $this->get(route('chevron.cnf.bills.edit', $bill->id))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'js-bill-print">'));
        $this->assertStringContainsString('href="'.route('chevron.cnf.bills.print', $bill->id).'"', $html);
        $this->assertStringNotContainsString(route('chevron.cnf.bills.print', ['bill' => $bill->id, 'format' => 'general']), $html);
        $this->assertStringContainsString('href="'.route('chevron.cnf.bills.show', $bill->id).'" class="btn btn-sm btn-outline-primary"', $html);
    }

    public function test_a_new_bill_and_a_user_without_the_permissions_get_no_view_or_print_button(): void
    {
        $bill = $this->bill('bat');

        $view = 'href="'.route('chevron.cnf.bills.show', $bill->id).'"';

        $this->get(route('chevron.cnf.bills.create'))->assertOk()->assertDontSee('js-bill-print">', false)->assertDontSee($view, false);

        $this->actingAs($this->userWith(['cnf.bill.edit']));
        $this->get(route('chevron.cnf.bills.edit', $bill->id))->assertOk()->assertDontSee('js-bill-print">', false)->assertDontSee($view, false);
    }

    private function print(ChevronBill $bill, array $query = []): TestResponse
    {
        return $this->get(route('chevron.cnf.bills.print', ['bill' => $bill->id] + $query));
    }

    public function test_beximco_names_the_supplier_of_the_job_under_the_consignee_address(): void
    {
        $job = ChevronJob::create(['job_no' => 'JOB-SUP', 'branch_id' => self::BRANCH, 'supplier_id' => $this->supplier('Delta Mills')]);
        $bill = $this->bill('beximco', bill: ['job_id' => $job->id]);

        $html = $this->print($bill)->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/Supplier\/Export Name:<\/span><br><span class="b">Delta Mills<\/span>/', $html);
        $this->assertStringContainsString('rowspan="4" class="addr text"', $html);
        $this->assertStringNotContainsString('Delta Mills', $this->print($bill, ['format' => 'nuvista'])->getContent(), 'Only Beximco names it.');
    }

    public function test_beximco_without_a_supplier_keeps_one_address_box(): void
    {
        $job = ChevronJob::create(['job_no' => 'JOB-NOSUP', 'branch_id' => self::BRANCH]);

        $html = $this->print($this->bill('beximco', bill: ['job_id' => $job->id]))->assertOk()->getContent();

        $this->assertStringNotContainsString('Supplier/Export Name:', $html);
        $this->assertStringContainsString('rowspan="8" class="addr text"', $html);
    }

    public function test_beximco_bill_of_a_partial_job_takes_the_supplier_of_the_parent(): void
    {
        $parent = ChevronJob::create(['job_no' => 'JOB-P', 'branch_id' => self::BRANCH, 'supplier_id' => $this->supplier('Omega Traders')]);
        $partial = ChevronJob::create(['job_no' => 'JOB-P-1', 'branch_id' => self::BRANCH]);
        $partial->forceFill(['parent_job_id' => $parent->id])->save();

        $html = $this->print($this->bill('beximco', bill: ['job_id' => $partial->id]))->assertOk()->getContent();

        $this->assertStringContainsString('Omega Traders', $html);
    }

    private function supplier(string $name): int
    {
        return ChevronSupplier::create(['name' => $name, 'address' => 'Dock Road'])->id;
    }

    /**
     * @param  array<string, mixed>  $bill
     * @param  array<string, mixed>  $job  the values of the bill's own job. A bill keeps none of them (context/plans/131).
     */
    private function bill(?string $format, bool $customer = false, bool $items = false, array $bill = [], array $job = []): ChevronBill
    {
        if ($job !== []) {
            $bill['job_id'] = ChevronJob::create($job + ['job_no' => 'JOB-1', 'branch_id' => self::BRANCH])->id;
        }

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
