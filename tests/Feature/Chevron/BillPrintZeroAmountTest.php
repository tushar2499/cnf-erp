<?php

namespace Tests\Feature\Chevron;

use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronExpenseCategory;
use App\Models\Chevron\ChevronExpenseHead;
use App\Models\Chevron\ChevronJob;
use App\Services\Chevron\BillFormats;
use App\Services\Chevron\BillHeaderFields;
use App\Services\Chevron\BillReceiptable;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Audit\AuditTestCase;

/**
 * No Chevron bill print shows a zero amount, except as a total or the balance (context/plans/096).
 */
class BillPrintZeroAmountTest extends AuditTestCase
{
    private const BRANCH = 6;

    /** 0.00 or 0.0000 on its own, not the end of an amount such as 500.00. */
    private const ZERO = '/(?<![\d,.])0\.0{2,4}(?!\d)/';

    private const ZERO_HEAD = 'Additional Expense for Delivery';

    private const BILL_TYPES = ['C&F', 'Transport'];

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

    public function test_no_print_shows_a_zero_item_header_value_or_deduction(): void
    {
        // As MySQL returns a stored zero: text that PHP reads as filled.
        $zero = [
            'commission_rate'       => '0.00', 'commission_amount' => '0.00', 'vat_amount' => '0.00',
            'less_customs_duty_tax' => '0.00', 'income_tax_cnf_com' => '0.00', 'advance_amount' => '0.00',
        ];
        $job = $this->job([
            'pack_quantity'   => '0.000', 'gross_weight' => '0.000', 'net_weight' => '0.000', 'assessable_value' => '0.00',
            'invoice_value_1' => '0.00', 'invoice_value_2' => '0.00', 'currency_rate' => '0.0000', 'duty_amount' => '0.00',
        ]);

        foreach (self::BILL_TYPES as $type) {
            $bill = $this->bill($job, ['bill_type' => $type] + $zero);
            $this->line($bill, 'TRANSPORT CHARGE', '500.00');
            $this->line($bill, self::ZERO_HEAD, '0.00', ['rate' => '0.00', 'qty' => '1.000', 'note' => 'held 2 days']);

            foreach ($this->formats() as $format) {
                $html = $this->printed($bill, $format);
                $text = $this->text($html);
                $label = "{$format} {$type}";

                $this->assertSame(0, preg_match(self::ZERO, $text), "The {$label} print shows a zero: ".$this->around($text));
                $this->assertStringContainsString(self::ZERO_HEAD, $text, "The {$label} print keeps the line of a zero amount.");
                $this->assertStringContainsString('held 2 days', $text, "The {$label} print keeps the note of a zero line.");
                $this->assertStringContainsString('500.00', $text, "The {$label} print still shows the other amounts.");
            }
        }
    }

    public function test_a_zero_vat_line_prints_without_an_amount(): void
    {
        $job = $this->job();

        foreach (self::BILL_TYPES as $type) {
            $bill = $this->bill($job, ['bill_type' => $type]);
            $this->line($bill, 'TRANSPORT CHARGE', '500.00');
            $this->line($bill, 'VAT ON C&F SERVICES', '0.00');

            foreach ($this->formats() as $format) {
                // Reckitt adds the VAT lines of a section into its one "ADD VAT" row.
                $rows = $this->rowsWith($this->printed($bill, $format), $format === 'reckitt' ? 'ADD VAT' : 'VAT ON C&F');

                $this->assertNotEmpty($rows, "The {$format} {$type} print has no row for the VAT line.");

                foreach ($rows as $row) {
                    $this->assertSame(0, preg_match(self::ZERO, $row), "The {$format} {$type} print shows a zero VAT: {$row}");
                }
            }
        }
    }

