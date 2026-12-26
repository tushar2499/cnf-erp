<?php

namespace Tests\Feature\Chevron;

use App\Models\Chevron\ChevronBill;
use Illuminate\Support\Carbon;
use Tests\CreatesChevronNumberChangeSchema;
use Tests\TestCase;

/**
 * Changing a wrong bill number (context/plans/072).
 */
class BillNumberChangeTest extends TestCase
{
    use CreatesChevronNumberChangeSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createNumberChangeSchema();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_the_serial_columns_follow_and_the_next_bill_does_not_repeat_it(): void
    {
        $this->bill(1);
        $bill = $this->bill(9);

        $this->patchNumber($this->url($bill), '000002_pb/epl/ctg/2026')->assertOk();

        $bill->refresh();
        $this->assertSame('000002_PB/EPL/CTG/2026', $bill->bill_no);
        $this->assertSame([2, 'PB', 2026], [$bill->bill_serial, $bill->bill_suffix, (int) $bill->bill_year]);
        $this->assertSame(3, ChevronBill::nextBillSerial());
    }

    public function test_a_used_serial_is_refused_and_a_bill_may_share_it_with_its_partial(): void
    {
        $this->bill(1);
        // Dhaka-style paper number 100002 for serial 2
        $this->bill(2, ['statement_bill_no' => '2026/100002']);
        $bill = $this->bill(3);

        foreach (['000001/RPLC/CTG/2026', '000001/EPL/CTG/2026', '100002/EPL/CTG/2026'] as $wrong) {
            $this->patchNumber($this->url($bill), $wrong)->assertJsonValidationErrors('number');
        }

        $this->patchNumber($this->url($bill), '000001_PB/EPL/CTG/2026')->assertOk();
        $this->assertSame(1, $bill->fresh()->bill_serial);
    }

    public function test_an_unused_serial_above_the_series_is_allowed(): void
    {
        $bill = $this->bill(1);

        $this->patchNumber($this->url($bill), '000050/EPL/CTG/2026')->assertOk();

        $this->assertSame(51, ChevronBill::nextBillSerial());
    }

    public function test_the_branch_part_the_permission_and_a_posted_voucher_are_checked(): void
    {
        $bill = $this->bill(4);

        $this->patchNumber($this->url($bill), '000001/EPL/DK/2026')->assertJsonValidationErrors('number');
        $this->patchNumber($this->url($bill), '000001/EPL/CTG/2026', allowed: false)->assertForbidden();

        $this->voucher(ChevronBill::ACCOUNTING_SOURCE, $bill->id, $bill->bill_no, 'bill '.$bill->bill_no);
        $this->patchNumber($this->url($bill), '000001/EPL/CTG/2026')->assertJsonValidationErrors('number');

        $this->assertSame('000004/EPL/CTG/2026', $bill->fresh()->bill_no);
    }

    private function url(ChevronBill $bill): string
    {
        return route('chevron.cnf.bills.number.update', $bill->id);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function bill(int $serial, array $attributes = []): ChevronBill
    {
        $bill = new ChevronBill;
        $bill->forceFill($attributes + [
            'bill_no'          => sprintf('%06d/EPL/CTG/2026', $serial),
            'bill_serial'      => $serial,
            'serial_branch_id' => 6,
            'branch_id'        => 6,
            'bill_year'        => 2026,
            'bill_suffix'      => '',
        ])->save();

        return $bill;
    }
}
