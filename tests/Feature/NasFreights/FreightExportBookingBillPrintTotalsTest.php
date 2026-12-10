<?php

namespace Tests\Feature\NasFreights;

use App\Models\NasFreights\NasFreightsFreightExportBooking;
use App\Models\NasFreights\NasFreightsFreightExportBookingBill;
use App\Models\NasFreights\NasFreightsFreightExportBookingBillItem;
use Tests\TestCase;

class FreightExportBookingBillPrintTotalsTest extends TestCase
{
    /**
     * @param  list<array{0: string, 1: float}>  $itemRows  [description, amount in the bill currency]
     */
    private function renderPrint(
        string $billType,
        string $currency,
        float $rate,
        array $itemRows,
        float $vatAmount = 0,
        ?string $vatTitle = null,
    ): string {
        $booking = new NasFreightsFreightExportBooking(['export_booking_no' => 'EXP-0001']);
        $booking->setRelation('customer', null);
        $booking->setRelation('overseasAgent', null);
        $booking->setRelation('items', collect());
        $booking->setRelation('partyInvoices', collect());
        $booking->setRelation('documents', collect());

        $items = collect($itemRows)->map(fn (array $row) => new NasFreightsFreightExportBookingBillItem([
            'name'       => $row[0],
            'amount'     => $row[1],
            'amount_bdt' => round($row[1] * $rate, 2),
        ]));
        $total = (float) $items->sum('amount');

        $bill = new NasFreightsFreightExportBookingBill([
            'bill_no'          => 'BILL-0001',
            'bill_type'        => $billType,
            'currency'         => $currency,
            'exchange_rate'    => $rate,
            'total_amount'     => $total,
            'total_bdt_amount' => round($total * $rate, 2),
            'vat_title'        => $vatTitle,
            'vat_amount'       => $vatAmount,
            'vat_amount_bdt'   => round($vatAmount * $rate, 2),
        ]);
        $bill->setRelation('exportBooking', $booking);
        $bill->setRelation('items', $items);

        return view('nas-freights.freight-export-booking-bills.print', ['bill' => $bill])->render();
    }

    // ── Customer bill, BDT ─────────────────────────────────────────

    public function test_bill_without_vat_prints_total_amount_only(): void
    {
        $html = $this->renderPrint('Customer', 'BDT', 1, [['Air Freight', 100], ['Handling', 50]]);

        $this->assertStringNotContainsString('Sub-Total', $html);
        $this->assertSame(1, substr_count($html, 'Total Amount'));
        $this->assertStringContainsString('150.00', $html);
    }

    public function test_bill_without_vat_gives_the_total_row_the_heavy_rule_under_the_items(): void
    {
        $html = $this->renderPrint('Customer', 'BDT', 1, [['Air Freight', 100]]);

        $this->assertMatchesRegularExpression('/border-top:2px solid #000;"><strong>Total Amount/', $html);
    }

    public function test_bill_with_vat_prints_sub_total_vat_then_total_amount(): void
    {
        $html = $this->renderPrint('Customer', 'BDT', 1, [['Air Freight', 100]], 10, 'VAT 10%');

        $this->assertSame(1, substr_count($html, 'Sub-Total'));
        $this->assertStringContainsString('Sub-Total', $html);

        $position = 0;
        foreach (['Sub-Total', '100.00', 'VAT 10%', '10.00', 'Total Amount', '110.00'] as $needle) {
            $found = strpos($html, $needle, $position);
            $this->assertNotFalse($found, "'{$needle}' not found in order after position {$position}");
            $position = $found + strlen($needle);
        }

        $this->assertMatchesRegularExpression('/border-top:1px solid #000;"><strong>Total Amount/', $html);
    }

    public function test_vat_without_a_title_prints_the_default_vat_label(): void
    {
        $html = $this->renderPrint('Customer', 'BDT', 1, [['Air Freight', 100]], 15);

        $this->assertStringContainsString('Sub-Total', $html);
        $this->assertMatchesRegularExpression('/text-align:right;border-top:1px solid #ddd;">VAT<\/td>/', $html);
        $this->assertStringContainsString('115.00', $html);
    }

    public function test_vat_title_with_a_zero_amount_counts_as_no_vat(): void
    {
        $html = $this->renderPrint('Customer', 'BDT', 1, [['Air Freight', 100]], 0, 'VAT 15%');

        $this->assertStringNotContainsString('Sub-Total', $html);
        $this->assertStringNotContainsString('VAT 15%', $html);
        $this->assertSame(1, substr_count($html, 'Total Amount'));
    }