    public function test_the_values_that_are_not_zero_still_print(): void
    {
        $values = [
            'quantity'      => ['7.000', '7.00'],
            'gross_weight'  => ['451.000', '451.00'],
            'invoice_value' => ['10151.00', '10,151.00'],
            'currency_rate' => ['123.5500', '123.55'],

            'assessable_value'  => ['1279398.12', '1,279,398.12'],
            'invoice_value_bdt' => ['1254189.55', '1,254,189.55'],
        ];
        $job = $this->job(array_combine(
            array_map(fn (string $key) => ChevronBill::FROM_JOB[$key], array_keys($values)),
            array_column($values, 0),
        ));
        // Some prints show the invoice value in BDT only as the base of the commission.
        $bill = $this->bill($job, ['commission_on' => 'INVOICE VALUE', 'commission_rate' => '0.50', 'commission_amount' => '6270.95']);
        $this->line($bill, 'TRANSPORT CHARGE', '500.00', ['rate' => '250.00', 'qty' => '2.000']);
        $fields = collect(BillHeaderFields::fields())->keyBy('key');

        foreach ($this->formats() as $format) {
            $text = $this->text($this->printed($bill, $format));

            foreach ($values as $key => [, $shown]) {
                if (in_array($format, $fields[$key]['printedBy'], true)) {
                    $this->assertStringContainsString($shown, $text, "The {$format} print shows {$key}.");
                }
            }
        }
    }

    public function test_a_balance_of_zero_still_prints(): void
    {
        $bill = $this->bill($this->job(), ['advance_amount' => '500.00', 'due_amount' => '0.00']);
        $this->line($bill, 'TRANSPORT CHARGE', '500.00');

        // Syngenta prints a dash for a zero balance, as its sheet does.
        foreach (array_diff($this->formats(), ['syngenta']) as $format) {
            $this->assertMatchesRegularExpression(self::ZERO, $this->text($this->printed($bill, $format)), "The {$format} print shows the balance.");
        }
    }

    /**
     * @return list<string>
     */
    private function formats(): array
    {
        return array_keys(BillFormats::options());
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function job(array $attributes = []): ChevronJob
    {
        return ChevronJob::create($attributes + ['job_no' => 'JOB-1', 'branch_id' => self::BRANCH, 'party_name' => 'Example Co. Ltd']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function bill(ChevronJob $job, array $attributes = []): ChevronBill
    {
        $customer = ChevronCustomer::firstOrCreate(['customer_id' => 'C1'], ['name' => 'Example Co. Ltd']);

        return ChevronBill::create($attributes + [
            'bill_no'   => '0001/EXA/CTG/2026', 'bill_serial' => 1, 'branch_id' => self::BRANCH, 'bill_type' => 'C&F',
            'bill_date' => '2026-12-28', 'job_id' => $job->id, 'customer_id' => $customer->id,
            'sub_total' => '500.00', 'total_payable' => '500.00', 'net_payable' => '500.00', 'advance_amount' => '0.00', 'due_amount' => '500.00',
        ]);
    }

    /**
     * A line of one category and one receiptable value, so every print puts the lines of a bill in one block.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function line(ChevronBill $bill, string $head, string $amount, array $attributes = []): void
    {
        $category = ChevronExpenseCategory::firstOrCreate(['name' => 'CUSTOMS EXPENSE']);

        $bill->items()->create($attributes + [
            'expense_category_id' => $category->id,
            'expense_head_id'     => ChevronExpenseHead::firstOrCreate(['name' => $head], ['expense_category_id' => $category->id])->id,
            'amount'              => $amount,
            'receiptable'         => BillReceiptable::NO,
        ]);
    }

    private function printed(ChevronBill $bill, string $format): string
    {
        return $this->get(route('chevron.cnf.bills.print', ['bill' => $bill->id, 'format' => $format]))->assertOk()->getContent();
    }

    /**
     * What is read on the page: no styles, scripts or tags.
     */
    private function text(string $html): string
    {
        $html = preg_replace('/<(style|script)\b.*?<\/\1>/is', ' ', $html);

        return preg_replace('/\s+/', ' ', strip_tags(str_replace('<', ' <', $html)));
    }

    /**
     * @return list<string> the text of each table row that holds the words
     */
    private function rowsWith(string $html, string $words): array
    {
        $previous = libxml_use_internal_errors(true);
        $dom = new DOMDocument;
        $dom->loadHTML($html);
        libxml_use_internal_errors($previous);

        $rows = [];

        foreach ((new DOMXPath($dom))->query('//tr[not(.//tr)]') as $row) {
            $cells = [];

            foreach ($row->childNodes as $cell) {
                $cells[] = trim($cell->textContent);
            }

            $text = implode(' | ', array_filter($cells, fn (string $cell) => $cell !== ''));

            if (str_contains($text, $words)) {
                $rows[] = $text;
            }
        }

        return $rows;
    }

    private function around(string $text): string
    {
        preg_match('/.{0,80}(?<![\d,.])0\.0{2,4}(?!\d).{0,20}/', $text, $found);

        return $found[0] ?? '';
    }
}
