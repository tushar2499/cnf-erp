<?php

namespace Tests\Feature\NasFreights;

use App\Models\NasFreights\NasFreightsRfq;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RfqNumberTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('nas_freights_rfqs', function (Blueprint $table) {
            $table->id();
            $table->string('rfq_no')->unique();
        });

        $this->travelTo('2026-12-28 12:00:00');
    }

    public function test_first_number_of_the_year_ignores_the_old_numbers(): void
    {
        $this->saveNumbers('RFQ000001', 'RFQ000004');

        $this->assertSame('RFQ260001', NasFreightsRfq::generateRfqNo());
    }

    public function test_next_number_follows_the_highest_of_the_year(): void
    {
        $this->saveNumbers('RFQ260009', 'RFQ260002');

        $this->assertSame('RFQ260010', NasFreightsRfq::generateRfqNo());
    }

    public function test_serial_restarts_in_a_new_year(): void
    {
        $this->saveNumbers('RFQ260007');
        $this->travelTo('2027-01-01 00:00:00');

        $this->assertSame('RFQ270001', NasFreightsRfq::generateRfqNo());
    }

    public function test_serial_grows_past_9999(): void
    {
        $this->saveNumbers('RFQ269999');
        $this->assertSame('RFQ2610000', NasFreightsRfq::generateRfqNo());

        $this->saveNumbers('RFQ2610000');
        $this->assertSame('RFQ2610001', NasFreightsRfq::generateRfqNo());
    }

    private function saveNumbers(string ...$numbers): void
    {
        foreach ($numbers as $number) {
            DB::table('nas_freights_rfqs')->insert(['rfq_no' => $number]);
        }
    }
}