    public function test_shipment_cell_rowspan_follows_the_rows_on_the_right(): void
    {
        // 2 items + Total Amount + words row
        $this->assertStringContainsString(
            'rowspan="4"',
            $this->renderPrint('Customer', 'BDT', 1, [['A', 100], ['B', 50]])
        );

        // 2 items + Sub-Total + VAT + Total Amount + words row
        $this->assertStringContainsString(
            'rowspan="6"',
            $this->renderPrint('Customer', 'BDT', 1, [['A', 100], ['B', 50]], 10, 'VAT')
        );

        // no items: one blank row + Total Amount + words row
        $this->assertStringContainsString(
            'rowspan="3"',
            $this->renderPrint('Customer', 'BDT', 1, [])
        );
    }

    public function test_item_serial_numbers_run_one_two_three_without_gaps(): void
    {
        $html = $this->renderPrint('Customer', 'BDT', 1, [['Sea Freights', 100], ['C&F Charges', 50], ['Other Charges', 25], ['Commission', 10]]);

        $position = 0;
        foreach (['1. Sea Freights', '2. C&amp;F Charges', '3. Other Charges', '4. Commission'] as $needle) {
            $found = strpos($html, $needle, $position);
            $this->assertNotFalse($found, "'{$needle}' not found in order after position {$position}");
            $position = $found + strlen($needle);
        }

        $this->assertStringNotContainsString('5. ', $html);
    }

    public function test_single_item_bill_prints_serial_one_only(): void
    {
        $html = $this->renderPrint('Customer', 'BDT', 1, [['Sea Freights', 100]]);

        $this->assertStringContainsString('1. Sea Freights', $html);
        $this->assertStringNotContainsString('2. ', $html);
    }

    // ── Customer bill, foreign currency (two amount columns) ───────

    public function test_foreign_customer_bill_with_vat_prints_both_columns_in_every_totals_row(): void
    {
        $html = $this->renderPrint('Customer', 'USD', 100, [['Air Freight', 100]], 10, 'VAT 15%');

        $position = 0;
        foreach (['Sub-Total', '100.00', '10,000.00', 'VAT 15%', '10.00', '1,000.00', 'Total Amount', '110.00', '11,000.00'] as $needle) {
            $found = strpos($html, $needle, $position);
            $this->assertNotFalse($found, "'{$needle}' not found in order after position {$position}");
            $position = $found + strlen($needle);
        }
    }

    public function test_foreign_customer_bill_without_vat_has_no_sub_total_in_either_column(): void
    {
        $html = $this->renderPrint('Customer', 'USD', 100, [['Air Freight', 100]]);

        $this->assertStringNotContainsString('Sub-Total', $html);
        $this->assertSame(1, substr_count($html, 'Total Amount'));
        $this->assertStringContainsString('10,000.00', $html);
    }

    // ── Overseas Agent bill ────────────────────────────────────────

    public function test_agent_bill_with_vat_prints_sub_total_vat_and_total_without_a_words_row(): void
    {
        $html = $this->renderPrint('Overseas Agent', 'USD', 122, [['Agent Fee', 100]], 10, 'VAT');

        $this->assertSame(1, substr_count($html, 'Sub-Total'));
        // 1 item + Sub-Total + VAT + Total Amount, no words row
        $this->assertStringContainsString('rowspan="4"', $html);
        $this->assertStringContainsString('110.00', $html);
    }

    public function test_agent_bill_without_vat_has_no_sub_total(): void
    {
        $html = $this->renderPrint('Overseas Agent', 'USD', 122, [['Agent Fee', 100]]);

        $this->assertStringNotContainsString('Sub-Total', $html);
        // 1 item + Total Amount
        $this->assertStringContainsString('rowspan="2"', $html);
    }

    // ── Sub-Total and Total Amount never repeat one figure ─────────

    public function test_sub_total_is_never_printed_with_the_same_figure_as_total_amount(): void
    {
        $cases = [
            [[['A', 100]], 0, null],
            [[['A', 100]], 0, 'VAT 15%'],
            [[['A', 100], ['B', 25.5]], 0, null],
            [[['A', 100]], 15, 'VAT 15%'],
        ];

        foreach ($cases as [$items, $vat, $title]) {
            $html = $this->renderPrint('Customer', 'BDT', 1, $items, $vat, $title);

            if (str_contains($html, 'Sub-Total')) {
                $this->assertGreaterThan(0, $vat, 'Sub-Total printed on a bill with no VAT amount');
            } else {
                $this->assertSame(0.0, (float) $vat, 'Bill with a VAT amount lost its Sub-Total');
            }
        }
    }
}
