<?php

namespace Tests\Feature\NasFreights;

use App\Models\NasFreights\NasFreightsFreightExportBooking;
use App\Models\NasFreights\NasFreightsFreightExportBookingBill;
use App\Models\NasFreights\NasFreightsFreightExportBookingDocument;
use Tests\TestCase;

class FreightExportBookingBillPrintExpDateTest extends TestCase
{
    /**
     * @param  array<int, array<string, mixed>>  $documents
     */
    private function renderPrint(array $documents): string
    {
        $booking = new NasFreightsFreightExportBooking(['export_booking_no' => 'EXP-0001']);
        $booking->setRelation('customer', null);
        $booking->setRelation('overseasAgent', null);
        $booking->setRelation('items', collect());
        $booking->setRelation('partyInvoices', collect());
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

    public function test_exp_date_shown_after_exp_no(): void
    {
        $html = $this->renderPrint([['doc_type' => 'exp', 'doc_no' => 'EXP-123', 'doc_date' => '2026-11-05']]);

        $this->assertStringContainsString('EXP DATE', $html);
        $this->assertStringContainsString('05.11.2026', $html);
        $this->assertGreaterThan(strpos($html, 'EXP NO'), strpos($html, 'EXP DATE'));
    }

    public function test_exp_date_hidden_when_empty(): void
    {
        $html = $this->renderPrint([['doc_type' => 'exp', 'doc_no' => 'EXP-123', 'doc_date' => null]]);

        $this->assertStringContainsString('EXP NO', $html);
        $this->assertStringNotContainsString('EXP DATE', $html);
    }

    public function test_every_exp_number_and_date_prints_joined(): void
    {
        $html = $this->renderPrint([
            ['doc_type' => 'exp', 'doc_no' => 'EXP-1', 'doc_date' => '2026-11-05'],
            ['doc_type' => 'exp', 'doc_no' => 'EXP-2', 'doc_date' => '2026-11-06'],
        ]);

        $this->assertStringContainsString('<td>EXP-1, EXP-2</td>', $html);
        $this->assertStringContainsString('<td>05.11.2026, 06.11.2026</td>', $html);
    }

    public function test_exp_rows_hidden_when_there_are_no_exp_rows(): void
    {
        $html = $this->renderPrint([]);

        $this->assertStringNotContainsString('EXP NO', $html);
        $this->assertStringNotContainsString('EXP DATE', $html);
    }
}
