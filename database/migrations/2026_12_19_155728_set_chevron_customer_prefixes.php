<?php

use App\Services\Chevron\CustomerCode;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Gives every customer a prefix of its own (context/plans/048, section 4), before any bill number is made from it.
 * The query builder is used, so updated_at does not move.
 */
return new class extends Migration
{
    private const LENGTH = 20;

    /**
     * customer_id => [the prefix it has now, the prefix it gets]. A value is only changed while it is still the one
     * named here. The customers that give a prefix up come first.
     *
     * @var array<string, array{0: ?string, 1: string}>
     */
    private const VALUES = [
        'CUS-000297' => ['EPL', 'EONPL'],
        'CUS-000269' => ['APL', 'AGPL'],
        'CUS-000158' => ['MBL', 'MINBL'],
        'CUS-000021' => ['EVPL', 'EPL'],
        'CUS-000303' => ['APLD', 'APL'],
        'CUS-000387' => [null, 'NFL'],
        'CUS-000370' => [null, 'NAS'],
        'CUS-000384' => [null, 'HLSL'],
        'CUS-000396' => [null, 'SETPL'],
        'CUS-000406' => [null, 'GMS'],
        'CUS-000409' => [null, 'CGL'],
        'CUS-000378' => [null, 'HCE'],
        'CUS-000385' => [null, 'IAL'],
        'CUS-000407' => [null, 'MBL'],
        'CUS-000413' => [null, 'MNM'],
        'CUS-000403' => [null, 'C845'],
        'CUS-000410' => [null, 'SMC'],
        'CUS-000001' => [null, 'DICP'],
        'CUS-000398' => [null, 'SKF'],
        'CUS-000399' => [null, 'SQPL'],
        'CUS-000400' => [null, 'ZPL'],
        'CUS-000404' => [null, 'IPL'],
        'CUS-000408' => [null, 'BMCH'],
        'CUS-000411' => [null, 'ITCL'],
        'CUS-000412' => [null, 'AC'],
        'CUS-000414' => [null, 'DABL'],
        'CUS-000415' => [null, 'HPL2'],
        'CUS-000416' => [null, 'IMEL'],
        'CUS-000417' => [null, 'HDSL'],
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            $this->tidy();
            $this->setListedValues();
            $this->fillEmptyAndRepeated();
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            foreach (DB::table('chevron_fix_048')->where('kind', 'customer')->get(['record_id', 'prefix']) as $saved) {
                DB::table('chevron_customers')->where('id', $saved->record_id)->update(['prefix' => $saved->prefix]);
            }
        });
    }

    /** No spaces at the ends, capitals, and NULL for an empty one. */
    private function tidy(): void
    {
        foreach (DB::table('chevron_customers')->whereNotNull('prefix')->get(['id', 'prefix']) as $customer) {
            $prefix = mb_strtoupper(trim($customer->prefix)) ?: null;

            if ($prefix !== $customer->prefix) {
                DB::table('chevron_customers')->where('id', $customer->id)->update(['prefix' => $prefix]);
            }
        }
    }

    private function setListedValues(): void
    {
        foreach (self::VALUES as $customerId => [$current, $prefix]) {
            DB::table('chevron_customers')->where('customer_id', $customerId)->where('prefix', $current)->update(['prefix' => $prefix]);
        }
    }

    /**
     * Whatever the list does not cover: of a repeated prefix the oldest customer keeps it, and the others get a number.
     * An empty one gets the initials of the name.
     */
    private function fillEmptyAndRepeated(): void
    {
        $used = [];
        $waiting = [];

        foreach (DB::table('chevron_customers')->orderBy('id')->get(['id', 'name', 'prefix']) as $customer) {
            if ($customer->prefix !== null && ! isset($used[$customer->prefix])) {
                $used[$customer->prefix] = true;

                continue;
            }

            $waiting[] = $customer;
        }

        foreach ($waiting as $customer) {
            $base = $customer->prefix ?? CustomerCode::initials((string) $customer->name);
            $prefix = $base;

            for ($number = 2; isset($used[$prefix]); $number++) {
                $prefix = mb_substr($base, 0, self::LENGTH - strlen((string) $number)).$number;
            }

            $used[$prefix] = true;
            DB::table('chevron_customers')->where('id', $customer->id)->update(['prefix' => $prefix]);
        }
    }
};
