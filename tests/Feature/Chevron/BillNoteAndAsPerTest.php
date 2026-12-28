<?php

namespace Tests\Feature\Chevron;

use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronBillItem;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronExpenseCategory;
use App\Models\Chevron\ChevronExpenseHead;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Audit\AuditTestCase;

/**
 * The note beside the head name, and the "as per receipt / agreement" column of the prints that have one
 * (context/plans/097).
 */
class BillNoteAndAsPerTest extends AuditTestCase
{
    private const BRANCH = 6;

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
     * @return array<string, array{0: string, 1: ?string, 2: bool, 3: string}>
     */
    public static function notes(): array
    {
        $bat = 'Welfare Fund (Import) (as per receipt attached with bill)';

        return [
            'no note'                              => ['PORT CHARGE', null, false, ''],
            'the head name'                        => ['PORT CHARGE NO:', 'Port Charge:', false, ''],
            'the head name with a serial'          => ['NOC CHARGE 03', 'NOC Charge:', false, ''],
            'the head name and its serial'         => ['NOC CHARGE 03', 'NOC Charge 03', false, ''],
            'bracket text after the name'          => ['STAMP CHARGE', 'Stamp Charge (130 X 08)', false, '(130 X 08)'],
            'two bracket texts'                    => ['SURVEY FEE', 'Survey Fee: (300+300) (2 days)', false, '(300+300) (2 days)'],
            'as per kept without the column'       => ['WELFARE FUND (IMPORT)', $bat, false, '(as per receipt attached with bill)'],
            'as per left out with the column'      => ['WELFARE FUND (IMPORT)', $bat, true, ''],
            'as per left out, detail kept'         => ['SHIPPING CHARGE NO:', 'Shipping Charge (as per receipt attached with bill) (500+1850)', true, '(500+1850)'],
            'only as per'                          => ['PORT CHARGE', 'As per agreement', true, ''],
            'head name that says as per'           => ['CUSTOMS HANDLING (AS PER AGREEMENT)', 'CUSTOMS HANDLING (AS PER AGREEMENT)', false, ''],
            'head name that says as per, column'   => ['CUSTOMS HANDLING (AS PER AGREEMENT)', 'CUSTOMS HANDLING (AS PER AGREEMENT)', true, ''],
            'a different name stays whole'         => ['SURVEY', 'Survey Fee:', false, '(Survey Fee:)'],
            'free text'                            => ['LABOUR CHARGE', '01 x 1500', false, '(01 x 1500)'],
            'text already in brackets'             => ['LABOUR CHARGE', '(01 x 1500)', false, '(01 x 1500)'],
            'an inner bracket is never taken away' => ['TRAILER', 'GAZIPUR (40 FEET)', false, '(GAZIPUR (40 FEET))'],
        ];
    }

    #[DataProvider('notes')]
    public function test_the_note_as_it_prints(string $head, ?string $note, bool $hasAsPerColumn, string $expected): void
    {
        $item = (new ChevronBillItem(['note' => $note]))->setRelation('expenseHead', new ChevronExpenseHead(['name' => $head]));

        $this->assertSame($expected, $item->printNote($hasAsPerColumn));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function asPerFormats(): array
    {
        return ['healthcare' => ['healthcare-group'], 'dbl' => ['dbl-pharma'], 'nevian' => ['nevian'], 'radiant' => ['radiant']];
    }

    #[DataProvider('asPerFormats')]
    public function test_the_note_prints_beside_the_head_and_the_column_follows_the_receipt_value(string $code): void
    {
        $bill = $this->bill($code, [
            ['NOC CHARGE', null, 'NOC Charge:'],
            ['ASSESSMENT EXPENSE', 'Yes', '02 x 1500'],
            ['PORT DUES', 'No', null],
        ], commission: 500);

        $text = $this->printedText($bill);

        // Nothing saved: the rule. Saved: the saved value, even against the rule.
        $this->assertMatchesRegularExpression('/NOC CHARGE \(As per receipt\)/', $text);
        $this->assertMatchesRegularExpression('/ASSESSMENT EXPENSE \(02 x 1500\) \(As per receipt\)/', $text);
        $this->assertMatchesRegularExpression('/PORT DUES \(As per agreement\)/', $text);
        $this->assertStringNotContainsString('NOC Charge:', $text);

        // One for PORT DUES, one for the commission: on its row, on Radiant in the heading of its block.
        $this->assertSame(2, substr_count($text, '(As per agreement)'));
    }

    public function test_a_duty_vat_or_transport_line_has_no_as_per_text_except_radiant_transport(): void
    {
        $item = fn (string $head, ?string $category = null) => (new ChevronBillItem)
            ->setRelation('expenseHead', new ChevronExpenseHead(['name' => $head]))
            ->setRelation('expenseCategory', $category ? new ChevronExpenseCategory(['name' => $category]) : null);

        foreach (['healthcare-group', 'dbl-pharma', 'nevian', 'radiant'] as $code) {
            $this->assertSame('', $item('CUSTOMS DUTY & TAX')->asPerText($code));
            $this->assertSame('', $item('VAT ON TRANSPORT-15%', 'TRANSPORTATION')->asPerText($code));

            $transport = $code === 'radiant' ? '(As per Bill)' : '';
            $this->assertSame($transport, $item('CTG PORT TO TONGI BY COVERVAN')->asPerText($code));
            $this->assertSame($transport, $item('TRAILER', 'TRANSPORTATION')->asPerText($code));
        }
    }

    public function test_the_general_print_leaves_out_a_note_that_repeats_the_head_and_keeps_brackets_whole(): void
    {
        $bill = $this->bill(null, [
            ['PORT CHARGE NO:', null, 'Port Charge:'],
            ['STAMP CHARGE', null, 'Stamp Charge (130 X 08)'],
        ]);

        $text = $this->printedText($bill);

        $this->assertStringContainsString('STAMP CHARGE (130 X 08)', $text);
        $this->assertStringNotContainsString('Port Charge:', $text);
    }

    public function test_the_note_input_of_the_bill_form_has_a_placeholder(): void
    {
        $this->get(route('chevron.cnf.bills.create'))->assertOk()->assertSee('placeholder="e.g. 01 x 2000"', false);
    }

    /**
     * The text of the printed bill, without tags and with single spaces.
     */
    private function printedText(ChevronBill $bill): string
    {
        $html = $this->get(route('chevron.cnf.bills.print', $bill->id))->assertOk()->getContent();

        return preg_replace('/\s+/', ' ', strip_tags($html));
    }

    /**
     * A saved bill of a customer with this format.
     *
     * @param  list<array{0: string, 1: ?string, 2: ?string}>  $items  head, receiptable, note
     */
    private function bill(?string $format, array $items, float $commission = 0): ChevronBill
    {
        $customer = ChevronCustomer::create(['customer_id' => 'C1', 'name' => 'Example Co. Ltd', 'bill_format' => $format]);
        $bill = ChevronBill::create([
            'bill_no'     => '0001/EXA/CTG/2026', 'bill_serial' => 1, 'branch_id' => self::BRANCH, 'bill_type' => 'C&F', 'bill_date' => '2026-12-08',
            'customer_id' => $customer->id, 'commission_on' => 'FIXED', 'commission_amount' => $commission,
        ]);

        foreach ($items as [$head, $receiptable, $note]) {
            $bill->items()->create([
                'expense_head_id' => ChevronExpenseHead::create(['name' => $head])->id, 'amount' => 100, 'receiptable' => $receiptable, 'note' => $note,
            ]);
        }

        return $bill;
    }
}
