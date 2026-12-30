<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Gives five NAS Freights customers the ledgers the chart of accounts already has for them. The chart spells their
 * names differently, so "Apply to customers" does not find these ledgers and would create new ones. The pairs were
 * confirmed on 2026-12-29 (context/plans/128, Q1).
 *
 * - Customers are found by customer ID and name, ledgers by group and name, because codes can differ per database.
 * - A missing customer or ledger is skipped, and so is a ledger or a customer that is linked already.
 */
return new class extends Migration
{
    /** Role => code of the group its ledgers are in. */
    private const GROUPS = ['receivable' => '010204', 'advance' => '020106'];

    /** Both ledgers of a customer have the same name. */
    private const CUSTOMERS = [
        [
            'business'    => 'transport',
            'customer_id' => 'CUS-000084',
            'name'        => 'Alpha Logistics Ltd.',
            'ledger'      => 'ALL_ALPHA LOGISTICS LTD.',
        ],
        [
            'business'    => 'import',
            'customer_id' => 'CUS-000092',
            'name'        => 'PADMA LAMITUBE LIMITED',
            'ledger'      => 'PLTL_PADMA LAMI TUBE LTD._Jamur, Muchipara, Hemayetpur Savar, Dhaka-1340, Bangladesh._Import',
        ],
        [
            'business'    => 'import',
            'customer_id' => 'CUS-0000064',
            'name'        => 'Renata PLC (Mirpur)',
            'ledger'      => 'RPLC_RENATA PLC._PLOT NO. 1 MILK VITA ROAD, SECTION -7 MIRPUR, DHAKA-1206, BANGLADESH._Import',
        ],
        [
            'business'    => 'export',
            'customer_id' => 'CUS-000090',
            'name'        => 'ADVANCED CHENICAL INDUSTRIES LTD',
            'ledger'      => 'ADVANCED CHEMICAL INDUSTRIES LTD._P.O. BOX 7218 245 TEJGAON INDUSTRIAL AREA DHAKA-1208, BANGLADESH_Export',
        ],
        [
            'business'    => 'export',
            'customer_id' => 'CUS-0000046',
            'name'        => 'Square pharmaceuticals Limited',
            'ledger'      => 'SQP_SQUARE PHARMACEUTICAL_Export',
        ],
    ];

    public function up(): void
    {
        foreach ($this->links() as $link) {
            $customerRole = array_diff_key($link, ['account_id' => true]);
            $isLinked = DB::table('acc_party_ledgers')->where('account_id', $link['account_id'])->orWhere(fn ($query) => $query->where($customerRole))->exists();

            if (! $isLinked) {
                DB::table('acc_party_ledgers')->insert($link + ['created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    /**
     * Only the links go; the ledgers were in the chart before.
     */
    public function down(): void
    {
        foreach ($this->links() as $link) {
            DB::table('acc_party_ledgers')->where($link)->delete();
        }
    }

    /**
     * One link per role for every customer above whose record and ledger exist in this database.
     *
     * @return list<array{company_id: int, party_type: string, business_type: string, party_id: int, role: string, account_id: int}>
     */
    private function links(): array
    {
        $companyId = DB::table('companies')->where('slug', 'nas-freights')->value('id');
        $links = [];

        foreach (self::CUSTOMERS as $row) {
            $customerId = DB::table('nas_freights_customers')->where('customer_id', $row['customer_id'])->where('name', $row['name'])->value('id');

            foreach (self::GROUPS as $role => $groupCode) {
                $accountId = DB::table('acc_accounts as ledger')
                    ->join('acc_accounts as parent', 'parent.id', '=', 'ledger.parent_id')
                    ->where('parent.code', $groupCode)
                    ->where('ledger.is_group', false)
                    ->where('ledger.name', $row['ledger'])
                    ->orderBy('ledger.id')
                    ->value('ledger.id');

                if ($companyId && $customerId && $accountId) {
                    $links[] = [
                        'company_id'    => $companyId,
                        'party_type'    => 'customer',
                        'business_type' => $row['business'],
                        'party_id'      => $customerId,
                        'role'          => $role,
                        'account_id'    => $accountId,
                    ];
                }
            }
        }

        return $links;
    }
};
