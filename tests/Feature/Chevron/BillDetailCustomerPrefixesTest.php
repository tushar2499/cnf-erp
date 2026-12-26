<?php

namespace Tests\Feature\Chevron;

use App\Services\Chevron\BillDetails\BatBillDetailReader;
use App\Services\Chevron\BillDetails\BillDetailBlock;
use App\Services\Chevron\BillDetails\BillDetailCustomerPrefixes;
use App\Services\Chevron\BillDetails\BillDetailMatch;
use App\Services\Chevron\BillDetails\BillDetailStatus;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BillDetailCustomerPrefixesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('chevron_customers', function (Blueprint $table) {
            $table->id();
            $table->string('customer_id')->nullable();
            $table->string('name');
            $table->string('prefix', 20)->nullable();
        });
        DB::table('chevron_customers')->insert([
            ['customer_id' => 'CUS-000001', 'name' => 'RENATA PLC.', 'prefix' => 'RPLC'],
            ['customer_id' => 'CUS-000002', 'name' => 'ARISTOPHARMA LIMITED', 'prefix' => 'APL'],
            ['customer_id' => 'CUS-000003', 'name' => 'SMC ENTERPRISE LTD.', 'prefix' => 'SMCE'],
            ['customer_id' => 'CUS-000004', 'name' => 'SOCIAL MARKETING COMPANY', 'prefix' => 'SMC'],
            ['customer_id' => 'CUS-000005', 'name' => 'ROBI', 'prefix' => 'ROB'],
            ['customer_id' => 'CUS-000006', 'name' => 'RADIANT', 'prefix' => 'RNL'],
        ]);
    }

    public function test_the_paper_prefix_of_each_customer_gets_a_status(): void
    {
        $rows = (new BillDetailCustomerPrefixes)->rows([
            $this->match('RENATA PLC.', 'RP', 1),
            $this->match('ARISTOPHARMA LIMITED', 'APL', 2),
            $this->match('SMC ENTERPRISE LTD.', 'SMC', 3),
            $this->match('ROBI', null, 4),
            $this->match('RADIANT', 'RNCL', 5),
            $this->match('RADIANT', 'PL', 6),
            $this->match('NEW TEXTILE', 'NTL', 7),
        ], []);

        $this->assertEquals(
            [
                'RENATA PLC.' => 'CHANGE', 'ARISTOPHARMA LIMITED' => 'SAME', 'SMC ENTERPRISE LTD.' => 'TAKEN',
                'ROBI'        => 'NOT_READ', 'RADIANT' => 'UNSURE', 'NEW TEXTILE' => 'NEW_CUSTOMER',
            ],
            array_column($rows, 'status', 'customer'),
        );
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function billNumbers(): array
    {
        return [
            'import word before the branch' => ['12/NLP/IMP/CTG/2026', 'NLP'],
            'letters before the branch'     => ['444/DICIL/CTG/2026/D', 'DICIL'],
            'branch before the letters'     => ['BILL NO: BPL/CTG/2026/111', 'BPL'],
            'dhaka air branch'              => ['126/EPL/DAC/2026', 'EPL'],
        ];
    }

    #[DataProvider('billNumbers')]
    public function test_the_company_letters_of_a_bill_number_are_read(string $number, string $expected): void
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->setCellValue('A1', $number);

        $this->assertSame($expected, (new BatBillDetailReader)->partyOf($book->getActiveSheet(), $this->block(null, 1)));
    }

    private function block(?string $party, int $serial): BillDetailBlock
    {
        return new BillDetailBlock('a/'.$serial.'.xls', 'BILL', 1, '2026', $serial, '', null, true, [], null, null, null, $party);
    }

    private function match(string $customer, ?string $party, int $serial): BillDetailMatch
    {
        return new BillDetailMatch($this->block($party, $serial), BillDetailStatus::NoDbBill, null, null, '', $customer);
    }
}
