<?php

namespace Tests\Feature\NasFreights;

use App\Models\NasFreights\NasFreightsCustomer;
use App\Models\NasFreights\NasFreightsFreightExportBooking;
use App\Models\NasFreights\NasFreightsFreightExportBookingBill;
use App\Models\NasFreights\NasFreightsFreightExportBookingBillItem;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class FreightExportBookingBillPrintAgentAndPdfTest extends TestCase
{
    private function agentBill(array $itemRows, string $billType = 'Overseas Agent'): NasFreightsFreightExportBookingBill
    {
        $booking = new NasFreightsFreightExportBooking(['export_booking_no' => 'EXP-0001']);
        $booking->setRelation('customer', new NasFreightsCustomer(['name' => 'Acme Garments']));
        $booking->setRelation('overseasAgent', new NasFreightsCustomer(['name' => 'Far Side Agency']));
        foreach (['items', 'partyInvoices', 'documents'] as $relation) {
            $booking->setRelation($relation, collect());
        }

        $bill = new NasFreightsFreightExportBookingBill([
            'bill_no'       => 'BILL/0001',
            'bill_type'     => $billType,
            'currency'      => 'USD',
            'exchange_rate' => 120,
            'total_amount'  => 100,
        ]);
        $bill->setRelation('exportBooking', $booking);
        $bill->setRelation('bank', null);
        $bill->setRelation('items', collect($itemRows)->map(fn (array $row) => new NasFreightsFreightExportBookingBillItem([
            'name'   => $row[0],
            'note'   => $row[1],
            'amount' => 100,
        ])));

        return $bill;
    }

    private function render(array $itemRows, bool $isPdf = false, string $billType = 'Overseas Agent'): string
    {
        return view('nas-freights.freight-export-booking-bills.print', ['bill' => $this->agentBill($itemRows, $billType), 'isPdf' => $isPdf])->render();
    }

    public function test_agent_bill_is_a_freight_invoice_addressed_to_the_customer(): void
    {
        $html = $this->render([['Agent Fee', null]]);

        $this->assertStringContainsString('<div class="bill-title">Freight Invoice</div>', $html);
        $this->assertStringNotContainsString('Agent Invoice', $html);
        $this->assertStringContainsString('<strong>Acme Garments</strong>', $html);
        $this->assertStringNotContainsString('Far Side Agency', $html);
    }

    public function test_note_follows_the_name_after_one_colon(): void
    {
        $html = $this->render([['Air Freights:', '498 KGS'], ['Trucking :-', '2 vans'], ['Handling', 'per B/L'], ['C&F Charge:', null]]);

        foreach (['Air Freights: <span', 'Trucking: <span', 'Handling: <span', 'C&amp;F Charge:'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        $this->assertStringNotContainsString(':-', $html);
        $this->assertStringNotContainsString('– 498', $html);
    }

    public function test_pdf_keeps_the_pad_margins_on_one_page(): void
    {
        $html = $this->render([['Agent Fee', 'note']], true);
        $pdf = Pdf::loadHTML($html)->setPaper('a4')->output();

        $this->assertStringContainsString('html { margin: 51mm 0 28mm 0; }', $html);
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertSame(1, preg_match_all('#/Type\s*/Page\b#', $pdf));
    }

    public function test_only_a_customer_pdf_drops_the_merged_shipment_cell(): void
    {
        $rows = [['Freight', null]];

        $this->assertStringNotContainsString('rowspan=', $this->render($rows, true, 'Customer'));
        $this->assertStringContainsString('rowspan=', $this->render($rows, false, 'Customer'));
        $this->assertStringContainsString('rowspan=', $this->render($rows, true));
        // A long bill must be able to break across pages
        $this->assertStringContainsString('rowspan=', $this->render(array_fill(0, 25, ['Freight', null]), true, 'Customer'));
    }

    public function test_pdf_route_exists_and_refuses_a_guest(): void
    {
        $this->assertTrue(Route::has('nas-freights.freight-export-booking-bills.pdf'));
        $this->get('/nas-freights/freight-export-booking-bills/1/pdf')->assertRedirect();
    }
}
