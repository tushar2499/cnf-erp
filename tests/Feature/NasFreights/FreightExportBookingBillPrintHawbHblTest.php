<?php

namespace Tests\Feature\NasFreights;

use App\Models\NasFreights\NasFreightsFreightExportBooking;
use App\Models\NasFreights\NasFreightsFreightExportBookingBill;
use App\Models\NasFreights\NasFreightsFreightExportBookingDocument;
use App\Models\NasFreights\NasFreightsFreightExportBookingPartyInvoice;
use Tests\TestCase;

class FreightExportBookingBillPrintHawbHblTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $bookingAttributes
     * @param  array<int, array<string, mixed>>  $partyInvoices
     * @param  array<int, array<string, mixed>>  $documents
     */
    private function renderPrint(array $bookingAttributes, array $partyInvoices = [], array $documents = []): string
    {
        $booking = new NasFreightsFreightExportBooking(['export_booking_no' => 'EXP-0001'] + $bookingAttributes);
        $booking->setRelation('customer', null);
        $booking->setRelation('overseasAgent', null);
        $booking->setRelation('items', collect());
        $booking->setRelation('partyInvoices', collect($partyInvoices)->map(
            fn (array $invoice) => new NasFreightsFreightExportBookingPartyInvoice($invoice)
        ));
        $booking->setRelation('documents', collect($documents)->map(
            fn (array $document) => new NasFreightsFreightExportBookingDocument($document)
        ));

        $bill = new NasFreightsFreightExportBookingBill([
            'bill_no'          => 'BILL-0001',
            'bill_type'        => 'Customer',
            'currency'         => 'BDT',
            'exchange_rate'    => 1,
            'total_amount'     => 100,
            'total_bdt_amount' => 100,
            'vat_amount'       => 0,
            'vat_amount_bdt'   => 0,
        ]);
        $bill->setRelation('exportBooking', $booking);
        $bill->setRelation('items', collect());

        return view('nas-freights.freight-export-booking-bills.print', ['bill' => $bill])->render();
    }

    public function test_hawb_hbl_no_and_date_shown_under_mawb_bl_no_and_its_date(): void
    {
        $html = $this->renderPrint(
            [
                'booking_date' => '2026-11-01',
                'pol'          => 'DAC',
            ],
            [['invoice_no' => 'INV-77', 'invoice_date' => '2026-11-03']],
            [
                ['doc_type' => 'export_bl', 'doc_no' => 'MAWB-555', 'doc_date' => '2026-11-05'],
                ['doc_type' => 'hawb_hbl', 'doc_no' => 'HBL-2026-0001', 'doc_date' => '2026-11-07'],
            ],
        );

        $this->assertStringContainsString('HBL-2026-0001', $html);
        $this->assertStringContainsString('07.11.2026', $html);

        $positions = [
            'MAWB / B/L NO.'  => strpos($html, 'MAWB / B/L NO.'),
            'DATE row'        => strpos($html, '<td class="k">DATE</td>'),
            'HAWB/HBL NO'     => strpos($html, 'HAWB/HBL NO'),
            'HAWB/HBL DATE'   => strpos($html, 'HAWB/HBL DATE'),
            'PORT OF LOADING' => strpos($html, 'PORT OF LOADING'),
            'INVOICE NO'      => strpos($html, 'INVOICE NO'),
        ];

        foreach ($positions as $label => $position) {
            $this->assertNotFalse($position, "{$label} missing from print");
        }

        $sorted = $positions;
        asort($sorted);
        $this->assertSame(array_keys($positions), array_keys($sorted));
    }

    public function test_hawb_hbl_rows_shown_even_without_party_invoices(): void
    {
        $html = $this->renderPrint([], [], [
            ['doc_type' => 'hawb_hbl', 'doc_no' => 'HBL-9', 'doc_date' => '2026-01-02'],
        ]);

        $this->assertStringContainsString('HBL-9', $html);
        $this->assertStringContainsString('02.01.2026', $html);
        $this->assertStringNotContainsString('INVOICE NO', $html);
    }

    public function test_hawb_hbl_date_hidden_when_empty(): void
    {
        $html = $this->renderPrint([], [], [
            ['doc_type' => 'hawb_hbl', 'doc_no' => 'HBL-9', 'doc_date' => null],
        ]);

        $this->assertStringContainsString('HAWB/HBL NO', $html);
        $this->assertStringNotContainsString('HAWB/HBL DATE', $html);
    }

    public function test_hawb_hbl_rows_hidden_when_both_empty(): void
    {
        $html = $this->renderPrint([]);

        $this->assertStringNotContainsString('HAWB/HBL', $html);
    }

    public function test_hawb_hbl_number_row_hidden_for_a_date_without_a_number(): void
    {
        $html = $this->renderPrint([], [], [
            ['doc_type' => 'hawb_hbl', 'doc_no' => null, 'doc_date' => '2026-01-02'],
        ]);

        $this->assertStringNotContainsString('HAWB/HBL NO', $html);
        $this->assertStringContainsString('HAWB/HBL DATE', $html);
        $this->assertStringContainsString('02.01.2026', $html);
    }

    public function test_every_number_and_date_of_each_type_prints_joined_on_one_row(): void
    {
        $html = $this->renderPrint([], [], [
            ['doc_type' => 'export_bl', 'doc_no' => 'BL-1', 'doc_date' => '2026-02-01'],
            ['doc_type' => 'export_bl', 'doc_no' => 'BL-2', 'doc_date' => '2026-02-02'],
            ['doc_type' => 'hawb_hbl', 'doc_no' => 'HB-1', 'doc_date' => '2026-03-01'],
            ['doc_type' => 'hawb_hbl', 'doc_no' => 'HB-2', 'doc_date' => null],
            ['doc_type' => 'shipping_bill', 'doc_no' => 'SB-1', 'doc_date' => '2026-04-01'],
            ['doc_type' => 'shipping_bill', 'doc_no' => 'SB-2', 'doc_date' => '2026-04-02'],
        ]);

        $this->assertStringContainsString('<td>BL-1, BL-2</td>', $html);
        $this->assertStringContainsString('<td>01.02.2026, 02.02.2026</td>', $html);
        $this->assertStringContainsString('<td>HB-1, HB-2</td>', $html);
        $this->assertStringContainsString('<td>01.03.2026</td>', $html);
        $this->assertStringContainsString('<td>SB-1, SB-2</td>', $html);
        $this->assertStringContainsString('<td>01.04.2026, 02.04.2026</td>', $html);
    }

    public function test_numbers_of_one_type_do_not_appear_under_another_type(): void
    {
        $html = $this->renderPrint([], [], [
            ['doc_type' => 'export_bl', 'doc_no' => 'ONLY-BL', 'doc_date' => null],
        ]);

        $this->assertStringContainsString('MAWB / B/L NO.', $html);
        $this->assertStringNotContainsString('HAWB/HBL', $html);
        $this->assertStringNotContainsString('S.B. NO', $html);
        $this->assertStringNotContainsString('EXP NO', $html);
    }
}
