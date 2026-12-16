<?php

namespace Tests\Feature\Chevron;

use App\Services\Chevron\BillDetails\BillDetailHeadMapper;
use Tests\TestCase;

class BillDetailHeadMapperTest extends TestCase
{
    public function test_the_key_drops_numbers_dates_brackets_and_punctuation(): void
    {
        $mapper = new BillDetailHeadMapper;

        $this->assertSame('WHARFRENT CHARGE', $mapper->key('WHARFRENT CHARGE NO: 26/137500 DT.01.04.2026'));
        $this->assertSame('NOC CHARGE', $mapper->key('NOC CHARGE (3160+3720)'));
        $this->assertSame('AGENCY COMMISSION ON ASSESSABLE VALUE', $mapper->key('AGENCY COMMISSION @ 0.20% ON ASSESSABLE VALUE'));
        $this->assertSame('B L CHARGE', $mapper->key('B/L CHARGE'));
        $this->assertSame('WELFARE FUND', $mapper->key('Welfare Fund (Import) (as per receipt attached with bill)'));
        $this->assertSame('SEA AGENCY COMMISSION FOR ST CONTAINER CTG PART FCL', $mapper->key('Sea -Agency Commission for 1st container-CTG Part FCL'));
        $this->assertSame('HYSTER LOADING CHARGE', $mapper->key('HYSTER LOADING CHARGE DT. 12.05.2026'));
        $this->assertSame('NOC', $mapper->key('NOC'));
    }

    public function test_a_text_without_letters_still_gets_a_key(): void
    {
        $this->assertSame(BillDetailHeadMapper::UNNAMED, (new BillDetailHeadMapper)->key('(1X40)'));
        $this->assertSame(BillDetailHeadMapper::UNNAMED, (new BillDetailHeadMapper)->key('123'));
    }

    public function test_rows_use_an_existing_head_new_ones_get_their_key_and_the_nearest_head(): void
    {
        $existing = [
            ['name' => 'WELFARE FUND', 'category' => 'CUSTOMS EXPENSE', 'is_bill' => false],
            ['name' => 'WELFARE FUND', 'category' => 'PORT & JETTY', 'is_bill' => true],
            ['name' => 'SHIPPING AGENT CHARGES', 'category' => 'PORT & JETTY', 'is_bill' => true],
        ];

        $rows = (new BillDetailHeadMapper)->rows([
            'Welfare Fund (Import) (as per receipt)',
            'WELFARE FUND (IMPORT)',
            'WELFARE FUND (IMPORT)',
            'Shipping Agent Charge (as per receipt attached with bill)',
            'HYSTER LOADING CHARGE (400 X 06)',
        ], $existing);

        $byKey = array_column($rows, null, 'key');

        // The bill head wins over a job head of the same name.
        $this->assertSame(['WELFARE FUND', 'PORT & JETTY', 'Yes', 3], [$byKey['WELFARE FUND']['head'], $byKey['WELFARE FUND']['category'], $byKey['WELFARE FUND']['head_exists'], $byKey['WELFARE FUND']['rows']]);
        $this->assertSame('WELFARE FUND (IMPORT)', $byKey['WELFARE FUND']['example']);

        // A new head starts with the category of the nearest head, or with the default one.
        $this->assertSame(['SHIPPING AGENT CHARGE', 'PORT & JETTY', 'No', 'SHIPPING AGENT CHARGES'], [
            $byKey['SHIPPING AGENT CHARGE']['head'], $byKey['SHIPPING AGENT CHARGE']['category'], $byKey['SHIPPING AGENT CHARGE']['head_exists'], $byKey['SHIPPING AGENT CHARGE']['nearest'],
        ]);
        $this->assertSame(['HYSTER LOADING CHARGE', BillDetailHeadMapper::DEFAULT_CATEGORY, 'No', ''], [$byKey['HYSTER LOADING CHARGE']['head'], $byKey['HYSTER LOADING CHARGE']['category'], $byKey['HYSTER LOADING CHARGE']['head_exists'], $byKey['HYSTER LOADING CHARGE']['nearest']]);

        // The most used key comes first.
        $this->assertSame('WELFARE FUND', $rows[0]['key']);
    }
}
