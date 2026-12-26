<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Gives a customer the prefix printed on its bill files (context/plans/078). A value is changed only while the old
 * one is still there.
 */
return new class extends Migration
{
    /**
     * Customer ID => [prefix before, prefix on the bills]. The first row frees DABL for the second one.
     */
    private const VALUES = [
        'CUS-000414' => ['DABL', 'DABL2'],
        'CUS-000369' => ['DAIKI', 'DABL'],
        'CUS-000345' => ['RPLC', 'RP'],
        'CUS-000339' => ['RBBP', 'RBBL'],
        'CUS-000301' => ['RNL', 'RNCL'],
        'CUS-000358' => ['NPP', 'NP'],
        'CUS-000045' => ['RTE', 'UAL'],
        'CUS-000107' => ['RFEL', 'RFE'],
        'CUS-000357' => ['NTC', 'NC'],
        'CUS-000411' => ['ITCL', 'ISCL'],
        'CUS-000420' => ['SC2', 'SSC'],
        'CUS-000410' => ['SMC', 'SMTC'],
        'CUS-000135' => ['EDL', 'ETD'],
        'CUS-000363' => ['NIRC', 'ITGNIR'],
        'CUS-000089' => ['NBL', 'NAFNA'],
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            foreach (self::VALUES as $customerId => [$before, $after]) {
                DB::table('chevron_customers')->where('customer_id', $customerId)->where('prefix', $before)->update(['prefix' => $after]);
            }
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            foreach (array_reverse(self::VALUES, true) as $customerId => [$before, $after]) {
                DB::table('chevron_customers')->where('customer_id', $customerId)->where('prefix', $after)->update(['prefix' => $before]);
            }
        });
    }
};
