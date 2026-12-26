<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const HEAD_TYPES = ['fund', 'fund_contra'];

    private const OTHER_COMPANIES = ['nas-freights', 'nas-trading'];

    /**
     * Fund ledger heads are one setup for all companies, so NAS Freights and NAS Trading start with Chevron's
     * groups. A head that already exists is not changed, and Chevron's rows are only read.
     */
    public function up(): void
    {
        if (! Schema::hasTable('acc_party_control_heads')) {
            return;
        }

        DB::transaction(function () {
            $chevronId = DB::table('companies')->where('slug', 'chevron-lines')->value('id');
            $heads = DB::table('acc_party_control_heads')->where('company_id', $chevronId)->whereIn('party_type', self::HEAD_TYPES)->get();

            foreach (DB::table('companies')->whereIn('slug', self::OTHER_COMPANIES)->pluck('id') as $companyId) {
                foreach ($heads as $head) {
                    $key = ['company_id' => $companyId, 'party_type' => $head->party_type, 'role' => $head->role];
                    if (DB::table('acc_party_control_heads')->where($key)->exists()) {
                        continue;
                    }

                    DB::table('acc_party_control_heads')->insert(array_merge(collect((array) $head)->except('id')->all(), $key, [
                        'next_serial' => 1, 'created_at' => now(), 'updated_at' => now(),
                    ]));
                }
            }
        });
    }

    /**
     * Removes the copied heads of companies that have no fund ledger yet.
     */
    public function down(): void
    {
        if (! Schema::hasTable('acc_party_control_heads')) {
            return;
        }

        $companyIds = DB::table('companies')->whereIn('slug', self::OTHER_COMPANIES)->pluck('id');
        $inUse = DB::table('acc_party_ledgers')->whereIn('party_type', self::HEAD_TYPES)->pluck('company_id');

        DB::table('acc_party_control_heads')->whereIn('company_id', $companyIds->diff($inUse))->whereIn('party_type', self::HEAD_TYPES)->delete();
    }
};
